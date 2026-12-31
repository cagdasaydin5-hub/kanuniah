<?php
// Puantaj, Zorunlu Rotasyon ve Eğitim ASM hesaplama ve veri motoru.
// Yalnızca puantaj.php ve puantaj-belge.php tarafından kullanılır (.htaccess ile doğrudan erişime kapalı).
// Tüm kişisel veriler ve T.C. kimlik numaraları yalnızca sunucudaki PUANTAJ_CFG (.htpuantaj.php) dosyasında,
// PHP çıkış koruması ve 0600 dosya izniyle saklanır; Git deposuna asla girmez.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'puantaj-motor.php') { http_response_code(403); exit; }

const PT_AYLAR = [1 => 'OCAK', 'ŞUBAT', 'MART', 'NİSAN', 'MAYIS', 'HAZİRAN', 'TEMMUZ', 'AĞUSTOS', 'EYLÜL', 'EKİM', 'KASIM', 'ARALIK'];
const PT_AYLAR_YAZI = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
const PT_GUN_KISA = [1 => 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];

// 15.11.2017 tarih ve 1029 No'lu TUK Kararı (Seçmeli: Genel Cerrahi) — Toplam 18 ay
const PT_ROTASYONLAR = [
    'ic_hastaliklari' => ['ad' => 'İç Hastalıkları',              'resmi' => 'İÇ HASTALIKLARI ROTASYONU',              'ay' => 4],
    'cocuk'           => ['ad' => 'Çocuk Sağlığı ve Hastalıkları','resmi' => 'ÇOCUK SAĞLIĞI VE HASTALIKLARI ROTASYONU','ay' => 4],
    'kadin_dogum'     => ['ad' => 'Kadın Hastalıkları ve Doğum',  'resmi' => 'KADIN HASTALIKLARI VE DOĞUM ROTASYONU',  'ay' => 3],
    'psikiyatri'      => ['ad' => 'Ruh Sağlığı ve Hastalıkları',  'resmi' => 'RUH SAĞLIĞI VE HASTALIKLARI ROTASYONU',  'ay' => 2],
    'acil'            => ['ad' => 'Acil Tıp',                     'resmi' => 'ACİL TIP ROTASYONU',                     'ay' => 1],
    'deri'            => ['ad' => 'Deri ve Zührevi Hastalıkları', 'resmi' => 'DERİ VE ZÜHREVİ HASTALIKLARI ROTASYONU', 'ay' => 1],
    'gogus'           => ['ad' => 'Göğüs Hastalıkları',           'resmi' => 'GÖĞÜS HASTALIKLARI ROTASYONU',           'ay' => 1],
    'kardiyoloji'     => ['ad' => 'Kardiyoloji',                  'resmi' => 'KARDİYOLOJİ ROTASYONU',                  'ay' => 1],
    'genel_cerrahi'   => ['ad' => 'Genel Cerrahi (Seçmeli)',      'resmi' => 'GENEL CERRAHİ ROTASYONU',                'ay' => 1],
];

const PT_ASM_BIRIMLER = [
    'ORTAHİSAR 15',
    'ORTAHİSAR 17',
    'ORTAHİSAR 18',
    'ORTAHİSAR 19',
    'ORTAHİSAR 20',
    'ORTAHİSAR 73',
    'ORTAHİSAR 121',
    'ORTAHİSAR 122',
];

const PT_IZIN_KODLARI = [
    'Y.İ'   => 'Yıllık İzin',
    'R'     => 'Rapor',
    'E.İ'   => 'Eğitim / Kongre İzni',
    'D.İ'   => 'Doğum İzni',
    'N.İ'   => 'Nikah İzni',
    'B.İ'   => 'Babalık İzni',
    'Ö.İ'   => 'Ölüm İzni',
    'RFK.İ' => 'Refakat İzni',
    'İ.İ'   => 'İdari İzin',
    'Ü.İ'   => 'Ücretsiz İzin',
    'G.G'   => 'Geçici Görev',
    'R.İ'   => 'Resmi İzin',
    'Ş.İ'   => 'Şua İzni',
];

const PT_ASM_SAATLER = [
    '08:00-:09:00',
    '09:00-:10:00',
    '10:00-:11:00',
    '11:00-:12:00',
    '13:00-:14:00',
    '14:00-:15:00',
    '15:00-:16:00',
    '16:00-:17:00',
];

function pt_bos_veri() {
    return [
        'asistanlar' => [],   // [{id, ad, kullanici, tc, baslangic, ayrilis, durum:'aktif'|'ayrildi', sira, profil?, baslangic_kaynak?}]
        'rotasyonlar' => [],  // [{id, kisi_id, bolum, bas, plan_bitis, elle_bitis, not, kaynak?:'profil'}]
        'asm_atama' => [],    // [{id, birim, tur:'asil'|'vekalet'|'hemsire', kisi_id, ad_soyad, tc, bas, bitis}]
        'izinler' => [],      // [{id, kisi_id, kod, bas, bitis, aciklama, durum:'onayli'|'bekliyor', ekleyen, zaman}]
        'ay_teyit' => [],     // ['YYYY-MM' => [kisi_id => ['durum' => 'izin_yok'|'bildirdi', 'zaman' => int]]]
        'profil_log' => [],   // [{zaman, kim, kisi_id, ad, alan, eski, yeni}] asistan profil formu değişiklik kaydı (denetim için)
        'liste_log' => [],    // [{zaman, kim, yetki, islem:'görüntüledi'|'indirdi', adet}] Asistan listesi erişim kaydı (TC/telefon yazılmaz)
        'ay_ayar' => [],      // ['YYYY-MM' => ['tatiller' => ['YYYY-MM-DD' => 'tam'|'yarim'|'mesai'], 'asm_tatil_dusum' => float|null, 'sorumlu' => [gun => [saatIdx => 'X'|'Y. izin']]]]
        'imzalar' => [
            'rotasyon_hazirlayan_ad'    => 'Uzm. Dr. Mehmet VATANSEVER',
            'rotasyon_hazirlayan_unvan' => 'SBÜ TRABZON KANUNİ EAH AİLE HEKİMLİĞİ ABD İDARÎ SORUMLUSU',
            'asm_sorumlu_baslik'        => 'Ceyhun YURTSEVER',
            'asm_sorumlu_imza'          => 'Başasistan Uzm. Dr. Ceyhun YURTSEVER',
            'asm_onay_imza'             => 'Dr.Öğr. Üyesi Volkan ATASOY',
        ],
    ];
}

function pt_dosya($yaz, $cb) {
    $h = @fopen(PUANTAJ_CFG, $yaz ? 'c+' : 'r');
    if (!$h) {
        $bos = pt_bos_veri();
        return $cb($bos);
    }
    flock($h, $yaz ? LOCK_EX : LOCK_SH);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $okunan = $i === false ? [] : (json_decode(substr($s, $i + 1), true) ?: []);
    $d = array_replace_recursive(pt_bos_veri(), is_array($okunan) ? $okunan : []);
    // Dizi listeleri recursive merge ile bozulmasın diye düz ata
    foreach (['asistanlar', 'rotasyonlar', 'asm_atama', 'izinler', 'ay_teyit', 'ay_ayar', 'profil_log', 'liste_log'] as $k) {
        $d[$k] = isset($okunan[$k]) && is_array($okunan[$k]) ? $okunan[$k] : [];
    }
    $once = json_encode($d, JSON_UNESCAPED_UNICODE);
    $sonuc = $cb($d);
    if ($yaz) {
        $sonra = json_encode($d, JSON_UNESCAPED_UNICODE);
        if ($sonra !== $once) {
            rewind($h); ftruncate($h, 0);
            fwrite($h, "<?php exit; ?>\n" . $sonra);
            fflush($h); @chmod(PUANTAJ_CFG, 0600);
        }
    }
    flock($h, LOCK_UN); fclose($h);
    return $sonuc;
}

function pt_oku() { return pt_dosya(false, function ($d) { return $d; }); }
function pt_yaz($cb) { return pt_dosya(true, $cb); }

function pt_tr_buyuk($s) {
    return mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], trim((string)$s)), 'UTF-8');
}
function pt_ad_soyad_ayir($tam) {
    $tam = pt_tr_buyuk(preg_replace('/\s+/u', ' ', (string)$tam));
    $p = explode(' ', $tam);
    if (count($p) <= 1) return [$tam, ''];
    $soyad = array_pop($p);
    return [implode(' ', $p), $soyad];
}
function pt_gun_ekle($ymd, $n) {
    return date('Y-m-d', strtotime(sprintf('%s %+d day', $ymd, $n)));
}
function pt_ay_ekle($ymd, $aySayisi) {
    $dt = DateTime::createFromFormat('Y-m-d', $ymd);
    if (!$dt) return $ymd;
    $gun = (int)$dt->format('j');
    $dt->modify('first day of this month');
    $dt->modify(($aySayisi >= 0 ? '+' : '') . $aySayisi . ' month');
    $sonGun = (int)$dt->format('t');
    $dt->setDate((int)$dt->format('Y'), (int)$dt->format('n'), min($gun, $sonGun));
    // 01.10 + 1 ay -> 31.10 (başlangıç gününden 1 gün önce biter)
    $dt->modify('-1 day');
    return $dt->format('Y-m-d');
}
function pt_tarih_tr($ymd) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$ymd, $m)) return (string)$ymd;
    return "{$m[3]}.{$m[2]}.{$m[1]}";
}
function pt_gun_farki($b1, $b2) {
    if ($b2 < $b1) return 0;
    $d1 = new DateTime($b1);
    $d2 = new DateTime($b2);
    return (int)$d1->diff($d2)->days + 1;
}

