<?php
// Anketler: tanım, hedefleme, onay sırası, yanıt kaydı, sonuç özeti. ortak.php'nin sonunda yüklenir.
// Veri yalnızca sunucuda durur (depoda yok):
//   .htanketler.php     → anket tanımları (soru, hedef kitle, durum, sahibi olan üye)
//   .htyanit-<id>.php   → o anketin yanıtları; üye kimliği, zaman ya da IP tutulmaz, yeni yanıt rastgele bir sıraya eklenir
// Üye kaydında yalnızca doldurduğu anketlerin kimlikleri durur ('doldurdu'), sırası da zamanı da yoktur.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'anket-veri.php') { http_response_code(403); exit; }

define('ANKET_DOSYA', ANKET_VERI . '/.htanketler.php');

const SORU_TURLERI = ['tek' => 'Tek seçim', 'coklu' => 'Çoklu seçim', 'olcek' => 'Ölçek (1–5)',
                      'kisa' => 'Kısa metin', 'uzun' => 'Uzun metin', 'sayi' => 'Sayı'];
const ANKET_DURUM = ['taslak' => 'Taslak', 'onayda' => 'Onay bekliyor', 'reddedildi' => 'Düzeltme istendi',
                     'yayinda' => 'Yayında', 'kapali' => 'Kapandı'];
const ASISTANLIK_YILLARI = [1 => '1. yıl', 2 => '2. yıl', 3 => '3. yıl', 4 => '4. yıl ve üstü'];
const SORU_ENCOK = 50;
const SECENEK_ENCOK = 20;
const SONUC_ENAZ = 5;            // bu kadar yanıt gelmeden sonuç gösterilmez (az yanıtta kim olduğu tahmin edilebilir)
const KISA_ENCOK = 200;
const UZUN_ENCOK = 2000;