// Sabit resmi tatiller (dini bayramlar ve idari izinler ay_ayar içinden işaretlenir)
function pt_sabit_tatiller($yil, $ay) {
    $ym = sprintf('%04d-%02d', $yil, $ay);
    $sabit = [
        '01-01' => 'tam',   // Yılbaşı
        '04-23' => 'tam',   // 23 Nisan
        '05-01' => 'tam',   // 1 Mayıs
        '05-19' => 'tam',   // 19 Mayıs
        '07-15' => 'tam',   // 15 Temmuz
        '08-30' => 'tam',   // 30 Ağustos
        '10-28' => 'yarim', // 28 Ekim Cumhuriyet Bayramı Arefesi (08 12)
        '10-29' => 'tam',   // 29 Ekim Cumhuriyet Bayramı
    ];
    $out = [];
    foreach ($sabit as $ga => $tur) {
        if (substr($ga, 0, 2) === sprintf('%02d', $ay)) $out["$yil-$ga"] = $tur;
    }
    return $out;
}

// Bir ayın gün durumlarını döndürür: 'haftasonu' | 'tam' | 'yarim' | 'mesai'
function pt_ay_gun_durumlari($d, $ym) {
    [$yil, $ay] = array_map('intval', explode('-', $ym));
    $gunSayisi = cal_days_in_month(CAL_GREGORIAN, $ay, $yil);
    $sabit = pt_sabit_tatiller($yil, $ay);
    $ozel = $d['ay_ayar'][$ym]['tatiller'] ?? [];
    $durumlar = [];
    for ($g = 1; $g <= $gunSayisi; $g++) {
        $ymd = sprintf('%04d-%02d-%02d', $yil, $ay, $g);
        $haftaGunu = (int)date('N', strtotime($ymd)); // 1=Pzt .. 7=Paz
        if ($haftaGunu >= 6) {
            $durumlar[$ymd] = 'haftasonu';
            continue;
        }
        $secim = $ozel[$ymd] ?? ($sabit[$ymd] ?? 'mesai');
        $durumlar[$ymd] = in_array($secim, ['tam', 'yarim', 'mesai'], true) ? $secim : 'mesai';
    }
    return $durumlar;
}

// Rotasyon uzama hesabı:
// Kural: Rotasyondayken alınan onaylı izin/raporlar rotasyonu izin süresi kadar uzatır (36 aylık asistanlığı uzatmaz, bölümden gider).
function pt_rotasyon_efektif($rot, $kisiOnayliIzinler) {
    $bas = $rot['bas'];
    $plan = $rot['plan_bitis'];
    $bitis = $plan;
    $uzama = 0;
    // Uzayan günlerin içine düşen yeni izinleri de kapsamak için sabit noktaya kadar ilerle (en çok 10 adım)
    for ($adim = 0; $adim < 10; $adim++) {
        $toplamIzinGun = 0;
        foreach ($kisiOnayliIzinler as $iz) {
            $kesBas = max($bas, $iz['bas']);
            $kesBit = min($bitis, $iz['bitis']);
            if ($kesBas <= $kesBit) {
                $toplamIzinGun += pt_gun_farki($kesBas, $kesBit);
            }
        }
        $yeniBitis = $toplamIzinGun > 0 ? pt_gun_ekle($plan, $toplamIzinGun) : $plan;
        $uzama = $toplamIzinGun;
        if ($yeniBitis === $bitis) break;
        $bitis = $yeniBitis;
    }
    $onerilen = $bitis;
    $elle = trim((string)($rot['elle_bitis'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $elle) && $elle >= $bas) {
        $bitis = $elle;
    }
    return [
        'bas'            => $bas,
        'plan_bitis'     => $plan,
        'onerilen_bitis' => $onerilen,
        'bitis'          => $bitis,
        'uzama_gun'      => $uzama,
        'elle'           => $elle !== '',
    ];
}

function pt_rotasyon_resmi_ad($bolumKod) {
    if (isset(PT_ROTASYONLAR[$bolumKod])) return PT_ROTASYONLAR[$bolumKod]['resmi'];
    $u = pt_tr_buyuk($bolumKod);
    return strpos($u, 'ROTASYON') !== false ? $u : ($u . ' ROTASYONU');
}

function pt_rotasyon_kisa_ad($bolumKod) {
    if (isset(PT_ROTASYONLAR[$bolumKod])) return PT_ROTASYONLAR[$bolumKod]['ad'];
    return $bolumKod;
}

// Dış dosyadan gelen rotasyon metnini standart TUK anahtarına eşleştirir
function pt_rotasyon_kod_bul($metin) {
    $k = kat_katla($metin);
    if (strpos($k, 'ic hastalik') !== false || strpos($k, 'dahiliye') !== false) return 'ic_hastaliklari';
    if (strpos($k, 'cocuk') !== false || strpos($k, 'pediatri') !== false) return 'cocuk';
    if (strpos($k, 'kadin') !== false || strpos($k, 'dogum') !== false) return 'kadin_dogum';
    if (strpos($k, 'ruh sagligi') !== false || strpos($k, 'psikiyatri') !== false) return 'psikiyatri';
    if (strpos($k, 'acil') !== false) return 'acil';
    if (strpos($k, 'deri') !== false || strpos($k, 'dermatoloji') !== false) return 'deri';
    if (strpos($k, 'gogus') !== false) return 'gogus';
    if (strpos($k, 'kardiyoloji') !== false) return 'kardiyoloji';
    if (strpos($k, 'genel cerrahi') !== false || strpos($k, 'cerrahi') !== false) return 'genel_cerrahi';
    return trim((string)$metin);
}

// Eğitim Sorumlusu (Ceyhun Yurtsever) varsayılan aylık çizelgesi: Çarşamba ve Perşembe iş günleri 08:00-14:00 (ilk 5 saat dilimi 'X')
function pt_sorumlu_cizelge($d, $ym, $gunDurumlari = null) {
    if ($gunDurumlari === null) $gunDurumlari = pt_ay_gun_durumlari($d, $ym);
    $kayitli = $d['ay_ayar'][$ym]['sorumlu'] ?? null;
    [$yil, $ay] = array_map('intval', explode('-', $ym));
    $gunSayisi = cal_days_in_month(CAL_GREGORIAN, $ay, $yil);
    $out = [];
    for ($g = 1; $g <= $gunSayisi; $g++) {
        if (is_array($kayitli) && isset($kayitli[$g]) && is_array($kayitli[$g])) {
            $out[$g] = $kayitli[$g];
            continue;
        }
        $ymd = sprintf('%04d-%02d-%02d', $yil, $ay, $g);
        $hg = (int)date('N', strtotime($ymd)); // 3=Çar, 4=Per
        $durum = $gunDurumlari[$ymd] ?? 'mesai';
        $sat = [];
        if (in_array($hg, [3, 4], true) && $durum !== 'haftasonu' && $durum !== 'tam') {
            $ustSaat = $durum === 'yarim' ? 4 : 5; // yarım günde 08-12 (4 saat), normal günde 08-14 (5 saat)
            for ($si = 0; $si < $ustSaat; $si++) $sat[$si] = 'X';
        }
        $out[$g] = $sat;
    }
    return $out;
}

// Giriş yapan bireysel kullanıcının asistan kaydını bulur
function pt_oturum_kisisi($d) {
    $kul = trim((string)($_SESSION['kullanici'] ?? ''));
    $isim = trim((string)($_SESSION['isim'] ?? ''));
    foreach ($d['asistanlar'] as $a) {
        if ($kul !== '' && !empty($a['kullanici']) && strcasecmp($a['kullanici'], $kul) === 0) return $a;
    }
    if ($isim !== '') {
        $hedef = kat_katla($isim);
        foreach ($d['asistanlar'] as $a) {
            if (kat_katla($a['ad']) === $hedef) return $a;
        }
    }
    if ($kul !== '') {
        foreach ($d['asistanlar'] as $a) {
            if (kullanici_adi_uret($a['ad']) === strtolower($kul)) return $a;
        }
    }
    return null;
}

// ---- Asistan profil formu ----
// Asistanın kendi girdiği bilgiler onay beklemeden geçerlidir; her değişiklik d['profil_log'] içine yazılır (sonradan denetlenir).
// Yalnızca yeni alanlar eklenir: kayıt 'profil' alanı, rotasyon kayıtları 'kaynak' => 'profil' ile işaretlenir.
// Puantaj sorumlusunun daha önce girdiği başlangıç tarihi ve rotasyon kayıtlarına dokunulmaz (formda salt okunur görünür).
const PT_PROFIL_NEREDE = ['klinik' => 'Klinikte', 'rotasyon' => 'Rotasyonda', 'asm' => 'Eğitim ASM\'de'];
// Asistanlığın ilk 4 ayı Evde Sağlık'ta (klinikte) geçer, bu sürede rotasyon yazılmaz (oryantasyon.php'deki kural).
// Profil formu bu süredeki asistana rotasyon ve "şu an nerede" sorularını göstermez; yer "Klinikte" sayılır.
const PT_ROTASYONSUZ_AY = 4;
function pt_rotasyon_oncesi($baslangic, $bugun = null) {
    if (!pt_tarih_gecerli($baslangic)) return false;
    $bugun = $bugun ?? date('Y-m-d');
    return date('Y-m-d', strtotime($baslangic . ' +' . PT_ROTASYONSUZ_AY . ' months')) > $bugun;
}
const PT_PROFIL_LOG_SINIR = 3000;

// Profil "dolu" sayılması için T.C. kimlik no da girilmiş olmalı: formu TC eklenmeden önce doldurmuş asistanlara da bir kez sorulur.
function pt_profil_dolu($asistan) {
    return !empty($asistan['profil']['tarih']) && !empty($asistan['profil']['tc_girildi']);
}

// T.C. kimlik no: 11 hane, ilk hane 0 değil, 10. ve 11. hane resmi algoritmaya uyar.
function pt_tc_norm($s) { return preg_replace('/\D+/', '', (string)$s); }
function pt_tc_gecerli($s) {
    $t = (string)$s;
    if (!preg_match('/^[1-9]\d{10}$/', $t)) return false;
    $r = array_map('intval', str_split($t));
    $d10 = (($r[0] + $r[2] + $r[4] + $r[6] + $r[8]) * 7 - ($r[1] + $r[3] + $r[5] + $r[7]) % 10 + 10) % 10;
    return $r[9] === $d10 && $r[10] === array_sum(array_slice($r, 0, 10)) % 10;
}

// 0532 123 45 67, +90 532..., 532... → 05321234567; geçersizse ''
function pt_telefon_norm($s) {
    $r = preg_replace('/\D+/', '', (string)$s);
    if (strlen($r) === 12 && strpos($r, '90') === 0) $r = '0' . substr($r, 2);
    elseif (strlen($r) === 10 && $r[0] === '5') $r = '0' . $r;
    return preg_match('/^05\d{9}$/', $r) ? $r : '';
}
function pt_telefon_goster($t) {
    return preg_match('/^05(\d{2})(\d{3})(\d{2})(\d{2})$/', (string)$t, $m) ? "05{$m[1]} {$m[2]} {$m[3]} {$m[4]}" : (string)$t;
}
function pt_tarih_gecerli($s) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$s, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return false;
    return $s >= '2015-01-01' && $s <= date('Y-m-d', strtotime('+3 years'));
}

// Asistanın profildeki rotasyon kaydı (varsa) ve puantaj sorumlusunca girilmiş (kilitli) kayıtları.
function pt_profil_rotasyon_durumu($d, $kid) {
    $out = [];
    foreach (PT_ROTASYONLAR as $kod => $_) $out[$kod] = ['profil' => null, 'kilitli' => []];
    foreach ($d['rotasyonlar'] as $r) {
        if (($r['kisi_id'] ?? '') !== $kid || !isset($out[$r['bolum'] ?? ''])) continue;
        if (($r['kaynak'] ?? '') === 'beyan') continue;      // şu anki rotasyon beyanı: tamamlananlar tablosunda yok
        if (($r['kaynak'] ?? '') === 'profil') $out[$r['bolum']]['profil'] = $r;
        else $out[$r['bolum']]['kilitli'][] = $r;
    }
    return $out;
}

function pt_profil_log(&$d, $kim, $a, $alan, $eski, $yeni) {
    $d['profil_log'][] = ['zaman' => time(), 'kim' => (string)$kim, 'kisi_id' => $a['id'], 'ad' => $a['ad'], 'alan' => $alan, 'eski' => (string)$eski, 'yeni' => (string)$yeni];
    if (count($d['profil_log']) > PT_PROFIL_LOG_SINIR) $d['profil_log'] = array_slice($d['profil_log'], -PT_PROFIL_LOG_SINIR);
}