// ---- Dosyalar ----
// Biçim üye dosyasıyla aynı: ilk satır PHP çıkışı, sonrası JSON. $bos: dosya yoksa başlangıç verisi.
function json_dosya($yol, $yaz, array $bos, callable $f) {
    $h = @fopen($yol, $yaz ? 'c+' : 'r');
    if (!$h) { $d = $bos; return $f($d); }
    flock($h, $yaz ? LOCK_EX : LOCK_SH);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $d = $i === false ? $bos : (json_decode(substr($s, $i + 1), true) ?: $bos);
    $once = $d;
    $sonuc = $f($d);
    if ($yaz && $d !== $once) {
        rewind($h); ftruncate($h, 0);
        fwrite($h, "<?php exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($h); @chmod($yol, 0600);
    }
    flock($h, LOCK_UN); fclose($h);
    return $sonuc;
}
function anket_dosya($yaz, callable $f) {
    return json_dosya(ANKET_DOSYA, $yaz, ['anketler' => []], function (&$d) use ($f) {
        if (!isset($d['anketler']) || !is_array($d['anketler'])) $d['anketler'] = [];
        return $f($d);
    });
}
function yanit_yolu($id) { return ANKET_VERI . '/.htyanit-' . preg_replace('/[^a-f0-9]/', '', (string)$id) . '.php'; }
function anket_gecerli_id($id) { return is_string($id) && preg_match('/^[a-f0-9]{10}$/', $id); }

function anket_al($id) {
    if (!anket_gecerli_id($id)) return null;
    return anket_dosya(false, function ($d) use ($id) { return $d['anketler'][$id] ?? null; });
}
function anketler() { return anket_dosya(false, function ($d) { return $d['anketler']; }); }
function anket_guncelle($id, array $degis) {
    return anket_dosya(true, function (&$d) use ($id, $degis) {
        if (!isset($d['anketler'][$id])) return null;
        foreach ($degis as $k => $v) { if ($v === null) unset($d['anketler'][$id][$k]); else $d['anketler'][$id][$k] = $v; }
        return $d['anketler'][$id];
    });
}
function anket_ekle(array $a) {
    return anket_dosya(true, function (&$d) use ($a) {
        do { $a['id'] = bin2hex(random_bytes(5)); } while (isset($d['anketler'][$a['id']]));
        $d['anketler'][$a['id']] = $a;
        return $a;
    });
}
function anket_sil($id) {
    anket_dosya(true, function (&$d) use ($id) { unset($d['anketler'][$id]); });
    @unlink(yanit_yolu($id));
}

// ---- Anket formu denetimi ----
// $g: başlık, açıklama, hedef seçimleri ve sorular (JSON metni ya da dizi). [hatalar, temiz alanlar]
function anket_denetle(array $g) {
    $h = []; $t = [];
    $tek = function ($s) { return trim(preg_replace('/\s+/u', ' ', (string)$s)); };
    $t['baslik'] = $tek($g['baslik'] ?? '');
    if (mb_strlen($t['baslik']) < 5 || mb_strlen($t['baslik']) > 120) $h['baslik'] = 'Başlık 5–120 karakter olmalı.';
    $t['aciklama'] = trim(str_replace("\r", '', (string)($g['aciklama'] ?? '')));
    if (mb_strlen($t['aciklama']) > 1500) $h['aciklama'] = 'Açıklama en çok 1500 karakter olabilir.';

    $yillar = array_values(array_unique(array_map('intval', (array)($g['yillar'] ?? []))));
    $turler = array_values(array_intersect(KURUM_TURLERI, (array)($g['kurum_turleri'] ?? [])));
    $iller = array_values(array_intersect(ILLER, (array)($g['iller'] ?? [])));
    sort($yillar);
    $yillar = array_values(array_filter($yillar, function ($y) { return isset(ASISTANLIK_YILLARI[$y]); }));
    // Hepsi seçiliyse kısıt yok sayılır
    $t['hedef'] = ['yillar' => count($yillar) === count(ASISTANLIK_YILLARI) ? [] : $yillar,
                   'kurum_turleri' => count($turler) === count(KURUM_TURLERI) ? [] : $turler,
                   'iller' => count($iller) === count(ILLER) ? [] : $iller];

    $bitis = trim((string)($g['bitis'] ?? ''));
    if ($bitis === '') $t['bitis'] = '';
    elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bitis) && checkdate((int)substr($bitis, 5, 2), (int)substr($bitis, 8, 2), (int)substr($bitis, 0, 4))
            && $bitis >= date('Y-m-d') && $bitis <= date('Y-m-d', strtotime('+1 year'))) $t['bitis'] = $bitis;
    else $h['bitis'] = 'Bitiş tarihi bugünden sonraki bir yıl içinde olmalı.';

    // Kimler doldurur: 'uye' (hesabı olan asistanlar, hedef kitleye göre; varsayılan), 'herkes' (tek ortak bağlantı, hesapsız)
    // ya da 'davet' (kişiye özel tek kullanımlık bağlantılar, hesapsız)
    $t['erisim'] = in_array($g['erisim'] ?? '', ['herkes', 'davet'], true) ? $g['erisim'] : 'uye';
    if ($t['erisim'] !== 'uye') $t['hedef'] = ['yillar' => [], 'kurum_turleri' => [], 'iller' => []];
    $sorular = $g['sorular'] ?? [];
    if (is_string($sorular)) $sorular = json_decode($sorular, true);
    if (!is_array($sorular)) $sorular = [];
    $t['sorular'] = []; $sh = [];
    foreach (array_values($sorular) as $i => $s) {
        if (!is_array($s)) continue;
        $n = $i + 1;
        $tur = (string)($s['tur'] ?? '');
        $metin = $tek($s['metin'] ?? '');
        if (!isset(SORU_TURLERI[$tur])) { $sh[] = "$n. sorunun türünü seçin."; continue; }
        if (mb_strlen($metin) < 3 || mb_strlen($metin) > 300) $sh[] = "$n. sorunun metni 3–300 karakter olmalı.";
        $soru = ['id' => 's' . $n, 'tur' => $tur, 'metin' => $metin, 'zorunlu' => !empty($s['zorunlu'])];
        if ($tur === 'tek' || $tur === 'coklu') {
            $sec = [];
            foreach ((array)($s['secenekler'] ?? []) as $x) {
                $x = $tek($x);
                if ($x !== '' && !in_array($x, $sec, true)) $sec[] = mb_substr($x, 0, 120);
            }
            if (count($sec) < 2 || count($sec) > SECENEK_ENCOK) $sh[] = "$n. soruya 2–" . SECENEK_ENCOK . ' farklı seçenek yazın.';
            $soru['secenekler'] = $sec;
        }
        if ($tur === 'olcek') {
            $soru['sol'] = mb_substr($tek($s['sol'] ?? ''), 0, 40);
            $soru['sag'] = mb_substr($tek($s['sag'] ?? ''), 0, 40);
        }
        $t['sorular'][] = $soru;
    }
    if (!$t['sorular'] && !$sh) $sh[] = 'En az bir soru ekleyin.';
    if (count($t['sorular']) > SORU_ENCOK) $sh[] = 'En çok ' . SORU_ENCOK . ' soru olabilir.';
    if ($sh) $h['sorular'] = implode(' ', array_slice($sh, 0, 5));
    return [$h, $t];
}