// ---- "Şu an nerede" ve rotasyon beyanı ----
// Rotasyondaysa rotasyon adı + başlangıç + bitiş (ya da "belirsiz") istenir. Beyan, puantaj rotasyon kaydına
// kaynak = 'beyan' (asistan beyanı) olarak yazılır; bitişi belirsizse bitis_belirsiz = true ve plan_bitis tahmini bir tarihtir.
function pt_nerede_dogrula($g) {
    $nerede = (string)($g['nerede'] ?? '');
    if (!isset(PT_PROFIL_NEREDE[$nerede])) return ['"Şu an nerede" seçeneğini işaretleyin.', null];
    $nrot = (string)($g['nerede_rot'] ?? '');
    $rb = ''; $rs = ''; $bel = false;
    if ($nerede === 'rotasyon') {
        if (!isset(PT_ROTASYONLAR[$nrot])) return ['Şu an hangi rotasyonda olduğunuzu seçin.', null];
        $rb = trim((string)($g['r_bas'] ?? ''));
        if (!pt_tarih_gecerli($rb)) return ['Rotasyonun başlangıç tarihini girin.', null];
        $bel = !empty($g['r_belirsiz']);
        if (!$bel) {
            $rs = trim((string)($g['r_bit'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rs) || !checkdate((int)substr($rs, 5, 2), (int)substr($rs, 8, 2), (int)substr($rs, 0, 4))) return ['Rotasyonun bitiş tarihini girin ya da "belirsiz" işaretleyin.', null];
            if ($rs < $rb) return ['Rotasyonun bitiş tarihi başlangıçtan önce olamaz.', null];
        }
    } else {
        $nrot = '';
    }
    $asm = (string)($g['asm_birim'] ?? '');
    if ($asm !== '' && !in_array($asm, PT_ASM_BIRIMLER, true)) return ['Geçerli bir Eğitim ASM birimi seçin.', null];
    if ($nerede === 'asm' && $asm === '') return ['Eğitim ASM\'de olduğunuzu işaretlediniz; birimi seçin.', null];
    return [null, ['nerede' => $nerede, 'nerede_rot' => $nrot, 'asm_birim' => $asm, 'r_bas' => $rb, 'r_bit' => $rs, 'belirsiz' => $bel]];
}
// Beyanı rotasyon kaydına yazar: aynı rotasyonda çakışan/açık beyan kaydı güncellenir, yoksa eklenir.
// Klinik/ASM beyanında açık (bitişi belirsiz) eski beyanlar bugünle kapatılır.
function pt_beyan_yaz(&$d, $a, $nv, $kim, $bugun = null) {
    $bugun = $bugun ?? date('Y-m-d');
    $kid = $a['id'];
    if ($nv['nerede'] !== 'rotasyon') {
        foreach ($d['rotasyonlar'] as &$r) {
            if ($r['kisi_id'] === $kid && ($r['kaynak'] ?? '') === 'beyan' && !empty($r['bitis_belirsiz']) && $r['bas'] <= $bugun) {
                $r['bitis_belirsiz'] = false; $r['plan_bitis'] = max($r['bas'], pt_gun_ekle($bugun, -1)); $r['elle_bitis'] = '';
                pt_profil_log($d, $kim, $a, PT_ROTASYONLAR[$r['bolum']]['ad'] . ' rotasyonu (beyan)', '', 'bitiş: ' . pt_tarih_tr($r['plan_bitis']));
            }
        }
        unset($r);
        return;
    }
    $kod = $nv['nerede_rot']; $bas = $nv['r_bas'];
    $bel = $nv['belirsiz'];
    $bit = $bel ? max(pt_gun_ekle($bas, PT_ROTASYONLAR[$kod]['ay'] * 30), $bugun) : $nv['r_bit'];
    $etiket = PT_ROTASYONLAR[$kod]['ad'] . ' rotasyonu (beyan)';
    $yeniMetin = pt_tarih_tr($bas) . ' – ' . ($bel ? 'belirsiz' : pt_tarih_tr($bit));
    foreach ($d['rotasyonlar'] as &$r) {
        if ($r['kisi_id'] !== $kid || ($r['kaynak'] ?? '') !== 'beyan' || $r['bolum'] !== $kod) continue;
        if ($r['plan_bitis'] < $bas || $r['bas'] > $bit) continue;
        $eski = pt_tarih_tr($r['bas']) . ' – ' . (!empty($r['bitis_belirsiz']) ? 'belirsiz' : pt_tarih_tr($r['plan_bitis']));
        $r['bas'] = $bas; $r['plan_bitis'] = $bit; $r['elle_bitis'] = ''; $r['bitis_belirsiz'] = $bel; $r['beyan_zaman'] = time();
        if ($eski !== $yeniMetin) pt_profil_log($d, $kim, $a, $etiket, $eski, $yeniMetin);
        return;
    }
    unset($r);
    $d['rotasyonlar'][] = ['id' => bin2hex(random_bytes(4)), 'kisi_id' => $kid, 'bolum' => $kod, 'bas' => $bas, 'plan_bitis' => $bit,
                           'elle_bitis' => '', 'not' => 'Asistan beyanı', 'kaynak' => 'beyan', 'bitis_belirsiz' => $bel, 'beyan_zaman' => time()];
    pt_profil_log($d, $kim, $a, $etiket, '', $yeniMetin);
}
// Aylık soru formu: yalnızca şu an nerede + rotasyon beyanı güncellenir.
function pt_ay_beyan_uygula(&$d, $kid, $g, $kim) {
    $idx = null;
    foreach ($d['asistanlar'] as $i => $x) if ($x['id'] === $kid) { $idx = $i; break; }
    if ($idx === null) return 'Kaydınız bulunamadı.';
    [$nh, $nv] = pt_nerede_dogrula($g);
    if ($nh !== null) return $nh;
    $a = &$d['asistanlar'][$idx];
    $eskiP = $a['profil'] ?? [];
    $p = $eskiP;
    $p['nerede'] = $nv['nerede']; $p['nerede_rot'] = $nv['nerede_rot']; $p['asm_birim'] = $nv['asm_birim'] !== '' ? $nv['asm_birim'] : ($p['asm_birim'] ?? '');
    $p['nerede_bas'] = $nv['r_bas']; $p['nerede_bit'] = $nv['r_bit']; $p['nerede_belirsiz'] = $nv['belirsiz'];
    $p['tarih'] = $p['tarih'] ?? time();
    $a['profil'] = $p;
    pt_beyan_yaz($d, $a, $nv, $kim);
    $a['ay_beyan'] = date('Y-m');
    return null;
}
// Bu ay "neredesiniz?" sorulmalı mı? Sorulmaz: bu ay zaten cevaplamış ya da bitişi kesin ve bu ayın sonundan sonra olan kayıtlı rotasyonu devam eden.
// Sorulur: bitişi belirsiz, bu ay içinde/geçmişte biten ve hiç kaydı olmayan asistanlar.
function pt_ay_sorusu_gerekli($d, $a, $bugun = null) {
    $bugun = $bugun ?? date('Y-m-d');
    if (($a['ay_beyan'] ?? '') === substr($bugun, 0, 7)) return false;
    $sonAy = date('Y-m-t', strtotime($bugun));
    foreach ($d['rotasyonlar'] as $r) {
        if (($r['kisi_id'] ?? '') !== $a['id'] || !empty($r['bitis_belirsiz'])) continue;
        $bit = trim((string)($r['elle_bitis'] ?? '')) !== '' ? $r['elle_bitis'] : ($r['plan_bitis'] ?? '');
        if (($r['bas'] ?? '9999') <= $sonAy && $bit > $sonAy) return false;
    }
    return true;
}
// Yetkililer ve asistan için eksik/çakışan kayıt uyarıları (metin listesi).
function pt_beyan_sorunlar($d, $a, $bugun = null) {
    $bugun = $bugun ?? date('Y-m-d');
    $s = [];
    foreach ($d['rotasyonlar'] as $r) {
        if (($r['kisi_id'] ?? '') !== $a['id'] || ($r['kaynak'] ?? '') !== 'beyan') continue;
        $ad = PT_ROTASYONLAR[$r['bolum']]['ad'] ?? $r['bolum'];
        if (!empty($r['bitis_belirsiz'])) $s[] = "$ad rotasyonu: bitiş tarihi belirsiz";
        foreach ($d['rotasyonlar'] as $o) {
            if ($o['kisi_id'] !== $a['id'] || ($o['kaynak'] ?? '') === 'beyan' || ($o['kaynak'] ?? '') === 'profil' || $o['id'] === $r['id']) continue;
            if ($o['plan_bitis'] < $r['bas'] || $o['bas'] > $r['plan_bitis']) continue;
            $oad = PT_ROTASYONLAR[$o['bolum']]['ad'] ?? $o['bolum'];
            if ($o['bolum'] !== $r['bolum']) $s[] = "Çakışma: beyan $ad (" . pt_tarih_tr($r['bas']) . '–' . pt_tarih_tr($r['plan_bitis']) . ") ile puantaj $oad (" . pt_tarih_tr($o['bas']) . '–' . pt_tarih_tr($o['plan_bitis']) . ')';
            elseif ($o['bas'] !== $r['bas'] || $o['plan_bitis'] !== $r['plan_bitis']) $s[] = "Tarih farkı: $ad beyan " . pt_tarih_tr($r['bas']) . '–' . pt_tarih_tr($r['plan_bitis']) . ', puantaj ' . pt_tarih_tr($o['bas']) . '–' . pt_tarih_tr($o['plan_bitis']);
        }
    }
    if (pt_ay_sorusu_gerekli($d, $a, $bugun) && ($a['durum'] ?? 'aktif') !== 'ayrildi') $s[] = 'Bu ay için "neredesiniz" cevabı yok';
    return $s;
}

// Profil formunu uygular. $g = [baslangic, tamam[kod], bas[kod], bit[kod], nerede, nerede_rot, asm_birim, telefon, tc].
// Hata varsa metin döner ve $d değişmez; başarıda null döner.
function pt_profil_uygula(&$d, $kid, $g, $kim) {
    $idx = null;
    foreach ($d['asistanlar'] as $i => $a) if ($a['id'] === $kid) { $idx = $i; break; }
    if ($idx === null) return 'Kaydınız bulunamadı.';
    $once = $d;                                   // hata olursa geri dönmek için
    $a = &$d['asistanlar'][$idx];
    $hata = function ($m) use (&$d, $once) { $d = $once; return $m; };

    // Başlangıç tarihi
    $kilitliBas = trim((string)($a['baslangic'] ?? '')) !== '' && ($a['baslangic_kaynak'] ?? '') !== 'profil';
    if (!$kilitliBas) {
        $bas = trim((string)($g['baslangic'] ?? ''));
        if (!pt_tarih_gecerli($bas)) return $hata('Başlangıç tarihini gün/ay/yıl olarak girin.');
        if (($a['baslangic'] ?? '') !== $bas) {
            pt_profil_log($d, $kim, $a, 'Başlangıç tarihi', $a['baslangic'] ?? '', $bas);
            $a['baslangic'] = $bas; $a['baslangic_kaynak'] = 'profil';
        }
    }

    // Tamamlanan rotasyonlar
    $durum = pt_profil_rotasyon_durumu($d, $kid);
    foreach (PT_ROTASYONLAR as $kod => $info) {
        if ($durum[$kod]['kilitli']) continue;        // puantaj kaydında var: değiştirilmez
        $var = $durum[$kod]['profil'];
        $isaret = !empty($g['tamam'][$kod]);
        if (!$isaret) {
            if ($var) {
                foreach ($d['rotasyonlar'] as $i => $r) if ($r['id'] === $var['id']) unset($d['rotasyonlar'][$i]);
                $d['rotasyonlar'] = array_values($d['rotasyonlar']);
                pt_profil_log($d, $kim, $a, $info['ad'] . ' rotasyonu', pt_tarih_tr($var['bas']) . ' – ' . pt_tarih_tr($var['plan_bitis']), 'kaldırıldı');
            }
            continue;
        }
        $rb = trim((string)($g['bas'][$kod] ?? '')); $rs = trim((string)($g['bit'][$kod] ?? ''));
        if (!pt_tarih_gecerli($rb) || !pt_tarih_gecerli($rs)) return $hata($info['ad'] . ': işaretlediğiniz rotasyon için başlangıç ve bitiş tarihini girin.');
        if ($rs < $rb) return $hata($info['ad'] . ': bitiş tarihi başlangıçtan önce olamaz.');
        if ($var) {
            if ($var['bas'] === $rb && $var['plan_bitis'] === $rs) continue;
            foreach ($d['rotasyonlar'] as &$r) if ($r['id'] === $var['id']) { $r['bas'] = $rb; $r['plan_bitis'] = $rs; $r['elle_bitis'] = ''; }
            unset($r);
            pt_profil_log($d, $kim, $a, $info['ad'] . ' rotasyonu', pt_tarih_tr($var['bas']) . ' – ' . pt_tarih_tr($var['plan_bitis']), pt_tarih_tr($rb) . ' – ' . pt_tarih_tr($rs));
        } else {
            $d['rotasyonlar'][] = ['id' => bin2hex(random_bytes(4)), 'kisi_id' => $kid, 'bolum' => $kod, 'bas' => $rb, 'plan_bitis' => $rs,
                                   'elle_bitis' => '', 'not' => 'Asistan profilinden', 'kaynak' => 'profil'];
            pt_profil_log($d, $kim, $a, $info['ad'] . ' rotasyonu', '', pt_tarih_tr($rb) . ' – ' . pt_tarih_tr($rs));
        }
    }

    // Şu an nerede (+ rotasyondaysa başlangıç/bitiş) + Eğitim ASM birimi + telefon (yalnızca profilde saklanır)
    // İlk 4 aydaki asistana "şu an nerede" sorulmaz: klinikte sayılır.
    if ((string)($g['nerede'] ?? '') === '' && pt_rotasyon_oncesi((string)($a['baslangic'] ?? ''))) $g['nerede'] = 'klinik';
    [$nh, $nv] = pt_nerede_dogrula($g);
    if ($nh !== null) return $hata($nh);
    ['nerede' => $nerede, 'nerede_rot' => $nrot, 'asm_birim' => $asm] = $nv;
    $tel = pt_telefon_norm($g['telefon'] ?? '');
    if ($tel === '') return $hata('Cep telefonunu 05XX XXX XX XX biçiminde girin.');

    $tc = pt_tc_norm($g['tc'] ?? '');
    if (!pt_tc_gecerli($tc)) return $hata('T.C. kimlik numarasını 11 hane olarak ve doğru girin.');

    $eskiP = $a['profil'] ?? [];
    $yeniP = ['nerede' => $nerede, 'nerede_rot' => $nrot, 'asm_birim' => $asm, 'nerede_bas' => $nv['r_bas'], 'nerede_bit' => $nv['r_bit'], 'nerede_belirsiz' => $nv['belirsiz'], 'telefon' => $tel, 'tc_girildi' => true, 'tarih' => time(), 'guncelleyen' => (string)$kim];
    $etiket = function ($p) {
        $n = $p['nerede'] ?? ''; if ($n === '') return '';
        return PT_PROFIL_NEREDE[$n] . (($p['nerede_rot'] ?? '') !== '' ? ': ' . pt_rotasyon_kisa_ad($p['nerede_rot']) : '');
    };
    if ($etiket($eskiP) !== $etiket($yeniP)) pt_profil_log($d, $kim, $a, 'Şu an nerede', $etiket($eskiP), $etiket($yeniP));
    if (($eskiP['asm_birim'] ?? '') !== $asm) pt_profil_log($d, $kim, $a, 'Eğitim ASM birimi', $eskiP['asm_birim'] ?? '', $asm);
    if (($eskiP['telefon'] ?? '') !== $tel) pt_profil_log($d, $kim, $a, 'Cep telefonu', '', 'güncellendi');   // numara kayda yazılmaz
    if (($a['tc'] ?? '') !== $tc) { pt_profil_log($d, $kim, $a, 'T.C. kimlik no', '', 'güncellendi'); $a['tc'] = $tc; }   // numara kayda yazılmaz
    pt_beyan_yaz($d, $a, $nv, $kim);
    $a['ay_beyan'] = date('Y-m');
    if (!pt_profil_dolu($a)) pt_profil_log($d, $kim, $a, 'Profil formu', '', 'ilk kez dolduruldu');
    $a['profil'] = $yeniP;
    return null;
}

// Seçili ay için 3 resmi belgenin tüm satır ve toplamlarını tek kaynaktan hesaplar
function pt_ay_hesapla($d, $ym) {
    [$yil, $ay] = array_map('intval', explode('-', $ym));
    $gunSayisi = cal_days_in_month(CAL_GREGORIAN, $ay, $yil);
    $ayBas = sprintf('%04d-%02d-01', $yil, $ay);
    $aySon = sprintf('%04d-%02d-%02d', $yil, $ay, $gunSayisi);
    $gunDurumlari = pt_ay_gun_durumlari($d, $ym);

    // Ayın çalışılması gereken standart mesai saati
    $tamIsGunu = 0;
    $yarimIsGunu = 0;
    foreach ($gunDurumlari as $durum) {
        if ($durum === 'mesai') $tamIsGunu++;
        elseif ($durum === 'yarim') $yarimIsGunu++;
    }
    $gerekenSaat = ($tamIsGunu + $yarimIsGunu * 0.5) * 8;

    // Onaylı izinleri kişiye göre grupla
    $onayliIzin = [];
    foreach ($d['izinler'] as $iz) {
        if (($iz['durum'] ?? 'onayli') !== 'onayli') continue;
        $onayliIzin[$iz['kisi_id']][] = $iz;
    }

    // Tüm rotasyonların efektif tarihlerini hesapla
    $kisiRotasyon = [];
    $tumEfektifRot = [];
    foreach ($d['rotasyonlar'] as $rot) {
        $kid = $rot['kisi_id'];
        $ef = pt_rotasyon_efektif($rot, $onayliIzin[$kid] ?? []);
        $birlesik = $rot + $ef;
        $kisiRotasyon[$kid][] = $birlesik;
        $tumEfektifRot[] = $birlesik;
    }

    // Kişi haritası
    $kisiler = [];
    foreach ($d['asistanlar'] as $a) $kisiler[$a['id']] = $a;

    // Bu ayda geçerli Eğitim ASM atamaları (asıl, vekalet, hemşire)
    $kisiAsmGun = [];     // [kisi_id][ymd] = true (hem asıl hem vekalet -> 08 17 alır)
    $kisiAsilBirim = [];  // [kisi_id] = birim sıra no (0..7) — Bölüm Puantajında ilk 8 satıra dizmek için
    $birimSira = array_flip(PT_ASM_BIRIMLER);

    foreach ($d['asm_atama'] as $at) {
        $b = ($at['bas'] ?? '') !== '' ? $at['bas'] : $ayBas;
        $s = ($at['bitis'] ?? '') !== '' ? $at['bitis'] : '9999-12-31';
        if ($s < $ayBas || $b > $aySon) continue;
        if (($at['tur'] ?? 'asil') === 'hemsire' || empty($at['kisi_id'])) continue;
        $kid = $at['kisi_id'];
        $kesBas = max($b, $ayBas);
        $kesBit = min($s, $aySon);
        for ($t = $kesBas; $t <= $kesBit; $t = pt_gun_ekle($t, 1)) {
            $kisiAsmGun[$kid][$t] = $at['birim'];
        }
        if (($at['tur'] ?? 'asil') === 'asil' && isset($birimSira[$at['birim']])) {
            // Bölüm puantajında Eğitim ASM asıl asistanları üstte yer alır
            if (!isset($kisiAsilBirim[$kid]) || $birimSira[$at['birim']] < $kisiAsilBirim[$kid]) {
                $kisiAsilBirim[$kid] = $birimSira[$at['birim']];
            }
        }
    }

    // 1) BÖLÜM PUANTAJ LİSTESİ SATIRLARI
    // Aktif kişileri sırala: önce bu ay asıl Eğitim ASM görevlisi olanlar (sira / birim sırasına göre), sonra diğerleri (sira / eklenme sırasına göre)
    $aktifListesi = [];
    foreach ($d['asistanlar'] as $idx => $a) {
        $basT = trim((string)($a['baslangic'] ?? ''));
        $ayrT = trim((string)($a['ayrilis'] ?? ''));
        if (($a['durum'] ?? 'aktif') === 'ayrildi' && ($ayrT === '' || $ayrT < $ayBas)) continue;
        if ($basT !== '' && $basT > $aySon) continue;
        $a['_idx'] = $idx;
        $aktifListesi[] = $a;
    }
    usort($aktifListesi, function ($x, $y) use ($kisiAsilBirim) {
        $xAsm = isset($kisiAsilBirim[$x['id']]) ? 0 : 1;
        $yAsm = isset($kisiAsilBirim[$y['id']]) ? 0 : 1;
        if ($xAsm !== $yAsm) return $xAsm <=> $yAsm;
        $xs = (int)($x['sira'] ?? ($x['_idx'] + 1));
        $ys = (int)($y['sira'] ?? ($y['_idx'] + 1));
        if ($xs !== $ys) return $xs <=> $ys;
        return $x['_idx'] <=> $y['_idx'];
    });

    $bolumSatirlari = [];
    $asmUstSayi = 0;
    foreach ($aktifListesi as $a) {
        $kid = $a['id'];
        $basT = trim((string)($a['baslangic'] ?? ''));
        $ayrT = trim((string)($a['ayrilis'] ?? ''));
        $gunHucre = [];
        $gun0816 = 0.0;
        $gun0817 = 0.0;
        $bolumdeEnAzBirIsGunu = false;
        $ilkBolumGunu = null; // ay ortası rotasyondan dönenleri dönüş tarihine göre sıralamak için

        for ($g = 1; $g <= $gunSayisi; $g++) {
            $ymd = sprintf('%04d-%02d-%02d', $yil, $ay, $g);
            $durum = $gunDurumlari[$ymd];
            if ($basT !== '' && $ymd < $basT) { $gunHucre[$g] = ''; continue; }
            if ($ayrT !== '' && $ymd > $ayrT) { $gunHucre[$g] = ''; continue; }

            // Kişi bu tarihte dış rotasyonda mı?
            $rotasyonda = false;
            foreach ($kisiRotasyon[$kid] ?? [] as $rot) {
                if ($rot['bas'] <= $ymd && $ymd <= $rot['bitis']) { $rotasyonda = true; break; }
            }
            if ($rotasyonda) { $gunHucre[$g] = ''; continue; }

            // Hafta sonu ve tam gün resmi tatilde hücre boş kalır
            if ($durum === 'haftasonu' || $durum === 'tam') { $gunHucre[$g] = ''; continue; }

            // Kişi bugün dış rotasyonda değil ve bugün bir iş günü (veya yarım iş günü) -> Bölüm Puantajında yer alır!
            $bolumdeEnAzBirIsGunu = true;
            if ($ilkBolumGunu === null) $ilkBolumGunu = $g;

            // Onaylı izin/rapor var mı?
            $izinKod = '';
            foreach ($onayliIzin[$kid] ?? [] as $iz) {
                if ($iz['bas'] <= $ymd && $ymd <= $iz['bitis']) { $izinKod = $iz['kod']; break; }
            }
            if ($izinKod !== '') {
                $gunHucre[$g] = $izinKod;
                continue;
            }

            // Çalışıyor: Eğitim ASM (asıl veya vekalet) ise 08 17, değilse 0816; yarım gün (Arefe) ise hücrede '08 12', toplamına +0,5
            $asmde = !empty($kisiAsmGun[$kid][$ymd]);
            if ($durum === 'yarim') {
                $gunHucre[$g] = '08 12';
                if ($asmde) $gun0817 += 0.5; else $gun0816 += 0.5;
            } else {
                if ($asmde) {
                    $gunHucre[$g] = '08 17';
                    $gun0817 += 1.0;
                } else {
                    $gunHucre[$g] = '0816';
                    $gun0816 += 1.0;
                }
            }
        }

        if (!$bolumdeEnAzBirIsGunu && !isset($kisiAsilBirim[$kid])) continue;
        $asilAsm = isset($kisiAsilBirim[$kid]);
        if ($asilAsm) $asmUstSayi++;
        $bolumSatirlari[] = [
            'kisi'           => $a,
            'asil_asm'       => $asilAsm,
            'ilk_bolum_gunu' => $ilkBolumGunu ?? 99,
            'gunler'         => $gunHucre,
            'gereken_saat'   => $gerekenSaat,
            'gun_0816'       => $gun0816,
            'gun_0817'       => $gun0817,
            'toplam_saat'    => ($gun0816 + $gun0817) * 8,
            'fazla_mesai'    => 0.0,
        ];
    }

    // Ay ortasında rotasyondan dönenler (`ilk_bolum_gunu > 1` ve asıl ASM olmayanlar) kendi aralarında dönüş gününe göre en altta yer alır (Ekim tablosundaki gibi)
    usort($bolumSatirlari, function ($x, $y) {
        if ($x['asil_asm'] !== $y['asil_asm']) return $x['asil_asm'] ? -1 : 1;
        $xDonus = !$x['asil_asm'] && $x['ilk_bolum_gunu'] > 1 ? 1 : 0;
        $yDonus = !$y['asil_asm'] && $y['ilk_bolum_gunu'] > 1 ? 1 : 0;
        if ($xDonus !== $yDonus) return $xDonus <=> $yDonus;
        if ($xDonus && $x['ilk_bolum_gunu'] !== $y['ilk_bolum_gunu']) return $x['ilk_bolum_gunu'] <=> $y['ilk_bolum_gunu'];
        $xs = (int)($x['kisi']['sira'] ?? ($x['kisi']['_idx'] + 1));
        $ys = (int)($y['kisi']['sira'] ?? ($y['kisi']['_idx'] + 1));
        return [$xs, $x['kisi']['_idx']] <=> [$ys, $y['kisi']['_idx']];
    });

    // 2) ZORUNLU ROTASYON MUTEMET LİSTESİ SATIRLARI
    $rotSatirlari = [];
    foreach ($tumEfektifRot as $rot) {
        if ($rot['bitis'] < $ayBas || $rot['bas'] > $aySon) continue;
        $kisi = $kisiler[$rot['kisi_id']] ?? null;
        if (!$kisi) continue;
        $ayIciBas = max($rot['bas'], $ayBas);
        $ayIciBit = min($rot['bitis'], $aySon);
        $rotSatirlari[] = [
            'rot'        => $rot,
            'kisi'       => $kisi,
            'ad_soyad'   => pt_tr_buyuk($kisi['ad']),
            'unvan'      => 'Asistan Dr.',
            'bolum_resmi'=> pt_rotasyon_resmi_ad($rot['bolum']),
            'bolum_kisa' => pt_rotasyon_kisa_ad($rot['bolum']),
            'ay_bas'     => $ayIciBas,
            'ay_bit'     => $ayIciBit,
        ];
    }
    usort($rotSatirlari, function ($x, $y) {
        if ($x['ay_bit'] !== $y['ay_bit']) return $x['ay_bit'] <=> $y['ay_bit'];
        if ($x['ay_bas'] !== $y['ay_bas']) return $x['ay_bas'] <=> $y['ay_bas'];
        if ($x['bolum_resmi'] !== $y['bolum_resmi']) return strcmp($x['bolum_resmi'], $y['bolum_resmi']);
        return strcmp($x['ad_soyad'], $y['ad_soyad']);
    });

    // 3) EĞİTİM ASM ÇALIŞMA BİLDİRİM FORMU (Asistan-Hemşire + Eğitim Sorumlusu)
    // Resmi tatil düşümü: ay ayarında elle girilmişse o; yoksa ay içindeki hafta içi tam+yarım resmi tatillerin toplamı (ör. Ekim 28 yarım + 29 tam = 1.5; diğer normal aylarda 0 ise 0)
    $varsayilanAsmTatil = 0.0;
    foreach ($gunDurumlari as $ymd => $durum) {
        if ($durum === 'tam') $varsayilanAsmTatil += 1.0;
        elseif ($durum === 'yarim') $varsayilanAsmTatil += 0.5;
    }
    $ayarliDusum = $d['ay_ayar'][$ym]['asm_tatil_dusum'] ?? null;
    $asmTatilDusum = ($ayarliDusum !== null && $ayarliDusum !== '') ? (float)$ayarliDusum : $varsayilanAsmTatil;

    // Tatil günlerini tarih bazında ağırlıklandır (kişinin görev aralığına düşen kısmı düşmek için)
    $tatilAgirlik = [];
    if ($asmTatilDusum > 0) {
        if ($ayarliDusum === null || $ayarliDusum === '' || abs($asmTatilDusum - $varsayilanAsmTatil) < 0.01) {
            foreach ($gunDurumlari as $ymd => $durum) {
                if ($durum === 'tam') $tatilAgirlik[$ymd] = 1.0;
                elseif ($durum === 'yarim') $tatilAgirlik[$ymd] = 0.5;
            }
        }
    }

    $asmAtamalari = [];
    foreach ($d['asm_atama'] as $at) {
        $b = ($at['bas'] ?? '') !== '' ? $at['bas'] : $ayBas;
        $s = ($at['bitis'] ?? '') !== '' ? $at['bitis'] : $aySon;
        if ($s < $ayBas || $b > $aySon) continue;
        $asmAtamalari[] = $at;
    }
    usort($asmAtamalari, function ($x, $y) use ($birimSira) {
        $bx = $birimSira[$x['birim']] ?? 99;
        $by = $birimSira[$y['birim']] ?? 99;
        if ($bx !== $by) return $bx <=> $by;
        $turSira = ['asil' => 0, 'vekalet' => 1, 'hemsire' => 2];
        $tx = $turSira[$x['tur'] ?? 'asil'] ?? 1;
        $ty = $turSira[$y['tur'] ?? 'asil'] ?? 1;
        if ($tx !== $ty) return $tx <=> $ty;
        return strcmp($x['bas'] ?? '', $y['bas'] ?? '');
    });

    $asmSatirlari = [];
    foreach ($asmAtamalari as $at) {
        $tur = $at['tur'] ?? 'asil';
        $kesBas = max(($at['bas'] ?? '') !== '' ? $at['bas'] : $ayBas, $ayBas);
        $kesBit = min(($at['bitis'] ?? '') !== '' ? $at['bitis'] : $aySon, $aySon);
        $takvimGun = (float)pt_gun_farki($kesBas, $kesBit);

        $kid = $at['kisi_id'] ?? '';
        $kisi = $kid !== '' ? ($kisiler[$kid] ?? null) : null;
        $tamAd = $kisi ? $kisi['ad'] : ($at['ad_soyad'] ?? '');
        [$adi, $soyadi] = pt_ad_soyad_ayir($tamAd);
        $tc = $kisi ? (string)($kisi['tc'] ?? '') : (string)($at['tc'] ?? '');
        $unvan = $tur === 'hemsire' ? 'HEMŞİRE' : 'ASİSTAN';

        // Görev aralığındaki onaylı izin takvim günlerini düş
        $izinDusum = 0.0;
        if ($kid !== '') {
            for ($t = $kesBas; $t <= $kesBit; $t = pt_gun_ekle($t, 1)) {
                $izinli = false;
                foreach ($onayliIzin[$kid] ?? [] as $iz) {
                    if ($iz['bas'] <= $t && $t <= $iz['bitis']) { $izinli = true; break; }
                }
                if ($izinli) {
                    $izinDusum += 1.0;
                } elseif (isset($tatilAgirlik[$t])) {
                    $izinDusum += $tatilAgirlik[$t];
                }
            }
        } else {
            for ($t = $kesBas; $t <= $kesBit; $t = pt_gun_ekle($t, 1)) {
                if (isset($tatilAgirlik[$t])) $izinDusum += $tatilAgirlik[$t];
            }
        }
        // Özel elle girilmiş asm_tatil_dusum varsa ve tarih ağırlığı yoksa tam ay çalışanlardan düş
        if (!$tatilAgirlik && $asmTatilDusum > 0 && $kesBas === $ayBas && $kesBit === $aySon) {
            $izinDusum += $asmTatilDusum;
        }
        $calisilanGun = max(0.0, $takvimGun - $izinDusum);

        $asmSatirlari[] = [
            'atama'   => $at,
            'kisi'    => $kisi,
            'tc'      => $tc,
            'adi'     => $adi,
            'soyadi'  => $soyadi,
            'unvan'   => $unvan,
            'birim'   => $at['birim'],
            'tur'     => $tur,
            'bas'     => $kesBas,
            'bitis'   => $kesBit,
            'gun'     => $calisilanGun,
        ];
    }

    return [
        'ym'               => $ym,
        'yil'              => $yil,
        'ay'               => $ay,
        'ay_ad'            => PT_AYLAR[$ay],
        'ay_yazi'          => PT_AYLAR_YAZI[$ay],
        'gun_sayisi'       => $gunSayisi,
        'ay_bas'           => $ayBas,
        'ay_son'           => $aySon,
        'gun_durumlari'    => $gunDurumlari,
        'gereken_saat'     => $gerekenSaat,
        'asm_tatil_dusum'  => $asmTatilDusum,
        'varsayilan_dusum' => $varsayilanAsmTatil,
        'asm_ust_sayi'     => $asmUstSayi,
        'bolum'            => $bolumSatirlari,
        'rotasyon'         => $rotSatirlari,
        'asm'              => $asmSatirlari,
        'sorumlu'          => pt_sorumlu_cizelge($d, $ym, $gunDurumlari),
    ];
}

// Kişi bazlı toplam rotasyon (9 zorunlu TUK rotasyonu) ve toplam Eğitim ASM süresi özeti
function pt_kisi_ilerleme($d, $bugun = null) {
    if ($bugun === null) $bugun = date('Y-m-d');
    $onayliIzin = [];
    foreach ($d['izinler'] as $iz) {
        if (($iz['durum'] ?? 'onayli') === 'onayli') $onayliIzin[$iz['kisi_id']][] = $iz;
    }

    $out = [];
    foreach ($d['asistanlar'] as $a) {
        $kid = $a['id'];
        $rotDurum = [];
        foreach (PT_ROTASYONLAR as $kod => $info) {
            $rotDurum[$kod] = ['hedef_ay' => $info['ay'], 'kayitlar' => [], 'durum' => 'bekliyor', 'uzama_gun' => 0];
        }
        $digerRot = [];
        $toplamUzama = 0;
        foreach ($d['rotasyonlar'] as $rot) {
            if ($rot['kisi_id'] !== $kid) continue;
            $ef = pt_rotasyon_efektif($rot, $onayliIzin[$kid] ?? []);
            $kayit = $rot + $ef;
            $toplamUzama += $ef['uzama_gun'];
            $kod = $rot['bolum'];
            if (isset($rotDurum[$kod])) {
                $rotDurum[$kod]['kayitlar'][] = $kayit;
                $rotDurum[$kod]['uzama_gun'] += $ef['uzama_gun'];
                if ($ef['bitis'] < $bugun) {
                    if ($rotDurum[$kod]['durum'] !== 'aktif') $rotDurum[$kod]['durum'] = 'tamam';
                } elseif ($ef['bas'] <= $bugun && $bugun <= $ef['bitis']) {
                    $rotDurum[$kod]['durum'] = 'aktif';
                } elseif ($rotDurum[$kod]['durum'] === 'bekliyor') {
                    $rotDurum[$kod]['durum'] = 'planli';
                }
            } else {
                $digerRot[] = $kayit;
            }
        }

        // Eğitim ASM toplam takvim günü (bugüne kadar tamamlanan/çalışılan günler, onaylı izinler düşülerek)
        $asmGun = 0;
        $asmBirimler = [];
        foreach ($d['asm_atama'] as $at) {
            if (($at['kisi_id'] ?? '') !== $kid || ($at['tur'] ?? 'asil') === 'hemsire') continue;
            $b = $at['bas'] ?? '';
            if ($b === '' || $b > $bugun) continue;
            $s = ($at['bitis'] ?? '') !== '' ? min($at['bitis'], $bugun) : $bugun;
            if ($s < $b) continue;
            $gun = pt_gun_farki($b, $s);
            foreach ($onayliIzin[$kid] ?? [] as $iz) {
                $kb = max($b, $iz['bas']);
                $ks = min($s, $iz['bitis']);
                if ($kb <= $ks) $gun -= pt_gun_farki($kb, $ks);
            }
            $asmGun += max(0, $gun);
            $asmBirimler[$at['birim']] = true;
        }

        $tamamSayi = 0;
        $tamamAy = 0;
        foreach ($rotDurum as $kod => $rd) {
            if ($rd['durum'] === 'tamam') { $tamamSayi++; $tamamAy += $rd['hedef_ay']; }
        }

        $out[$kid] = [
            'kisi'         => $a,
            'rotasyonlar'  => $rotDurum,
            'diger_rot'    => $digerRot,
            'tamam_sayi'   => $tamamSayi,
            'tamam_ay'     => $tamamAy,
            'toplam_uzama' => $toplamUzama,
            'asm_gun'      => $asmGun,
            'asm_birimler' => array_keys($asmBirimler),
        ];
    }
    return $out;
}

// ---- Mevcut Excel (.xlsx) ve Word (.docx) dosyalarından içe aktarma yardımcıları ----
function pt_xlsx_oku_tum_sayfalar($dosya) {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Sunucuda ZipArchive eklentisi bulunamadı.');
    $z = new ZipArchive();
    if ($z->open($dosya) !== true) throw new RuntimeException('Excel dosyası (.xlsx) açılamadı.');
    $ss = [];
    if (($x = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($x);
        if ($sx !== false) foreach ($sx->si as $si) {
            $t = isset($si->t) ? (string)$si->t : '';
            foreach ($si->r as $r) $t .= (string)$r->t;
            $ss[] = $t;
        }
    }
    $sayfaHarita = [];
    $wb = $z->getFromName('xl/workbook.xml');
    $rels = $z->getFromName('xl/_rels/workbook.xml.rels');
    if ($wb && $rels) {
        $w = simplexml_load_string($wb);
        $rxml = simplexml_load_string($rels);
        $hedefler = [];
        if ($rxml !== false) foreach ($rxml->Relationship as $rel) {
            $t = ltrim((string)$rel['Target'], '/');
            $hedefler[(string)$rel['Id']] = strpos($t, 'xl/') === 0 ? $t : 'xl/' . $t;
        }
        if ($w !== false) {
            $w->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            foreach ($w->xpath('//m:sheets/m:sheet') ?: [] as $sh) {
                $ad = (string)$sh['name'];
                $rid = (string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                if (isset($hedefler[$rid])) $sayfaHarita[$ad] = $hedefler[$rid];
            }
        }
    }
    if (!$sayfaHarita) $sayfaHarita['Sayfa1'] = 'xl/worksheets/sheet1.xml';

    $sonuc = [];
    foreach ($sayfaHarita as $ad => $yol) {
        $xmlStr = $z->getFromName($yol);
        if ($xmlStr === false) continue;
        $sx = simplexml_load_string($xmlStr);
        if ($sx === false || !isset($sx->sheetData)) continue;
        $satirlar = [];
        foreach ($sx->sheetData->row as $row) {
            $rNo = (int)$row['r'];
            $sat = [];
            foreach ($row->c as $c) {
                $ref = (string)$c['r'];
                $harf = preg_replace('/\d+/', '', $ref);
                $colIdx = 0;
                for ($i = 0, $n = strlen($harf); $i < $n; $i++) $colIdx = $colIdx * 26 + (ord($harf[$i]) - 64);
                $tip = (string)$c['t'];
                $val = '';
                if ($tip === 's') $val = $ss[(int)$c->v] ?? '';
                elseif ($tip === 'inlineStr') $val = isset($c->is->t) ? (string)$c->is->t : '';
                else $val = isset($c->v) ? (string)$c->v : '';
                $sat[$colIdx] = trim($val);
            }
            if ($sat) $satirlar[$rNo] = $sat;
        }
        $sonuc[$ad] = $satirlar;
    }
    $z->close();
    return $sonuc;
}

function pt_docx_tablo_satirlari($dosya) {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Sunucuda ZipArchive eklentisi bulunamadı.');
    $z = new ZipArchive();
    if ($z->open($dosya) !== true) throw new RuntimeException('Word dosyası (.docx) açılamadı.');
    $xmlStr = $z->getFromName('word/document.xml');
    $z->close();
    if ($xmlStr === false) throw new RuntimeException('Word belgesi içeriği okunamadı.');
    $sx = simplexml_load_string($xmlStr);
    if ($sx === false) throw new RuntimeException('Word XML yapısı okunamadı.');
    $sx->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $out = [];
    foreach ($sx->xpath('//w:tbl/w:tr') ?: [] as $tr) {
        $tr->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $hucreler = [];
        foreach ($tr->xpath('./w:tc') ?: [] as $tc) {
            $tc->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $parcalar = [];
            foreach ($tc->xpath('.//w:t') ?: [] as $t) $parcalar[] = (string)$t;
            $hucreler[] = trim(preg_replace('/\s+/u', ' ', implode('', $parcalar)));
        }
        if ($hucreler) $out[] = $hucreler;
    }
    return $out;
}

function pt_esnek_tarih($deger, $varsayilanYm = '') {
    $s = trim((string)$deger);
    if ($s === '') return '';
    // Excel seri gün numarası (ör. 46296 -> 2026-10-01)
    if (is_numeric($s) && (float)$s > 30000 && (float)$s < 70000) {
        $unix = ((int)round((float)$s) - 25569) * 86400;
        return gmdate('Y-m-d', $unix);
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) return "{$m[1]}-{$m[2]}-{$m[3]}";
    if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})/', $s, $m)) {
        $y = strlen($m[3]) === 2 ? (2000 + (int)$m[3]) : (int)$m[3];
        return sprintf('%04d-%02d-%02d', $y, (int)$m[2], (int)$m[1]);
    }
    return '';
}

function pt_kisi_bul_veya_ekle(&$d, $adSoyad, $tc = '') {
    $temiz = ad_bas(preg_replace('/\s+/u', ' ', trim((string)$adSoyad)));
    if ($temiz === '') return null;
    $anahtar = kat_katla($temiz);
    // Bilinen küçük yazım farkı eşleştirmesi
    foreach ($d['asistanlar'] as &$a) {
        if (kat_katla($a['ad']) === $anahtar) {
            if ($tc !== '' && preg_match('/^\d{11}$/', $tc) && empty($a['tc'])) $a['tc'] = $tc;
            return $a['id'];
        }
    }
    unset($a);
    // Kullanıcı hesabıyla otomatik eşleştir
    $kul = '';
    foreach (tum_ek_hesaplar() as $hesapAd => $hk) {
        if ($hk['isim'] !== '' && kat_katla($hk['isim']) === $anahtar) { $kul = $hesapAd; break; }
    }
    if ($kul === '') {
        $aday = kullanici_adi_uret($temiz);
        if ($aday !== '' && ($bul = kullanici_bul($aday)) && $bul['ek']) $kul = $bul['ad'];
    }
    $id = bin2hex(random_bytes(4));
    $d['asistanlar'][] = [
        'id'        => $id,
        'ad'        => $temiz,
        'kullanici' => $kul,
        'tc'        => preg_match('/^\d{11}$/', $tc) ? $tc : '',
        'baslangic' => '',
        'ayrilis'   => '',
        'durum'     => 'aktif',
        'sira'      => count($d['asistanlar']) + 1,
    ];
    return $id;
}