// ---- Yetki ve hedefleme ----
// Anket yöneticisi (onay sırası, bütün sonuçlar): Eğitim'in ana yönetici hesabı, hocalar
// ve ANKET_YONETICI_HESAPLARI'ndaki Kanuni kullanıcı adları.
function site_yoneticisi($u) {
    if (in_array($u['kanuni_yetki'] ?? '', ['admin', 'hoca'], true)) return true;
    return ($u['kaynak'] ?? '') === 'kanuni' && in_array(kucuk($u['kanuni_ad'] ?? ''), ANKET_YONETICI_HESAPLARI, true);
}
function anket_sahibi($u, $a) { return $u && $a && ($a['sahip'] ?? '') === $u['id']; }
// Sonuçları görebilir mi (sahibi ya da site yöneticisi)
function anket_yetkili($u, $a) { return anket_sahibi($u, $a) || site_yoneticisi($u); }
function anket_suresi_doldu($a) { return ($a['bitis'] ?? '') !== '' && $a['bitis'] < date('Y-m-d'); }
function anket_acik($a) { return ($a['durum'] ?? '') === 'yayinda' && !anket_suresi_doldu($a); }
function doldurdu_mu($u, $id) { return in_array($id, $u['doldurdu'] ?? [], true); }

// Üye bu anketin hedef kitlesinde mi? Hoca ve yöneticiler doldurmaz (anketler asistanlar için).
// Döner: null (uygun) ya da neden uygun olmadığı.
function herkese_acik($a) { return in_array($a['erisim'] ?? 'uye', ['herkes', 'davet'], true); }
function davetli($a) { return ($a['erisim'] ?? 'uye') === 'davet'; }
function hedef_disi($u, $a) {
    if (herkese_acik($a)) return null;
    if (asistan_degil($u)) return 'Anketleri yalnızca asistanlar doldurur.';
    $hd = $a['hedef'] ?? [];
    $yil = asistanlik_yili($u['baslangic'] ?? '');
    if (!empty($hd['yillar']) && !in_array(min((int)$yil, 4), $hd['yillar'], true)) return 'Bu anket başka asistanlık yılları için.';
    if (!empty($hd['kurum_turleri']) && !in_array($u['kurum_turu'] ?? '', $hd['kurum_turleri'], true)) return 'Bu anket başka kurum türleri için.';
    if (!empty($hd['iller']) && !in_array($u['il'] ?? '', $hd['iller'], true)) return 'Bu anket başka iller için.';
    return null;
}
function doldurabilir($u, $a) { return !davetli($a) && anket_acik($a) && !doldurdu_mu($u, $a['id']) && hedef_disi($u, $a) === null; }
function hedef_ozet($a) {
    if (davetli($a)) return 'Kişiye özel tek kullanımlık bağlantısı olanlar (hesap gerekmez)';
    if (herkese_acik($a)) return 'Bağlantıya sahip herkes (hesap gerekmez)';
    $hd = $a['hedef'] ?? []; $p = [];
    $p[] = empty($hd['yillar']) ? 'Tüm yıllar' : implode(', ', array_map(function ($y) { return ASISTANLIK_YILLARI[$y]; }, $hd['yillar']));
    $p[] = empty($hd['kurum_turleri']) ? 'tüm kurum türleri' : implode(', ', $hd['kurum_turleri']);
    $p[] = empty($hd['iller']) ? 'tüm iller' : (count($hd['iller']) > 4 ? count($hd['iller']) . ' il' : implode(', ', $hd['iller']));
    return implode(' · ', $p);
}