function pt_aktar_bolum_xlsx(&$d, $dosya, $ym) {
    $sayfalar = pt_xlsx_oku_tum_sayfalar($dosya);
    $hedef = $sayfalar['Puantaj Listesi'] ?? null;
    if (!$hedef) {
        foreach ($sayfalar as $ad => $satirlar) {
            if ($ad === 'Dışa Aktarma Özeti') continue;
            $hedef = $satirlar; break;
        }
    }
    if (!$hedef) throw new RuntimeException('Bölüm puantaj sayfası bulunamadı.');
    [$yil, $ay] = array_map('intval', explode('-', $ym));
    $gunSayisi = cal_days_in_month(CAL_GREGORIAN, $ay, $yil);
    $gunDurumlari = pt_ay_gun_durumlari($d, $ym);
    $kisiSayi = 0; $izinSayi = 0;
    foreach ($hedef as $rNo => $sat) {
        $sn = $sat[1] ?? '';
        $ad = $sat[2] ?? '';
        if (!is_numeric($sn) || (int)$sn < 1 || $ad === '' || kat_katla($ad) === ' adi soyadi ') continue;
        $kid = pt_kisi_bul_veya_ekle($d, $ad);
        if (!$kid) continue;
        $kisiSayi++;
        // Gün hücrelerindeki izin kodlarını ardışık bloklar halinde yakala (hafta sonu boşluklarını aynı izin koduysa birleştir)
        $aktifKod = ''; $blokBas = ''; $blokSon = '';
        for ($g = 1; $g <= $gunSayisi; $g++) {
            $ymd = sprintf('%04d-%02d-%02d', $yil, $ay, $g);
            $val = pt_tr_buyuk($sat[4 + $g] ?? '');
            $normMap = ['Yİ' => 'Y.İ', 'Eİ' => 'E.İ', 'Dİ' => 'D.İ', 'Öİ' => 'Ö.İ', 'Nİ' => 'N.İ', 'GG' => 'G.G', 'Rİ' => 'R.İ', 'Şİ' => 'Ş.İ', 'İİ' => 'İ.İ', 'Üİ' => 'Ü.İ', 'Bİ' => 'B.İ', 'RFKİ' => 'RFK.İ'];
            if (isset($normMap[$val])) $val = $normMap[$val];
            if (isset(PT_IZIN_KODLARI[$val])) {
                if ($aktifKod === $val) {
                    $blokSon = $ymd;
                } else {
                    if ($aktifKod !== '') $izinSayi += pt_izin_yoksa_ekle($d, $kid, $aktifKod, $blokBas, $blokSon);
                    $aktifKod = $val; $blokBas = $ymd; $blokSon = $ymd;
                }
            } elseif ($val !== '' || in_array($gunDurumlari[$ymd] ?? '', ['mesai', 'yarim'], true)) {
                // Çalışma günü veya dış rotasyon iş günü geldi -> açık izin bloğunu kapat
                if ($aktifKod !== '') {
                    $izinSayi += pt_izin_yoksa_ekle($d, $kid, $aktifKod, $blokBas, $blokSon);
                    $aktifKod = '';
                }
            }
        }
        if ($aktifKod !== '') $izinSayi += pt_izin_yoksa_ekle($d, $kid, $aktifKod, $blokBas, $blokSon);
    }
    return [$kisiSayi, $izinSayi];
}

function pt_izin_yoksa_ekle(&$d, $kid, $kod, $bas, $bitis) {
    foreach ($d['izinler'] as $iz) {
        if ($iz['kisi_id'] === $kid && $iz['kod'] === $kod && !(($iz['bitis'] < $bas) || ($iz['bas'] > $bitis))) return 0;
    }
    $d['izinler'][] = [
        'id'       => bin2hex(random_bytes(4)),
        'kisi_id'  => $kid,
        'kod'      => $kod,
        'bas'      => $bas,
        'bitis'    => $bitis,
        'aciklama' => 'Excel dosyasından aktarıldı',
        'durum'    => 'onayli',
        'ekleyen'  => $_SESSION['kullanici'] ?? 'sistem',
        'zaman'    => time(),
    ];
    return 1;
}

function pt_aktar_rotasyon_docx(&$d, $dosya, $ym) {
    $satirlar = pt_docx_tablo_satirlari($dosya);
    $eklenen = 0;
    foreach ($satirlar as $h) {
        if (count($h) < 6 || !preg_match('/^\d+$/', $h[0])) continue;
        $ad = $h[1];
        $bolum = pt_rotasyon_kod_bul($h[3]);
        $bas = pt_esnek_tarih($h[4], $ym);
        $bit = pt_esnek_tarih($h[5], $ym);
        if ($ad === '' || $bas === '' || $bit === '') continue;
        $kid = pt_kisi_bul_veya_ekle($d, $ad);
        if (!$kid) continue;
        $var = false;
        foreach ($d['rotasyonlar'] as &$r) {
            if ($r['kisi_id'] === $kid && $r['bolum'] === $bolum && !($r['plan_bitis'] < pt_gun_ekle($bas, -2) || $r['bas'] > pt_gun_ekle($bit, 2))) {
                if ($bas < $r['bas']) $r['bas'] = $bas;
                if ($bit > $r['plan_bitis']) $r['plan_bitis'] = $bit;
                $var = true; break;
            }
        }
        unset($r);
        if (!$var) {
            $d['rotasyonlar'][] = [
                'id'         => bin2hex(random_bytes(4)),
                'kisi_id'    => $kid,
                'bolum'      => $bolum,
                'bas'        => $bas,
                'plan_bitis' => $bit,
                'elle_bitis' => '',
                'not'        => '',
            ];
            $eklenen++;
        }
    }
    return $eklenen;
}