// ---- Yanıtlar ----
// Form verisinden yanıtı denetler. [hatalar (soru id => mesaj), temiz yanıt (soru id => değer)]
function yanit_denetle($a, array $g) {
    $h = []; $y = [];
    foreach ($a['sorular'] as $s) {
        $id = $s['id']; $v = $g[$id] ?? null; $bos = false;
        switch ($s['tur']) {
            case 'tek':
                $v = is_string($v) ? $v : '';
                if ($v === '') $bos = true;
                elseif (!in_array($v, $s['secenekler'], true)) $h[$id] = 'Seçeneklerden birini işaretleyin.';
                break;
            case 'coklu':
                $v = array_values(array_intersect($s['secenekler'], is_array($v) ? $v : []));
                if (!$v) $bos = true;
                break;
            case 'olcek':
                $v = is_string($v) && preg_match('/^[1-5]$/', $v) ? (int)$v : '';
                if ($v === '') $bos = true;
                break;
            case 'kisa': case 'uzun':
                $v = trim(str_replace("\r", '', is_string($v) ? $v : ''));
                if ($s['tur'] === 'kisa') $v = preg_replace('/\s+/u', ' ', $v);
                $sinir = $s['tur'] === 'kisa' ? KISA_ENCOK : UZUN_ENCOK;
                if ($v === '') $bos = true;
                elseif (mb_strlen($v) > $sinir) $h[$id] = "En çok $sinir karakter.";
                break;
            case 'sayi':
                $v = str_replace(',', '.', trim(is_string($v) ? $v : ''));
                if ($v === '') $bos = true;
                elseif (!is_numeric($v) || abs((float)$v) > 1e9) $h[$id] = 'Bir sayı yazın.';
                else $v = $v + 0;
                break;
        }
        if ($bos) { if (!empty($s['zorunlu'])) $h[$id] = 'Bu soru zorunlu.'; continue; }
        if (!isset($h[$id])) $y[$id] = $v;
    }
    return [$h, $y];
}
function yanitlar($id) {
    return json_dosya(yanit_yolu($id), false, [], function ($d) { return $d; });
}
// Yanıtı kaydeder. Önce üyeyi "doldurdu" diye işaretler (aynı anda iki gönderimde ikincisi düşer), sonra yanıtı rastgele bir sıraya ekler.
// Döner: true | 'dolduruldu' | 'kapali'
// $uye_id null ise (hesapsız doldurma) üye işareti atlanır; tekrarı doldur.php tarayıcı çereziyle önler.
function yanit_kaydet($uye_id, $a, array $y) {
    $id = $a['id'];
    $ilk = $uye_id === null ? true : uye_dosya(true, function (&$d) use ($uye_id, $id) {
        if (!isset($d['uyeler'][$uye_id])) return false;
        $l = $d['uyeler'][$uye_id]['doldurdu'] ?? [];
        if (in_array($id, $l, true)) return false;
        $l[] = $id; sort($l);   // sıralı tutulur: listedeki yer doldurma zamanını ele vermesin
        $d['uyeler'][$uye_id]['doldurdu'] = $l;
        return true;
    });
    if (!$ilk) return 'dolduruldu';
    $acik = anket_dosya(true, function (&$d) use ($id) {
        if (!isset($d['anketler'][$id]) || !anket_acik($d['anketler'][$id])) return false;
        $d['anketler'][$id]['yanit'] = (int)($d['anketler'][$id]['yanit'] ?? 0) + 1;
        return true;
    });
    if (!$acik) return 'kapali';
    json_dosya(yanit_yolu($id), true, [], function (&$d) use ($y) {
        array_splice($d, random_int(0, count($d)), 0, [$y]);
    });
    return true;
}