function pt_aktar_asm_xlsx(&$d, $dosya, $ym) {
    $sayfalar = pt_xlsx_oku_tum_sayfalar($dosya);
    $hedef = $sayfalar['Asistan-Hemşire'] ?? null;
    if (!$hedef) {
        foreach ($sayfalar as $ad => $satirlar) {
            if ($ad === 'Dışa Aktarma Özeti' || $ad === 'Eğitim Sorumlusu') continue;
            $hedef = $satirlar; break;
        }
    }
    if (!$hedef) throw new RuntimeException('Eğitim ASM Asistan-Hemşire sayfası bulunamadı.');
    [$yil, $ay] = array_map('intval', explode('-', $ym));
    $ayBas = sprintf('%04d-%02d-01', $yil, $ay);
    $aySon = sprintf('%04d-%02d-%02d', $yil, $ay, cal_days_in_month(CAL_GREGORIAN, $ay, $yil));

    $birimGoruldu = [];
    $eklenen = 0;
    foreach ($hedef as $sat) {
        // B sütunu (2) veya A sütunu (1) S.N. olabilir
        $kaydir = (isset($sat[2]) && preg_match('/^\d+$/', $sat[2])) ? 1 : ((isset($sat[1]) && preg_match('/^\d+$/', $sat[1])) ? 0 : -1);
        if ($kaydir < 0) continue;
        $tc = preg_replace('/\D+/', '', $sat[2 + $kaydir] ?? '');
        $adi = trim($sat[3 + $kaydir] ?? '');
        $soyadi = trim($sat[4 + $kaydir] ?? '');
        $unvan = pt_tr_buyuk($sat[5 + $kaydir] ?? 'ASİSTAN');
        $birimHam = pt_tr_buyuk(preg_replace('/\s+/u', ' ', $sat[6 + $kaydir] ?? ''));
        $bas = pt_esnek_tarih($sat[7 + $kaydir] ?? '', $ym) ?: $ayBas;
        $bit = pt_esnek_tarih($sat[8 + $kaydir] ?? '', $ym) ?: $aySon;
        if ($adi === '' && $soyadi === '') continue;

        $birim = $birimHam;
        foreach (PT_ASM_BIRIMLER as $b) {
            if (strpos($birimHam, $b) !== false || preg_replace('/\D+/', '', $birimHam) === preg_replace('/\D+/', '', $b)) {
                $birim = $b; break;
            }
        }

        $tamAd = trim("$adi $soyadi");
        if (strpos($unvan, 'HEMŞİRE') !== false || strpos($unvan, 'HEMSIRE') !== false) {
            $tur = 'hemsire';
            $kid = '';
        } else {
            $kid = pt_kisi_bul_veya_ekle($d, $tamAd, $tc);
            $tur = empty($birimGoruldu[$birim]) ? 'asil' : 'vekalet';
            $birimGoruldu[$birim] = true;
        }

        $var = false;
        foreach ($d['asm_atama'] as &$at) {
            $cakisma = !($at['bitis'] !== '' && $at['bitis'] < pt_gun_ekle($bas, -1))
                && !($at['bas'] > pt_gun_ekle($bit, 1));
            if ($at['birim'] === $birim && ($at['tur'] ?? 'asil') === $tur && (($kid !== '' && ($at['kisi_id'] ?? '') === $kid) || ($kid === '' && kat_katla($at['ad_soyad'] ?? '') === kat_katla($tamAd))) && $cakisma) {
                if ($bas < $at['bas']) $at['bas'] = $bas;
                if ($at['bitis'] !== '' && $bit > $at['bitis']) $at['bitis'] = $bit;
                $var = true; break;
            }
        }
        unset($at);
        if (!$var) {
            $d['asm_atama'][] = [
                'id'       => bin2hex(random_bytes(4)),
                'birim'    => $birim,
                'tur'      => $tur,
                'kisi_id'  => $kid,
                'ad_soyad' => $kid === '' ? ad_bas($tamAd) : '',
                'tc'       => $kid === '' && preg_match('/^\d{11}$/', $tc) ? $tc : '',
                'bas'      => $bas,
                'bitis'    => $bit,
            ];
            $eklenen++;
        }
    }
    return $eklenen;
}