// ---- Hesapsız doldurma ----
// Tarayıcıda doldurulan anketlerin kimlikleri çerezde tutulur (kişisel veri değil). Başka tarayıcı ya da gizli pencereyle
// yeniden doldurulabilir; bu yüzden hesapsız anketler kesin tekillik gerektirmeyen durumlar içindir.
const DOLDU_CEREZ = 'kah_anket_doldu';
function cerez_doldu() {
    $l = explode('.', (string)($_COOKIE[DOLDU_CEREZ] ?? ''));
    return array_values(array_filter($l, function ($x) { return (bool)preg_match('/^[a-f0-9]{10}$/', $x); }));
}
function cerez_doldu_ekle($id) {
    $l = cerez_doldu(); $l[] = $id;
    $l = array_slice(array_values(array_unique($l)), -200);
    $_COOKIE[DOLDU_CEREZ] = implode('.', $l);
    if (PHP_SAPI !== 'cli') setcookie(DOLDU_CEREZ, $_COOKIE[DOLDU_CEREZ], ['expires' => time() + 2 * 365 * 86400, 'path' => '/anket/',
        'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
}

// ---- Kişiye özel tek kullanımlık bağlantılar ----
// Anket kaydında 'davetler' => {kod: 0 (kullanılmadı) | 1 (kullanıldı)}. Kod bağlantıda durur: doldur.php?a=<id>&d=<kod>.
// Hangi kodun kullanıldığı görünür ama yanıtlar koddan bağımsız ve rastgele sırada saklanır.
const DAVET_ENCOK = 1000;
function davet_gecerli_kod($k) { return is_string($k) && preg_match('/^[a-f0-9]{12}$/', $k); }
function davet_uret($id, $sayi) {
    $sayi = max(1, min(500, (int)$sayi));
    return anket_dosya(true, function (&$d) use ($id, $sayi) {
        if (!isset($d['anketler'][$id])) return [];
        $l = $d['anketler'][$id]['davetler'] ?? [];
        $sayi = min($sayi, DAVET_ENCOK - count($l));
        $yeni = [];
        while (count($yeni) < $sayi) { $k = bin2hex(random_bytes(6)); if (!isset($l[$k])) { $l[$k] = 0; $yeni[] = $k; } }
        $d['anketler'][$id]['davetler'] = $l;
        return $yeni;
    });
}
function davet_durumu($a, $k) {   // 'yok' | 'bos' | 'kullanildi'
    if (!davet_gecerli_kod($k) || !isset($a['davetler'][$k])) return 'yok';
    return $a['davetler'][$k] ? 'kullanildi' : 'bos';
}
// Kodu kullanıldı diye işaretler; zaten kullanılmışsa ya da yoksa false.
function davet_kullan($id, $k) {
    return anket_dosya(true, function (&$d) use ($id, $k) {
        if (!davet_gecerli_kod($k) || !isset($d['anketler'][$id]['davetler'][$k]) || $d['anketler'][$id]['davetler'][$k]) return false;
        $d['anketler'][$id]['davetler'][$k] = 1;
        return true;
    });
}
function davet_adresi($a, $k) { return ANKET_SITE . '/anket/doldur.php?a=' . rawurlencode($a['id']) . '&d=' . $k; }

// ---- Sonuç özeti ----
// Her soru için: tek/çoklu → seçenek sayıları; ölçek → 1–5 dağılımı ve ortalama; sayı → n, ort, ortanca, en az, en çok; metin → yanıt listesi.
function sonuc_ozet($a, array $yanitlar) {
    $oz = [];
    foreach ($a['sorular'] as $s) {
        $id = $s['id'];
        $degerler = [];
        foreach ($yanitlar as $y) if (array_key_exists($id, $y)) $degerler[] = $y[$id];
        $o = ['n' => count($degerler)];
        if ($s['tur'] === 'tek' || $s['tur'] === 'coklu') {
            $o['sayim'] = array_fill_keys($s['secenekler'], 0);
            foreach ($degerler as $v) foreach ((array)$v as $x) if (isset($o['sayim'][$x])) $o['sayim'][$x]++;
        } elseif ($s['tur'] === 'olcek') {
            $o['sayim'] = array_fill_keys([1, 2, 3, 4, 5], 0);
            foreach ($degerler as $v) if (isset($o['sayim'][$v])) $o['sayim'][$v]++;
            $o['ort'] = $degerler ? array_sum($degerler) / count($degerler) : null;
        } elseif ($s['tur'] === 'sayi') {
            sort($degerler); $n = count($degerler);
            $o['ort'] = $n ? array_sum($degerler) / $n : null;
            $o['ortanca'] = $n ? ($n % 2 ? $degerler[intdiv($n, 2)] : ($degerler[$n / 2 - 1] + $degerler[$n / 2]) / 2) : null;
            $o['enaz'] = $n ? $degerler[0] : null;
            $o['encok'] = $n ? $degerler[$n - 1] : null;
        } else {
            $o['metinler'] = $degerler;
        }
        $oz[$id] = $o;
    }
    return $oz;
}
// CSV (Excel'in Türkçe ayarı için ; ayraçlı, UTF-8 BOM'lu). Çoklu seçim " | " ile birleşir.
function sonuc_csv($a, array $yanitlar) {
    $f = fopen('php://temp', 'w+');
    fwrite($f, "\xEF\xBB\xBF");
    $satir = function ($r) use ($f) {
        // Hücre =, +, -, @ ile başlıyorsa Excel formül sanmasın
        $r = array_map(function ($x) { $x = (string)$x; return preg_match('/^[=+\-@\t\r]/', $x) && !is_numeric($x) ? "'" . $x : $x; }, $r);
        fputcsv($f, $r, ';', '"', '');
    };
    $satir(array_map(function ($s) { return $s['metin']; }, $a['sorular']));
    foreach ($yanitlar as $y) {
        $satir(array_map(function ($s) use ($y) {
            $v = $y[$s['id']] ?? '';
            return is_array($v) ? implode(' | ', $v) : (is_float($v) ? str_replace('.', ',', (string)$v) : $v);
        }, $a['sorular']));
    }
    rewind($f);
    return stream_get_contents($f);
}

// ---- Bildirim ----
function anket_bildir($a, $konu, $metin) {
    $u = uye_al($a['sahip'] ?? '');
    if (!$u || ($u['eposta'] ?? '') === '') return false;
    return anket_posta($u['eposta'], $konu, "Merhaba {$u['ad']},\n\n$metin\n\n" . ANKET_SITE . "/anket/\n\nkanuniah.tr");
}

// ---- Sayfa parçaları ----
function tarih_tr($ymd) {
    $ay = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$ymd, $m)) return '';
    return (int)$m[3] . ' ' . $ay[(int)$m[2]] . ' ' . $m[1];
}
// Yönlendirmeden sonra bir kez gösterilecek bilgi
function flas_ver($m) { $_SESSION['flas'] = $m; }
function flas_al() { $m = $_SESSION['flas'] ?? ''; unset($_SESSION['flas']); return $m; }
function durum_etiketi($a) {
    $d = $a['durum'] ?? 'taslak';
    if ($d === 'yayinda' && anket_suresi_doldu($a)) return 'Süresi doldu';
    return ANKET_DURUM[$d] ?? $d;
}
// Anket listesi tablosu. $sahip_adi verilirse anketi açanın adı da yazılır.
function anket_tablosu(array $liste, $u, $sahip_adi = null) {
    $h = '<div class="tablewrap"><table class="asi dosya"><thead><tr><th>Anket</th><th>Durum</th><th>Yanıt</th><th></th></tr></thead><tbody>';
    foreach ($liste as $a) {
        $id = e($a['id']);
        $islem = '<a href="anket.php?a=' . $id . '">' . (anket_sahibi($u, $a) ? 'Yönet' : 'İncele') . '</a>';
        if (anket_yetkili($u, $a) && in_array($a['durum'] ?? '', ['yayinda', 'kapali'], true))
            $islem .= ' · <a href="sonuc.php?a=' . $id . '">Sonuçlar</a>';
        $h .= '<tr><td><b>' . e($a['baslik']) . '</b>' . ($sahip_adi ? '<br><small>' . e($sahip_adi($a)) . '</small>' : '')
            . '</td><td>' . e(durum_etiketi($a)) . '</td><td class="mono">' . (int)($a['yanit'] ?? 0) . '</td><td>' . $islem . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}
// Soruların doldurma formundaki hâli. $d: önceki yanıtlar, $hata: soru id => mesaj, $kapali: önizleme (disabled)
function soru_alanlari($a, array $d = [], array $hata = [], $kapali = false) {
    $dis = $kapali ? ' disabled' : '';
    $h = '';
    foreach ($a['sorular'] as $i => $s) {
        $id = $s['id']; $ad = e($id); $v = $d[$id] ?? null;
        $baslik = '<span class="soru-no">' . ($i + 1) . '.</span> ' . e($s['metin']) . (!empty($s['zorunlu']) ? ' <span class="zorunlu" title="Zorunlu">*</span>' : '');
        $hm = isset($hata[$id]) ? '<small class="alan-hata">' . e($hata[$id]) . '</small>' : '';
        $req = !empty($s['zorunlu']) && !$kapali ? ' required' : '';
        switch ($s['tur']) {
            case 'tek': case 'coklu':
                $tip = $s['tur'] === 'tek' ? 'radio' : 'checkbox';
                $isim = $s['tur'] === 'tek' ? $ad : $ad . '[]';
                $h .= '<fieldset class="soru" id="' . $ad . '"><legend>' . $baslik . '</legend>'
                    . ($s['tur'] === 'coklu' ? '<small class="muted">Birden çok seçebilirsiniz.</small>' : '');
                foreach ($s['secenekler'] as $x) {
                    $sec = $s['tur'] === 'tek' ? $v === $x : in_array($x, (array)$v, true);
                    $h .= '<label class="onay"><input type="' . $tip . '" name="' . $isim . '" value="' . e($x) . '"'
                        . ($sec ? ' checked' : '') . ($tip === 'radio' ? $req : '') . $dis . '> ' . e($x) . '</label>';
                }
                $h .= $hm . '</fieldset>';
                break;
            case 'olcek':
                $h .= '<fieldset class="soru" id="' . $ad . '"><legend>' . $baslik . '</legend><div class="olcek">'
                    . ($s['sol'] !== '' ? '<span class="muted">' . e($s['sol']) . '</span>' : '');
                for ($n = 1; $n <= 5; $n++)
                    $h .= '<label><input type="radio" name="' . $ad . '" value="' . $n . '"' . ((string)$v === (string)$n ? ' checked' : '') . $req . $dis . '>' . $n . '</label>';
                $h .= ($s['sag'] !== '' ? '<span class="muted">' . e($s['sag']) . '</span>' : '') . '</div>' . $hm . '</fieldset>';
                break;
            case 'kisa':
                $h .= '<label class="soru" id="' . $ad . '"><span>' . $baslik . '</span><input type="text" name="' . $ad . '" maxlength="' . KISA_ENCOK . '" value="' . e(is_string($v) ? $v : '') . '"' . $req . $dis . '>' . $hm . '</label>';
                break;
            case 'uzun':
                $h .= '<label class="soru" id="' . $ad . '"><span>' . $baslik . '</span><textarea name="' . $ad . '" rows="4" maxlength="' . UZUN_ENCOK . '"' . $req . $dis . '>' . e(is_string($v) ? $v : '') . '</textarea>' . $hm . '</label>';
                break;
            case 'sayi':
                $h .= '<label class="soru" id="' . $ad . '"><span>' . $baslik . '</span><input type="text" inputmode="decimal" name="' . $ad . '" value="' . e(is_scalar($v) ? $v : '') . '"' . $req . $dis . ' style="max-width:160px">' . $hm . '</label>';
                break;
        }
    }
    return $h;
}

// ---- Google Form'dan aktarma ----
// Herkese açık bir Google Form sayfasındaki soru tanımları (FB_PUBLIC_LOAD_DATA_) okunur ve anket taslağına çevrilir.
// Yalnızca sorular gelir, yanıtlar gelmez. Giriş isteyen formlar okunamaz.
// Google'ın soru türü numaraları: 0 kısa metin, 1 paragraf, 2 çoktan seçmeli, 3 açılır liste, 4 onay kutuları,
// 5 doğrusal ölçek, 6 başlık/açıklama, 7 tablo, 8 bölüm, 9 tarih, 10 saat, 11 görsel, 12 video, 13 dosya yükleme, 18 puanlama.
function google_form_adresi_gecerli($url) {
    $p = parse_url(trim((string)$url));
    if (!$p || ($p['scheme'] ?? '') !== 'https') return false;
    $host = strtolower($p['host'] ?? '');
    if ($host === 'forms.gle') return true;
    return $host === 'docs.google.com' && strpos($p['path'] ?? '', '/forms/') === 0;
}
// Formun HTML'i ya da [null, hata]. Yönlendirmeler (forms.gle) en çok 3 kez ve yalnızca Google form adreslerine izlenir.
function google_form_getir($url) {
    $url = trim((string)$url);
    for ($i = 0; $i < 4; $i++) {
        if (!google_form_adresi_gecerli($url)) return [null, 'Bağlantı bir Google Form adresi değil (docs.google.com/forms/... ya da forms.gle/...).'];
        $c = stream_context_create(['http' => ['method' => 'GET', 'follow_location' => 0, 'timeout' => 10, 'ignore_errors' => true,
            'header' => "User-Agent: Mozilla/5.0 (kanuniah.tr anket)\r\nAccept-Language: tr\r\n"]]);
        $html = @file_get_contents($url, false, $c, 0, 3000000);
        $basliklar = isset($http_response_header) ? $http_response_header : [];
        $kod = 0; $yer = '';
        foreach ($basliklar as $b) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $b, $m)) $kod = (int)$m[1];
            elseif (stripos($b, 'Location:') === 0) $yer = trim(substr($b, 9));
        }
        if ($kod >= 300 && $kod < 400 && $yer !== '') {
            if (strpos($yer, '/') === 0) { $p = parse_url($url); $yer = 'https://' . $p['host'] . $yer; }
            if (strpos($yer, 'accounts.google.com') !== false) return [null, 'Form giriş istiyor (kuruma kısıtlı). Formu "herkese açık" yapın ya da soruları elle girin.'];
            $url = $yer; continue;
        }
        if ($html === false || $kod !== 200) return [null, 'Form açılamadı. Bağlantıyı ve formun yanıt almaya açık olduğunu denetleyin.'];
        return [$html, null];
    }
    return [null, 'Çok fazla yönlendirme.'];
}
// HTML'den anket alanları: [temiz alanlar (baslik, aciklama, sorular), atlanan soru başlıkları] ya da [null, hata metni]
function google_form_coz($html) {
    if (!preg_match('/FB_PUBLIC_LOAD_DATA_\s*=\s*(\[.*?\]);\s*<\/script>/s', (string)$html, $m)) return [null, 'Formun soruları okunamadı. Form giriş istiyor ya da yanıt almaya kapalı olabilir.'];
    $d = json_decode($m[1], true);
    if (!is_array($d) || !isset($d[1]) || !is_array($d[1])) return [null, 'Formun soruları okunamadı.'];
    $f = $d[1];
    $metin = function ($x) { return is_string($x) ? trim(preg_replace('/\s+/u', ' ', $x)) : ''; };
    $baslik = $metin($f[8] ?? '') ?: $metin($d[3] ?? '');
    $aciklama = is_string($f[0] ?? null) ? trim(str_replace("\r", '', $f[0])) : '';
    $sorular = []; $atlanan = [];
    foreach ((array)($f[1] ?? []) as $o) {
        if (!is_array($o)) continue;
        $ad = $metin($o[1] ?? '');
        $aciklama_ek = $metin($o[2] ?? '');
        $tur = (int)($o[3] ?? -1);
        $giris = is_array($o[4][0] ?? null) ? $o[4][0] : [];
        $zorunlu = !empty($giris[2]);
        $secenekler = []; $diger = false;
        foreach ((array)($giris[1] ?? []) as $s) {
            if (!is_array($s)) continue;
            if (!empty($s[4])) { $diger = true; continue; }
            $x = $metin($s[0] ?? '');
            if ($x !== '') $secenekler[] = $x;
        }
        if ($diger) $secenekler[] = 'Diğer';
        if (in_array($tur, [6, 8, 11, 12], true)) continue;   // başlık, bölüm, görsel, video: soru değil
        $soru_metni = $ad . ($aciklama_ek !== '' && mb_strlen($ad . $aciklama_ek) < 280 ? ' (' . $aciklama_ek . ')' : '');
        $s = ['metin' => mb_substr($soru_metni, 0, 300), 'zorunlu' => $zorunlu];
        if ($tur === 0 || $tur === 9 || $tur === 10) $s['tur'] = 'kisa';
        elseif ($tur === 1) $s['tur'] = 'uzun';
        elseif ($tur === 2 || $tur === 3) { $s['tur'] = 'tek'; $s['secenekler'] = $secenekler; }
        elseif ($tur === 4) { $s['tur'] = 'coklu'; $s['secenekler'] = $secenekler; }
        elseif ($tur === 5 || $tur === 18) {
            $uclar = is_array($giris[3] ?? null) ? $giris[3] : [];
            if ($secenekler === ['1', '2', '3', '4', '5']) $s += ['tur' => 'olcek', 'sol' => mb_substr($metin($uclar[0] ?? ''), 0, 40), 'sag' => mb_substr($metin($uclar[1] ?? ''), 0, 40)];
            else { $s['tur'] = 'tek'; $s['secenekler'] = $secenekler; }
        } else { $atlanan[] = $ad !== '' ? $ad : 'Adsız soru'; continue; }
        if (in_array($s['tur'], ['tek', 'coklu'], true) && count($s['secenekler']) < 2) { $atlanan[] = $ad; continue; }
        if (isset($s['secenekler'])) $s['secenekler'] = array_slice($s['secenekler'], 0, SECENEK_ENCOK);
        $sorular[] = $s;
    }
    if (!$sorular) return [null, 'Formda aktarılabilecek soru bulunamadı.'];
    return [['baslik' => mb_substr($baslik, 0, 120), 'aciklama' => mb_substr($aciklama, 0, 1500), 'sorular' => array_slice($sorular, 0, SORU_ENCOK)], $atlanan];
}
