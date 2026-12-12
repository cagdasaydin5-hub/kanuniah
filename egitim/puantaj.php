<?php
// Aylık Puantaj, Zorunlu Rotasyon ve Eğitim ASM Otomasyon Sistemi.
// - Admin, Başasistan ve Puantaj Sorumlusu: tüm kayıtları yönetir, onaylar ve 3 resmi belgeyi indirir.
// - Hoca: tüm listeleri ve özetleri görüntüler, belgeleri indirir.
// - Bireysel Asistan: kendi aylık izin/rapor bildirimini yapar ve kendi 36 aylık rotasyon/ASM ilerlemesini görür.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
giris_sart();
sahu_engel();

$duzenle = puantaj_yetkisi();
$tamGor = puantaj_gor_yetkisi();

$ym = $_GET['ay'] ?? $_POST['ay'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) $ym = date('Y-m');
$sekme = $_GET['sekme'] ?? $_POST['sekme'] ?? 'ozet';
if (!in_array($sekme, ['ozet', 'rotasyon', 'asm', 'kisiler'], true)) $sekme = 'ozet';

if (isset($_GET['belge'])) {
    if (!$tamGor) { http_response_code(403); exit('Belge indirme yetkiniz yok.'); }
    if ($_GET['belge'] === 'asm_xlsx' && !$duzenle) { http_response_code(403); exit('T.C. kimlik numarası içeren Eğitim ASM formu yalnızca admin, başasistan ve puantaj sorumlusuna açıktır.'); }
    require __DIR__ . '/puantaj-belge.php';
    exit;
}

function pt_yonlendir($ym, $sekme, $mesaj) {
    $_SESSION['pt_mesaj'] = $mesaj;
    header('Location: puantaj.php?ay=' . rawurlencode($ym) . '&sekme=' . rawurlencode($sekme));
    exit;
}

// ---- POST İŞLEMLERİ ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $is = $_POST['is'] ?? '';

    // 1) Bireysel asistanın kendi izin/rapor bildirimi veya "Bu ay izin kullanmadım" teyidi
    if ($is === 'ben_izin_yok' || $is === 'ben_izin_ekle' || $is === 'ben_izin_sil') {
        if (ortak_asistan()) pt_yonlendir($ym, $sekme, 'İzin bildirimi için kendi adınıza açılan hesapla giriş yapın.');
        $sonucMesaj = pt_yaz(function (&$d) use ($is, $ym) {
            $ben = pt_oturum_kisisi($d);
            if (!$ben) {
                $isim = trim((string)($_SESSION['isim'] ?? ''));
                if ($isim === '') return 'Hesabınız henüz puantaj listesindeki kaydınızla eşleşmemiş; başasistan veya puantaj sorumlusuna bildirin.';
                $kid = pt_kisi_bul_veya_ekle($d, $isim);
                foreach ($d['asistanlar'] as $a) if ($a['id'] === $kid) { $ben = $a; break; }
            }
            $kid = $ben['id'];
            if ($is === 'ben_izin_yok') {
                $d['ay_teyit'][$ym][$kid] = ['durum' => 'izin_yok', 'zaman' => time()];
                return 'Bildiriminiz kaydedildi: Bu ay izin/rapor kullanmadınız.';
            }
            if ($is === 'ben_izin_ekle') {
                $kod = (string)($_POST['kod'] ?? 'Y.İ');
                $bas = (string)($_POST['bas'] ?? '');
                $bit = (string)($_POST['bitis'] ?? '');
                $not = trim(mb_substr((string)($_POST['aciklama'] ?? ''), 0, 120));
                if (!isset(PT_IZIN_KODLARI[$kod])) return 'Geçersiz izin türü.';
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bit) || $bit < $bas) {
                    return 'Başlangıç ve bitiş tarihlerini kontrol edin.';
                }
                $d['izinler'][] = [
                    'id'       => bin2hex(random_bytes(4)),
                    'kisi_id'  => $kid,
                    'kod'      => $kod,
                    'bas'      => $bas,
                    'bitis'    => $bit,
                    'aciklama' => $not,
                    'durum'    => puantaj_yetkisi() ? 'onayli' : 'bekliyor',
                    'ekleyen'  => $_SESSION['kullanici'] ?? '',
                    'zaman'    => time(),
                ];
                $d['ay_teyit'][$ym][$kid] = ['durum' => 'bildirdi', 'zaman' => time()];
                return 'İzin/rapor bildiriminiz kaydedildi' . (puantaj_yetkisi() ? '.' : ' (onay bekliyor).');
            }
            if ($is === 'ben_izin_sil') {
                $id = (string)($_POST['id'] ?? '');
                foreach ($d['izinler'] as $i => $iz) {
                    if ($iz['id'] === $id && $iz['kisi_id'] === $kid && ($iz['durum'] ?? '') === 'bekliyor') {
                        unset($d['izinler'][$i]);
                        $d['izinler'] = array_values($d['izinler']);
                        return 'Bekleyen izin bildiriminiz geri çekildi.';
                    }
                }
                return 'Silinecek bekleyen bildirim bulunamadı.';
            }
            return '';
        });
        pt_yonlendir($ym, $sekme, $sonucMesaj);
    }

    // Bundan sonraki işlemler yalnızca Admin, Başasistan ve Puantaj Sorumlusuna açıktır
    if (!$duzenle) { http_response_code(403); exit('Bu işlem için puantaj yönetim yetkisi gerekiyor.'); }

    $mesaj = pt_yaz(function (&$d) use ($is, $ym) {
        if ($is === 'izin_ekle') {
            $kid = (string)($_POST['kisi_id'] ?? '');
            $kod = (string)($_POST['kod'] ?? 'Y.İ');
            $bas = (string)($_POST['bas'] ?? '');
            $bit = (string)($_POST['bitis'] ?? '');
            $not = trim(mb_substr((string)($_POST['aciklama'] ?? ''), 0, 120));
            if ($kid === '' || !isset(PT_IZIN_KODLARI[$kod])) return 'Kişi ve izin türü seçin.';
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bit) || $bit < $bas) {
                return 'Tarih aralığı geçersiz.';
            }
            $d['izinler'][] = [
                'id'       => bin2hex(random_bytes(4)),
                'kisi_id'  => $kid,
                'kod'      => $kod,
                'bas'      => $bas,
                'bitis'    => $bit,
                'aciklama' => $not,
                'durum'    => 'onayli',
                'ekleyen'  => $_SESSION['kullanici'] ?? '',
                'zaman'    => time(),
            ];
            $d['ay_teyit'][$ym][$kid] = ['durum' => 'bildirdi', 'zaman' => time()];
            return 'İzin/rapor kaydedildi. (Rotasyon dönemine denk geliyorsa rotasyon bitişi otomatik uzatıldı.)';
        }

        if ($is === 'izin_onayla' || $is === 'izin_sil') {
            $id = (string)($_POST['id'] ?? '');
            foreach ($d['izinler'] as $i => &$iz) {
                if ($iz['id'] !== $id) continue;
                if ($is === 'izin_onayla') {
                    $iz['durum'] = 'onayli';
                    unset($iz);
                    return 'İzin bildirimi onaylandı ve puantaja/rotasyon hesabına işlendi.';
                }
                unset($iz);
                unset($d['izinler'][$i]);
                $d['izinler'] = array_values($d['izinler']);
                return 'İzin kaydı silindi.';
            }
            unset($iz);
            return 'İzin kaydı bulunamadı.';
        }

        if ($is === 'rotasyon_ekle') {
            $kid = (string)($_POST['kisi_id'] ?? '');
            $bolum = trim((string)($_POST['bolum'] ?? ''));
            if ($bolum === '_diger') $bolum = trim((string)($_POST['bolum_diger'] ?? ''));
            $bas = (string)($_POST['bas'] ?? '');
            $plan = (string)($_POST['plan_bitis'] ?? '');
            if ($kid === '' || $bolum === '') return 'Kişi ve rotasyon bölümü seçin.';
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas)) return 'Başlangıç tarihi seçin.';
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $plan)) {
                $aySuresi = PT_ROTASYONLAR[$bolum]['ay'] ?? 1;
                $plan = pt_ay_ekle($bas, $aySuresi);
            }
            if ($plan < $bas) return 'Bitiş tarihi başlangıçtan önce olamaz.';
            $d['rotasyonlar'][] = [
                'id'         => bin2hex(random_bytes(4)),
                'kisi_id'    => $kid,
                'bolum'      => $bolum,
                'bas'        => $bas,
                'plan_bitis' => $plan,
                'elle_bitis' => '',
                'not'        => trim(mb_substr((string)($_POST['not'] ?? ''), 0, 120)),
            ];
            return 'Rotasyon eklendi.';
        }

        if ($is === 'rotasyon_guncelle' || $is === 'rotasyon_sil') {
            $id = (string)($_POST['id'] ?? '');
            foreach ($d['rotasyonlar'] as $i => &$r) {
                if ($r['id'] !== $id) continue;
                if ($is === 'rotasyon_sil') {
                    unset($r);
                    unset($d['rotasyonlar'][$i]);
                    $d['rotasyonlar'] = array_values($d['rotasyonlar']);
                    return 'Rotasyon kaydı silindi.';
                }
                $bas = (string)($_POST['bas'] ?? $r['bas']);
                $plan = (string)($_POST['plan_bitis'] ?? $r['plan_bitis']);
                $elle = trim((string)($_POST['elle_bitis'] ?? ''));
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas)) $r['bas'] = $bas;
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $plan) && $plan >= $r['bas']) $r['plan_bitis'] = $plan;
                $r['elle_bitis'] = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $elle) && $elle >= $r['bas']) ? $elle : '';
                unset($r);
                return 'Rotasyon tarihleri güncellendi.';
            }
            unset($r);
            return 'Rotasyon kaydı bulunamadı.';
        }

        if ($is === 'asm_ekle') {
            $birim = (string)($_POST['birim'] ?? '');
            $tur = (string)($_POST['tur'] ?? 'asil');
            if (!in_array($birim, PT_ASM_BIRIMLER, true)) return 'Geçerli bir Eğitim ASM birimi seçin.';
            if (!in_array($tur, ['asil', 'vekalet', 'hemsire'], true)) $tur = 'asil';
            $bas = (string)($_POST['bas'] ?? '');
            $bit = trim((string)($_POST['bitis'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas)) return 'Görevlendirme başlangıç tarihini girin.';
            if ($bit !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bit) || $bit < $bas)) return 'Bitiş tarihi geçersiz.';

            if ($tur === 'hemsire') {
                $adSoyad = ad_bas(trim((string)($_POST['ad_soyad'] ?? '')));
                $tc = preg_replace('/\D+/', '', (string)($_POST['tc'] ?? ''));
                if ($adSoyad === '') return 'Hemşire ad soyad bilgisini girin.';
                $kid = '';
            } else {
                $kid = (string)($_POST['kisi_id'] ?? '');
                if ($kid === '') return 'Görevlendirilecek asistanı seçin.';
                $adSoyad = ''; $tc = '';
            }
            $d['asm_atama'][] = [
                'id'       => bin2hex(random_bytes(4)),
                'birim'    => $birim,
                'tur'      => $tur,
                'kisi_id'  => $kid,
                'ad_soyad' => $adSoyad,
                'tc'       => strlen($tc) === 11 ? $tc : '',
                'bas'      => $bas,
                'bitis'    => $bit,
            ];
            return 'Eğitim ASM görevlendirmesi kaydedildi.';
        }

        if ($is === 'asm_guncelle' || $is === 'asm_sil') {
            $id = (string)($_POST['id'] ?? '');
            foreach ($d['asm_atama'] as $i => &$at) {
                if ($at['id'] !== $id) continue;
                if ($is === 'asm_sil') {
                    unset($at);
                    unset($d['asm_atama'][$i]);
                    $d['asm_atama'] = array_values($d['asm_atama']);
                    return 'Eğitim ASM görevlendirmesi silindi.';
                }
                $bas = (string)($_POST['bas'] ?? $at['bas']);
                $bit = trim((string)($_POST['bitis'] ?? ''));
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas)) $at['bas'] = $bas;
                $at['bitis'] = ($bit !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $bit) && $bit >= $at['bas']) ? $bit : '';
                unset($at);
                return 'Görevlendirme tarihleri güncellendi.';
            }
            unset($at);
            return 'Görevlendirme bulunamadı.';
        }

        if ($is === 'sorumlu_kaydet') {
            [$yil, $ay] = array_map('intval', explode('-', $ym));
            $gunSayisi = cal_days_in_month(CAL_GREGORIAN, $ay, $yil);
            if (!empty($_POST['varsayilan'])) {
                unset($d['ay_ayar'][$ym]['sorumlu']);
                return 'Eğitim Sorumlusu çizelgesi varsayılan Çarşamba–Perşembe düzenine sıfırlandı.';
            }
            $gelen = $_POST['sc'] ?? [];
            $yeni = [];
            for ($g = 1; $g <= $gunSayisi; $g++) {
                $sat = [];
                $gunMod = $_POST['sg'][$g] ?? '';
                if ($gunMod === 'yizin') {
                    for ($si = 0; $si < count(PT_ASM_SAATLER); $si++) $sat[$si] = 'Y. izin';
                } else {
                    for ($si = 0; $si < count(PT_ASM_SAATLER); $si++) {
                        $v = trim((string)($gelen[$g][$si] ?? ''));
                        if ($v === 'X' || $v === 'Y. izin') $sat[$si] = $v;
                    }
                }
                $yeni[$g] = $sat;
            }
            $d['ay_ayar'][$ym]['sorumlu'] = $yeni;
            return 'Eğitim Sorumlusu aylık çalışma çizelgesi kaydedildi.';
        }

        if ($is === 'tatil_kaydet') {
            $gelen = $_POST['tatil'] ?? [];
            $temiz = [];
            foreach ((array)$gelen as $ymd => $tur) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$ymd) && in_array($tur, ['mesai', 'yarim', 'tam'], true)) {
                    $temiz[$ymd] = $tur;
                }
            }
            $d['ay_ayar'][$ym]['tatiller'] = $temiz;
            $dusum = trim(str_replace(',', '.', (string)($_POST['asm_tatil_dusum'] ?? '')));
            $d['ay_ayar'][$ym]['asm_tatil_dusum'] = ($dusum !== '' && is_numeric($dusum)) ? max(0.0, (float)$dusum) : null;
            return 'Ayın resmi tatil ve yarım gün ayarları güncellendi.';
        }

        if ($is === 'imza_kaydet') {
            foreach (['rotasyon_hazirlayan_ad', 'rotasyon_hazirlayan_unvan', 'asm_sorumlu_baslik', 'asm_sorumlu_imza', 'asm_onay_imza'] as $k) {
                if (isset($_POST[$k])) $d['imzalar'][$k] = trim((string)$_POST[$k]);
            }
            return 'Resmi belge imza bilgileri güncellendi.';
        }

        if ($is === 'kisi_ekle') {
            $ad = ad_bas(trim(preg_replace('/\s+/u', ' ', (string)($_POST['ad'] ?? ''))));
            if ($ad === '') return 'Ad Soyad girin.';
            $tc = preg_replace('/\D+/', '', (string)($_POST['tc'] ?? ''));
            $kid = pt_kisi_bul_veya_ekle($d, $ad, $tc);
            foreach ($d['asistanlar'] as &$a) {
                if ($a['id'] !== $kid) continue;
                if ($tc !== '' && strlen($tc) === 11) $a['tc'] = $tc;
                $bas = trim((string)($_POST['baslangic'] ?? ''));
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas)) $a['baslangic'] = $bas;
                $kul = trim((string)($_POST['kullanici'] ?? ''));
                if ($kul !== '') $a['kullanici'] = $kul;
            }
            unset($a);
            return "$ad listeye eklendi.";
        }

        if ($is === 'kisi_guncelle' || $is === 'kisi_sil') {
            $id = (string)($_POST['id'] ?? '');
            foreach ($d['asistanlar'] as $i => &$a) {
                if ($a['id'] !== $id) continue;
                if ($is === 'kisi_sil') {
                    $isim = $a['ad'];
                    unset($a);
                    unset($d['asistanlar'][$i]);
                    $d['asistanlar'] = array_values($d['asistanlar']);
                    return "$isim listeden silindi.";
                }
                $ad = ad_bas(trim(preg_replace('/\s+/u', ' ', (string)($_POST['ad'] ?? $a['ad']))));
                if ($ad !== '') $a['ad'] = $ad;
                $tc = preg_replace('/\D+/', '', (string)($_POST['tc'] ?? ''));
                $a['tc'] = strlen($tc) === 11 ? $tc : (trim((string)($_POST['tc'] ?? '')) === '' ? '' : ($a['tc'] ?? ''));
                $a['kullanici'] = trim((string)($_POST['kullanici'] ?? ''));
                $bas = trim((string)($_POST['baslangic'] ?? ''));
                $ayr = trim((string)($_POST['ayrilis'] ?? ''));
                $a['baslangic'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas) ? $bas : '';
                $a['ayrilis'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ayr) ? $ayr : '';
                $a['durum'] = ($_POST['durum'] ?? 'aktif') === 'ayrildi' ? 'ayrildi' : 'aktif';
                $a['sira'] = max(1, (int)($_POST['sira'] ?? ($i + 1)));
                unset($a);
                return 'Kişi bilgileri kaydedildi.';
            }
            unset($a);
            return 'Kişi bulunamadı.';
        }

        if ($is === 'ice_aktar') {
            $ozet = [];
            try {
                if (!empty($_FILES['bolum_xlsx']['tmp_name']) && $_FILES['bolum_xlsx']['error'] === UPLOAD_ERR_OK) {
                    [$ks, $izs] = pt_aktar_bolum_xlsx($d, $_FILES['bolum_xlsx']['tmp_name'], $ym);
                    $ozet[] = "Bölüm puantajından $ks kişi ve $izs izin bloğu işlendi";
                }
                if (!empty($_FILES['rotasyon_docx']['tmp_name']) && $_FILES['rotasyon_docx']['error'] === UPLOAD_ERR_OK) {
                    $rs = pt_aktar_rotasyon_docx($d, $_FILES['rotasyon_docx']['tmp_name'], $ym);
                    $ozet[] = "Rotasyon belgesinden $rs rotasyon işlendi";
                }
                if (!empty($_FILES['asm_xlsx']['tmp_name']) && $_FILES['asm_xlsx']['error'] === UPLOAD_ERR_OK) {
                    $as = pt_aktar_asm_xlsx($d, $_FILES['asm_xlsx']['tmp_name'], $ym);
                    $ozet[] = "Eğitim ASM belgesinden $as görevlendirme (ve T.C. bilgileri) işlendi";
                }
            } catch (Throwable $ex) {
                return 'İçe aktarma hatası: ' . $ex->getMessage();
            }
            return $ozet ? ('İçe aktarma tamamlandı: ' . implode(' · ', $ozet) . '.') : 'Yüklenecek dosya seçilmedi.';
        }

        return 'Bilinmeyen işlem.';
    });

    pt_yonlendir($ym, $sekme, $mesaj);
}

// ---- GÖRÜNÜM HAZIRLIĞI ----
$d = pt_oku();
$hesap = pt_ay_hesapla($d, $ym);
$ilerleme = pt_kisi_ilerleme($d);
$t = csrf();
$mesaj = $_SESSION['pt_mesaj'] ?? ''; unset($_SESSION['pt_mesaj']);
$kutu = $mesaj !== '' ? '<p class="callout" role="status">' . e($mesaj) . '</p>' : '';

$oncekiAy = date('Y-m', strtotime($hesap['ay_bas'] . ' -1 month'));
$sonrakiAy = date('Y-m', strtotime($hesap['ay_bas'] . ' +1 month'));

// Ay seçici açılır liste (-12 ay .. +6 ay)
$aySecenekler = '';
$merkezTs = strtotime(date('Y-m-01'));
for ($m = -12; $m <= 6; $m++) {
    $adayYm = date('Y-m', strtotime(sprintf('%s %+d month', date('Y-m-01', $merkezTs), $m)));
    [$aYil, $aAy] = array_map('intval', explode('-', $adayYm));
    $aySecenekler .= '<option value="' . $adayYm . '"' . ($adayYm === $ym ? ' selected' : '') . '>' . PT_AYLAR_YAZI[$aAy] . ' ' . $aYil . '</option>';
}
if (strpos($aySecenekler, 'value="' . $ym . '"') === false) {
    $aySecenekler = '<option value="' . e($ym) . '" selected>' . e($hesap['ay_yazi'] . ' ' . $hesap['yil']) . '</option>' . $aySecenekler;
}

$izinSecenek = function ($secili = 'Y.İ') {
    $h = '';
    foreach (PT_IZIN_KODLARI as $kod => $ad) {
        $h .= '<option value="' . e($kod) . '"' . ($secili === $kod ? ' selected' : '') . '>' . e("$kod — $ad") . '</option>';
    }
    return $h;
};

// =========================================================================
// A) BİREYSEL ASİSTAN GÖRÜNÜMÜ (Puantaj yönetim/hoca yetkisi olmayanlar için)
// =========================================================================
if (!$tamGor) {
    if (ortak_asistan()) {
        sayfa('Puantaj ve rotasyon', '
          <div class="page-head">
            <div class="eyebrow"><a href="./">Eğitim</a> › Puantaj ve rotasyon</div>
            <h1>Puantaj ve rotasyon</h1>
            <p class="lede">Aylık izin/rapor bildirimi ve kişisel rotasyon takibi.</p>
          </div>
          <p class="callout">Ortak asistan hesabıyla giriş yaptınız. Aylık izin/rapor bildiriminizi yapmak ve kendi rotasyon ilerlemenizi görmek için <a href="./?cikis=1">çıkış yapıp</a> kendi adınıza açılan hesapla giriş yapın.</p>
          <p><a class="chip" href="./">‹ Eğitim</a></p>');
    }

    $ben = pt_oturum_kisisi($d);
    $benAd = $ben ? $ben['ad'] : (($_SESSION['isim'] ?? '') !== '' ? $_SESSION['isim'] : ($_SESSION['kullanici'] ?? ''));

    // Kişinin bu aydaki izinleri ve teyit durumu
    $benIzinler = [];
    if ($ben) {
        foreach ($d['izinler'] as $iz) {
            if ($iz['kisi_id'] === $ben['id'] && !($iz['bitis'] < $hesap['ay_bas'] || $iz['bas'] > $hesap['ay_son'])) {
                $benIzinler[] = $iz;
            }
        }
    }
    $teyit = $ben ? ($d['ay_teyit'][$ym][$ben['id']] ?? null) : null;
    $teyitRozet = '';
    if ($benIzinler) {
        $teyitRozet = '<span class="pt-rozet tamam">' . count($benIzinler) . ' izin/rapor kaydınız var</span>';
    } elseif ($teyit && ($teyit['durum'] ?? '') === 'izin_yok') {
        $teyitRozet = '<span class="pt-rozet tamam">Bildirildi: Bu ay izin/rapor kullanmadınız</span>';
    } else {
        $teyitRozet = '<span class="pt-rozet uyari">Bu ay için henüz bildirim yapmadınız</span>';
    }

    $izinSatir = '';
    foreach ($benIzinler as $iz) {
        $bekliyor = ($iz['durum'] ?? '') === 'bekliyor';
        $silBtn = $bekliyor
            ? ' <form method="post" style="display:inline"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="is" value="ben_izin_sil"><input type="hidden" name="id" value="' . e($iz['id']) . '"><button class="chip sil">Geri çek</button></form>'
            : '';
        $izinSatir .= '<tr>'
            . '<td><b>' . e($iz['kod']) . '</b> — ' . e(PT_IZIN_KODLARI[$iz['kod']] ?? '') . '</td>'
            . '<td>' . e(pt_tarih_tr($iz['bas'])) . ' – ' . e(pt_tarih_tr($iz['bitis'])) . ' (' . pt_gun_farki($iz['bas'], $iz['bitis']) . ' gün)</td>'
            . '<td>' . ($bekliyor ? '<span class="pt-rozet uyari">Onay bekliyor</span>' : '<span class="pt-rozet tamam">Onaylandı</span>') . '</td>'
            . '<td>' . e($iz['aciklama'] ?? '') . $silBtn . '</td>'
            . '</tr>';
    }
    $izinTablo = $izinSatir !== ''
        ? '<div class="tablewrap"><table class="asi"><thead><tr><th>Tür</th><th>Tarih aralığı</th><th>Durum</th><th>Not</th></tr></thead><tbody>' . $izinSatir . '</tbody></table></div>'
        : '';

    // Kişinin 9 zorunlu rotasyon özeti ve Eğitim ASM süresi
    $il = $ben ? ($ilerleme[$ben['id']] ?? null) : null;
    $rotTabloSatir = '';
    foreach (PT_ROTASYONLAR as $kod => $info) {
        $rd = $il['rotasyonlar'][$kod] ?? ['durum' => 'bekliyor', 'kayitlar' => [], 'uzama_gun' => 0];
        $durumEt = $rd['durum'] === 'tamam'
            ? '<span class="pt-rozet tamam">Tamamlandı</span>'
            : ($rd['durum'] === 'aktif' ? '<span class="pt-rozet etkin">Devam ediyor</span>'
            : ($rd['durum'] === 'planli' ? '<span class="pt-rozet">Planlandı</span>' : '<span class="muted">Kalan</span>'));
        $tarihMetin = '—';
        if ($rd['kayitlar']) {
            $parca = [];
            foreach ($rd['kayitlar'] as $kr) {
                $uz = $kr['uzama_gun'] > 0 ? ' (+' . $kr['uzama_gun'] . ' gün izin uzaması)' : '';
                $parca[] = pt_tarih_tr($kr['bas']) . ' – ' . pt_tarih_tr($kr['bitis']) . $uz;
            }
            $tarihMetin = implode('<br>', array_map('e', $parca));
        }
        $rotTabloSatir .= '<tr><td><b>' . e($info['ad']) . '</b></td><td>' . $info['ay'] . ' ay</td><td>' . $durumEt . '</td><td>' . $tarihMetin . '</td></tr>';
    }
    $asmGun = $il['asm_gun'] ?? 0;
    $asmAyYaklasik = $asmGun > 0 ? number_format($asmGun / 30, 1, ',', '.') . ' ay (' . $asmGun . ' gün)' : 'Henüz kayıt yok';

    sayfa('Puantaj ve rotasyon', '
      <div class="page-head">
        <div class="eyebrow"><a href="./">Eğitim</a> › Puantaj ve rotasyon</div>
        <h1>Puantaj ve rotasyon · ' . e($benAd) . '</h1>
        <p class="lede">Ay sonu izin, rapor ve kongre izni bildiriminizi buradan yapabilir; zorunlu rotasyonlarınızı ve Eğitim ASM sürenizi takip edebilirsiniz.</p>
      </div>' . $kutu . '

      <div class="bar">
        <div class="ak-filtre">
          <a class="chip" href="?ay=' . $oncekiAy . '">‹ Önceki ay</a>
          <form method="get" style="display:inline"><label class="ak-kisi">Ay <select name="ay" onchange="this.form.submit()">' . $aySecenekler . '</select></label></form>
          <a class="chip" href="?ay=' . $sonrakiAy . '">Sonraki ay ›</a>
          ' . $teyitRozet . '
        </div>
      </div>

      <h2>' . e($hesap['ay_yazi'] . ' ' . $hesap['yil']) . ' izin / rapor bildirimi</h2>
      ' . $izinTablo . '
      <div class="yonetim-ust">
        <form method="post">
          <input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="is" value="ben_izin_ekle">
          <b>İzin / rapor ekle</b>
          <select name="kod" aria-label="İzin türü">' . $izinSecenek('Y.İ') . '</select>
          <label class="al">Başlangıç <input type="date" name="bas" value="' . e($hesap['ay_bas']) . '" required></label>
          <label class="al">Bitiş <input type="date" name="bitis" value="' . e($hesap['ay_bas']) . '" required></label>
          <input name="aciklama" placeholder="Not (isteğe bağlı, ör. kongre adı)" maxlength="120">
          <button class="chip" type="submit">Bildir</button>
          <small>Rotasyondayken kullanılan izin ve raporlar, 36 aylık toplam asistanlık süresini uzatmadan ilgili rotasyonun bitiş tarihini otomatik uzatır.</small>
        </form>
        <form method="post">
          <input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="is" value="ben_izin_yok">
          <b>Bu ay hiç izin veya rapor kullanmadınız mı?</b>
          <button class="chip" type="submit">Bu ay izin / rapor kullanmadım</button>
          <small>Puantaj sorumlusunun ay sonunda ayrıca teyit sormasına gerek kalmaması için işaretleyin.</small>
        </form>
      </div>

      <h2>Zorunlu rotasyon ve Eğitim ASM ilerlemem</h2>
      <p class="sub">Tamamlanan zorunlu rotasyon: <b>' . ($il['tamam_ay'] ?? 0) . ' / 18 ay</b> (' . ($il['tamam_sayi'] ?? 0) . ' / 9 bölüm)'
        . (($il['toplam_uzama'] ?? 0) > 0 ? ' · Rotasyonlarda izin uzaması: <b>+' . $il['toplam_uzama'] . ' gün</b> (bölüm süresinden düşer)' : '')
        . ' · Eğitim ASM toplam çalışma: <b>' . e($asmAyYaklasik) . '</b>'
        . (!empty($il['asm_birimler']) ? ' (' . e(implode(', ', $il['asm_birimler'])) . ')' : '') . '</p>
      <div class="tablewrap">
        <table class="asi">
          <thead><tr><th>Zorunlu rotasyon</th><th>TUK süresi</th><th>Durum</th><th>Kayıtlı tarihler</th></tr></thead>
          <tbody>' . $rotTabloSatir . '</tbody>
        </table>
      </div>
      <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a> <a class="chip" href="calisma.php">Çalışma listesi</a></p>');
}

// =========================================================================
// B) YÖNETİM / KOORDİNASYON GÖRÜNÜMÜ (Admin, Başasistan, Puantaj Sorumlusu, Hoca)
// =========================================================================
$kisiHarita = [];
$aktifKisiler = [];
foreach ($d['asistanlar'] as $a) {
    $kisiHarita[$a['id']] = $a;
    if (($a['durum'] ?? 'aktif') === 'aktif') $aktifKisiler[] = $a;
}
usort($aktifKisiler, function ($x, $y) {
    $sirala = class_exists('Collator') ? [new Collator('tr_TR'), 'compare'] : 'strnatcasecmp';
    return is_array($sirala) ? $sirala[0]->compare($x['ad'], $y['ad']) : strnatcasecmp($x['ad'], $y['ad']);
});

$kisiSecenek = function ($secili = '') use ($aktifKisiler) {
    $h = '<option value="">— Asistan seçin —</option>';
    foreach ($aktifKisiler as $a) {
        $h .= '<option value="' . e($a['id']) . '"' . ($secili === $a['id'] ? ' selected' : '') . '>' . e($a['ad']) . '</option>';
    }
    return $h;
};

// Onay bekleyen izin sayısı (sekme rozetinde göstermek için)
$bekleyenIzinler = [];
$buAyOnayliIzinler = [];
foreach ($d['izinler'] as $iz) {
    if (($iz['durum'] ?? 'onayli') === 'bekliyor') $bekleyenIzinler[] = $iz;
    elseif (!($iz['bitis'] < $hesap['ay_bas'] || $iz['bas'] > $hesap['ay_son'])) $buAyOnayliIzinler[] = $iz;
}

$ustCubuk = '
  <div class="bar pt-ustbar">
    <div class="ak-filtre">
      <a class="chip" href="?ay=' . $oncekiAy . '&amp;sekme=' . e($sekme) . '">‹</a>
      <form method="get" style="display:inline">
        <input type="hidden" name="sekme" value="' . e($sekme) . '">
        <label class="ak-kisi">Dönem <select name="ay" onchange="this.form.submit()">' . $aySecenekler . '</select></label>
      </form>
      <a class="chip" href="?ay=' . $sonrakiAy . '&amp;sekme=' . e($sekme) . '">›</a>
      <span class="muted">Bölüm: <b>' . count($hesap['bolum']) . '</b> kişi · Rotasyon: <b>' . count($hesap['rotasyon']) . '</b> kişi · Eğitim ASM: <b>' . count($hesap['asm']) . '</b> satır · Mesai: <b>' . str_replace('.', ',', (string)$hesap['gereken_saat']) . '</b> saat</span>
    </div>
    <div class="chips pt-indir">
      <a class="chip pt-indir-btn" href="?ay=' . e($ym) . '&amp;belge=bolum_xlsx">Bölüm Puantajı (.xlsx)</a>
      <a class="chip pt-indir-btn" href="?ay=' . e($ym) . '&amp;belge=rotasyon_docx">Rotasyon Mutemet (.docx)</a>
      <a class="chip" href="?ay=' . e($ym) . '&amp;belge=rotasyon_xlsx">Rotasyon (.xlsx)</a>'
      . ($duzenle ? '<a class="chip pt-indir-btn" href="?ay=' . e($ym) . '&amp;belge=asm_xlsx">Eğitim ASM Formu (.xlsx)</a>' : '') . '
    </div>
  </div>
  <div class="chips pt-sekmeler" role="tablist">
    <a class="chip' . ($sekme === 'ozet' ? ' secili' : '') . '" href="?ay=' . e($ym) . '&amp;sekme=ozet">1. Aylık Puantaj ve İzinler' . ($bekleyenIzinler ? ' (' . count($bekleyenIzinler) . ' bekleyen)' : '') . '</a>
    <a class="chip' . ($sekme === 'rotasyon' ? ' secili' : '') . '" href="?ay=' . e($ym) . '&amp;sekme=rotasyon">2. Zorunlu Rotasyonlar (' . count($hesap['rotasyon']) . ')</a>
    <a class="chip' . ($sekme === 'asm' ? ' secili' : '') . '" href="?ay=' . e($ym) . '&amp;sekme=asm">3. Eğitim ASM (' . count($hesap['asm']) . ')</a>
    <a class="chip' . ($sekme === 'kisiler' ? ' secili' : '') . '" href="?ay=' . e($ym) . '&amp;sekme=kisiler">4. Kişiler, Tatiller ve İçe Aktar (' . count($d['asistanlar']) . ')</a>
  </div>';

$icerikGovde = '';

// ---- SEKME 1: AYLIK PUANTAJ VE İZİNLER ----
if ($sekme === 'ozet') {
    if (!$d['asistanlar']) {
        $icerikGovde .= '<p class="callout">Henüz kişi listesi eklenmemiş. <a href="?ay=' . e($ym) . '&amp;sekme=kisiler"><b>4. Kişiler, Tatiller ve İçe Aktar</b></a> sekmesinden geçen ayın Bölüm Puantajı (.xlsx), Rotasyon (.docx) ve Eğitim ASM (.xlsx) dosyalarını yükleyerek tüm kliniği tek seferde aktarabilirsiniz.</p>';
    }

    // Onay bekleyen bildirimler
    if ($bekleyenIzinler) {
        $bSatir = '';
        foreach ($bekleyenIzinler as $iz) {
            $kAd = $kisiHarita[$iz['kisi_id']]['ad'] ?? 'Bilinmeyen';
            $aks = $duzenle
                ? '<form method="post" style="display:inline"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="ozet"><input type="hidden" name="id" value="' . e($iz['id']) . '">'
                  . '<button class="chip" name="is" value="izin_onayla">Onayla</button> <button class="chip sil" name="is" value="izin_sil">Reddet</button></form>'
                : '';
            $bSatir .= '<tr><td><b>' . e($kAd) . '</b></td><td>' . e($iz['kod'] . ' — ' . (PT_IZIN_KODLARI[$iz['kod']] ?? '')) . '</td><td>' . e(pt_tarih_tr($iz['bas']) . ' – ' . pt_tarih_tr($iz['bitis'])) . ' (' . pt_gun_farki($iz['bas'], $iz['bitis']) . ' gün)</td><td>' . e($iz['aciklama'] ?? '') . '</td><td>' . $aks . '</td></tr>';
        }
        $icerikGovde .= '<div class="callout"><b>Onay bekleyen izin / rapor bildirimleri (' . count($bekleyenIzinler) . ')</b>'
            . '<div class="tablewrap" style="margin-top:8px"><table class="asi"><thead><tr><th>Asistan</th><th>Tür</th><th>Tarih</th><th>Not</th><th></th></tr></thead><tbody>' . $bSatir . '</tbody></table></div></div>';
    }

    if ($duzenle && $aktifKisiler) {
        $icerikGovde .= '<div class="yonetim-ust"><form method="post">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="ozet"><input type="hidden" name="is" value="izin_ekle">'
            . '<b>İzin / rapor işle</b>'
            . '<select name="kisi_id" required>' . $kisiSecenek() . '</select>'
            . '<select name="kod">' . $izinSecenek('Y.İ') . '</select>'
            . '<label class="al">Başlangıç <input type="date" name="bas" value="' . e($hesap['ay_bas']) . '" required></label>'
            . '<label class="al">Bitiş <input type="date" name="bitis" value="' . e($hesap['ay_bas']) . '" required></label>'
            . '<input name="aciklama" placeholder="Not (isteğe bağlı)" maxlength="120">'
            . '<button class="chip" type="submit">Ekle</button>'
            . '<small>Doğrudan onaylı olarak işlenir. Kişi dış rotasyondaysa rotasyon bitiş tarihi izin gün sayısı kadar otomatik uzar; Eğitim ASM\'deyse ASM gününden düşülür.</small></form></div>';
    }

    // Ay sonu bildirim durumu kutusu
    if ($aktifKisiler) {
        $bildiren = []; $izinYokDiyen = []; $sessiz = [];
        $buAyIzinKisi = [];
        foreach ($d['izinler'] as $iz) {
            if (!($iz['bitis'] < $hesap['ay_bas'] || $iz['bas'] > $hesap['ay_son'])) $buAyIzinKisi[$iz['kisi_id']] = true;
        }
        foreach ($aktifKisiler as $a) {
            $kid = $a['id'];
            $ty = $d['ay_teyit'][$ym][$kid]['durum'] ?? '';
            if (!empty($buAyIzinKisi[$kid])) $bildiren[] = $a['ad'];
            elseif ($ty === 'izin_yok') $izinYokDiyen[] = $a['ad'];
            else $sessiz[] = $a['ad'];
        }
        $icerikGovde .= '<details class="kat"><summary><b>Ay sonu izin bildirim takibi</b><span class="c">'
            . count($bildiren) . ' izinli · ' . count($izinYokDiyen) . ' izin yok dedi · ' . count($sessiz) . ' henüz bildirmeyen</span></summary>'
            . '<div class="kural-ic" style="border-top:1px solid var(--line);padding-top:10px">'
            . '<p><span class="ak-et">İzin/Rapor kaydı olanlar (' . count($bildiren) . ')</span> ' . ($bildiren ? e(implode(', ', $bildiren)) : '<span class="muted">—</span>') . '</p>'
            . '<p><span class="ak-et">"İzin kullanmadım" diyenler (' . count($izinYokDiyen) . ')</span> ' . ($izinYokDiyen ? e(implode(', ', $izinYokDiyen)) : '<span class="muted">—</span>') . '</p>'
            . '<p><span class="ak-et">Henüz bildirim yapmayanlar (' . count($sessiz) . ')</span> ' . ($sessiz ? e(implode(', ', $sessiz)) : '<span class="muted">Herkes bildirim yaptı.</span>') . '</p>'
            . '</div></details>';
    }

    // Bu ayın onaylı izinleri açılır listesi
    if ($buAyOnayliIzinler) {
        $izSat = '';
        foreach ($buAyOnayliIzinler as $iz) {
            $kAd = $kisiHarita[$iz['kisi_id']]['ad'] ?? '—';
            $silF = $duzenle
                ? '<form method="post" style="display:inline"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="ozet"><input type="hidden" name="is" value="izin_sil"><input type="hidden" name="id" value="' . e($iz['id']) . '"><button class="chip sil" onclick="return confirm(\'Bu izin kaydı silinsin mi?\')">Sil</button></form>'
                : '';
            $izSat .= '<tr><td><b>' . e($kAd) . '</b></td><td>' . e($iz['kod'] . ' — ' . (PT_IZIN_KODLARI[$iz['kod']] ?? '')) . '</td><td>' . e(pt_tarih_tr($iz['bas']) . ' – ' . pt_tarih_tr($iz['bitis'])) . ' (' . pt_gun_farki($iz['bas'], $iz['bitis']) . ' gün)</td><td>' . e($iz['aciklama'] ?? '') . '</td><td>' . $silF . '</td></tr>';
        }
        $icerikGovde .= '<details class="kat"><summary><b>Bu ayki onaylı izin ve raporlar</b><span class="c">' . count($buAyOnayliIzinler) . ' kayıt</span></summary>'
            . '<div class="tablewrap"><table class="asi"><thead><tr><th>Asistan</th><th>Tür</th><th>Tarih</th><th>Not</th><th></th></tr></thead><tbody>' . $izSat . '</tbody></table></div></details>';
    }

    // Bölüm Puantajı Canlı Önizleme Tablosu
    $gunBaslik = '';
    for ($g = 1; $g <= $hesap['gun_sayisi']; $g++) {
        $ymd = sprintf('%04d-%02d-%02d', $hesap['yil'], $hesap['ay'], $g);
        $gd = $hesap['gun_durumlari'][$ymd];
        $cls = ($gd === 'haftasonu' || $gd === 'tam') ? ' class="pt-tatil"' : ($gd === 'yarim' ? ' class="pt-yarim"' : '');
        $gunBaslik .= '<th' . $cls . '>' . $g . '</th>';
    }
    $pSatir = '';
    foreach ($hesap['bolum'] as $idx => $bs) {
        $gHuc = '';
        for ($g = 1; $g <= $hesap['gun_sayisi']; $g++) {
            $ymd = sprintf('%04d-%02d-%02d', $hesap['yil'], $hesap['ay'], $g);
            $gd = $hesap['gun_durumlari'][$ymd];
            $val = $bs['gunler'][$g] ?? '';
            $cls = [];
            if ($gd === 'haftasonu' || $gd === 'tam') $cls[] = 'pt-tatil';
            elseif ($gd === 'yarim') $cls[] = 'pt-yarim';
            if (isset(PT_IZIN_KODLARI[$val])) $cls[] = 'pt-izin';
            elseif ($val === '08 17') $cls[] = 'pt-asm';
            $kisaVal = $val === '0816' ? '16' : ($val === '08 17' ? '17' : ($val === '08 12' ? '12' : $val));
            $gHuc .= '<td' . ($cls ? ' class="' . implode(' ', $cls) . '"' : '') . ' title="' . e($bs['kisi']['ad'] . " · $g " . $hesap['ay_yazi'] . ($val ? ": $val" : '')) . '">' . e($kisaVal) . '</td>';
        }
        $pSatir .= '<tr' . ($bs['asil_asm'] ? ' class="pt-asil-asm"' : '') . '>'
            . '<td class="mono">' . ($idx + 1) . '</td>'
            . '<td class="pt-ad"><b>' . e(pt_tr_buyuk($bs['kisi']['ad'])) . '</b>' . ($bs['asil_asm'] ? ' <small class="muted">ASM</small>' : '') . '</td>'
            . $gHuc
            . '<td class="mono">' . str_replace('.', ',', (string)$bs['gun_0816']) . '</td>'
            . '<td class="mono">' . str_replace('.', ',', (string)$bs['gun_0817']) . '</td>'
            . '<td class="mono"><b>' . str_replace('.', ',', (string)$bs['toplam_saat']) . '</b></td>'
            . '</tr>';
    }
    if ($pSatir === '') $pSatir = '<tr><td colspan="' . ($hesap['gun_sayisi'] + 5) . '" class="muted">Bu ay için bölüm puantajında görüntülenecek kayıt yok.</td></tr>';

    $icerikGovde .= '<div class="or-baslik"><h2>Bölüm puantajı önizlemesi (' . e($hesap['ay_ad'] . ' ' . $hesap['yil']) . ')</h2>'
        . '<a class="chip" href="?ay=' . e($ym) . '&amp;belge=bolum_xlsx">Resmi Excel indir (.xlsx)</a></div>'
        . '<p class="sub">Tabloda kısaca <code>17</code> = <code>08 17</code> (Eğitim ASM), <code>16</code> = <code>0816</code> (Bölüm), <code>12</code> = <code>08 12</code> (Yarım gün) olarak gösterilir; indirilen Excel dosyasına tam resmi kodlarıyla (<code>08 17</code>, <code>0816</code>, <code>08 12</code>) yazılır.</p>'
        . '<div class="tablewrap"><table class="asi pt-izgara"><thead><tr><th>#</th><th>Adı Soyadı</th>' . $gunBaslik . '<th>08 16</th><th>08 17</th><th>Saat</th></tr></thead><tbody>' . $pSatir . '</tbody></table></div>';
}

// ---- SEKME 2: ZORUNLU ROTASYONLAR ----
if ($sekme === 'rotasyon') {
    $rotBolumSec = '';
    $rotSureHarita = [];
    foreach (PT_ROTASYONLAR as $kod => $info) {
        $rotBolumSec .= '<option value="' . e($kod) . '">' . e($info['ad'] . ' (' . $info['ay'] . ' ay)') . '</option>';
        $rotSureHarita[$kod] = $info['ay'];
    }
    $rotBolumSec .= '<option value="_diger">Diğer (elle yazın)</option>';

    if ($duzenle && $aktifKisiler) {
        $varsayilanBit = pt_ay_ekle($hesap['ay_bas'], 4);
        $icerikGovde .= '<div class="yonetim-ust"><form method="post" id="pt-rot-form">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="rotasyon"><input type="hidden" name="is" value="rotasyon_ekle">'
            . '<b>Rotasyon ekle</b>'
            . '<select name="kisi_id" required>' . $kisiSecenek() . '</select>'
            . '<select name="bolum" id="pt-rot-bolum">' . $rotBolumSec . '</select>'
            . '<input name="bolum_diger" id="pt-rot-diger" placeholder="Bölüm adı" hidden>'
            . '<label class="al">Başlangıç <input type="date" name="bas" id="pt-rot-bas" value="' . e($hesap['ay_bas']) . '" required></label>'
            . '<label class="al">Planlanan bitiş <input type="date" name="plan_bitis" id="pt-rot-bit" value="' . e($varsayilanBit) . '" required></label>'
            . '<button class="chip" type="submit">Ekle</button>'
            . '<small>Rotasyon süresi seçilen bölüme göre otomatik hesaplanır; geçmiş rotasyonları da aynı formdan ekleyebilirsiniz. Rotasyon içindeki onaylı izinler bitiş tarihini otomatik uzatır.</small></form></div>'
            . '<script>(function(){var s=' . json_encode($rotSureHarita) . ',b=document.getElementById("pt-rot-bolum"),d=document.getElementById("pt-rot-diger"),t1=document.getElementById("pt-rot-bas"),t2=document.getElementById("pt-rot-bit");if(!b||!t1||!t2)return;function h(){d.hidden=b.value!=="_diger";var ay=s[b.value];if(!ay||!t1.value)return;var p=t1.value.split("-").map(Number),dt=new Date(Date.UTC(p[0],p[1]-1+ay,p[2]));dt.setUTCDate(dt.getUTCDate()-1);t2.value=dt.toISOString().slice(0,10);}b.addEventListener("change",h);t1.addEventListener("change",h);})();</script>';
    }

    $rSatir = '';
    foreach ($hesap['rotasyon'] as $idx => $rs) {
        $rot = $rs['rot'];
        $uzNot = $rot['uzama_gun'] > 0
            ? '<span class="pt-rozet uyari">+' . $rot['uzama_gun'] . ' gün izin uzaması</span>'
            : '<span class="muted">Yok</span>';
        $duzHuc = '';
        if ($duzenle) {
            $fid = 'rf-' . $rot['id'];
            $duzHuc = '<td><form id="' . $fid . '" method="post" class="pt-satir-form">'
                . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="rotasyon"><input type="hidden" name="id" value="' . e($rot['id']) . '">'
                . '<label class="al">Tam dönem <input type="date" name="bas" value="' . e($rot['bas']) . '"> – <input type="date" name="plan_bitis" value="' . e($rot['plan_bitis']) . '"></label>'
                . '<label class="al">Özel bitiş <input type="date" name="elle_bitis" value="' . e($rot['elle_bitis'] ?? '') . '" title="Boş bırakılırsa izin uzamasıyla hesaplanan ' . e(pt_tarih_tr($rot['onerilen_bitis'])) . ' kullanılır"></label>'
                . '<button class="chip" name="is" value="rotasyon_guncelle">Kaydet</button> '
                . '<button class="chip sil" name="is" value="rotasyon_sil" onclick="return confirm(\'Bu rotasyon kaydı silinsin mi?\')">Sil</button>'
                . '</form></td>';
        }
        $rSatir .= '<tr>'
            . '<td class="mono">' . ($idx + 1) . '</td>'
            . '<td><b>' . e($rs['ad_soyad']) . '</b></td>'
            . '<td>' . e($rs['bolum_resmi']) . '</td>'
            . '<td class="mono">' . e(pt_tarih_tr($rs['ay_bas'])) . '</td>'
            . '<td class="mono"><b>' . e(pt_tarih_tr($rs['ay_bit'])) . '</b><br><small class="muted">Genel bitiş: ' . e(pt_tarih_tr($rot['bitis'])) . '</small></td>'
            . '<td>' . $uzNot . '</td>'
            . $duzHuc
            . '</tr>';
    }
    if ($rSatir === '') $rSatir = '<tr><td colspan="' . ($duzenle ? 7 : 6) . '" class="muted">Bu ay için kayıtlı rotasyon yok.</td></tr>';

    $icerikGovde .= '<div class="or-baslik"><h2>' . e($hesap['ay_yazi'] . ' ' . $hesap['yil']) . ' Zorunlu Rotasyon Mutemet Listesi (' . count($hesap['rotasyon']) . ')</h2>'
        . '<div class="chips"><a class="chip" href="?ay=' . e($ym) . '&amp;belge=rotasyon_docx">Word indir (.docx)</a> <a class="chip" href="?ay=' . e($ym) . '&amp;belge=rotasyon_xlsx">Excel indir (.xlsx)</a></div></div>'
        . '<div class="tablewrap"><table class="asi"><thead><tr><th>No</th><th>Adı / Soyadı</th><th>Rotasyona gittiği bölüm</th><th>Ay içi başlayış</th><th>Ay içi bitiş</th><th>İzin uzaması</th>' . ($duzenle ? '<th>Dönem düzenle</th>' : '') . '</tr></thead><tbody>' . $rSatir . '</tbody></table></div>';

    // Kişi bazlı 9 TUK rotasyonu matrisi
    if ($aktifKisiler) {
        $mBas = '<th>Asistan</th><th>Tamamlanan</th>';
        $kisaBaslik = [
            'ic_hastaliklari' => 'İç Hast. (4)', 'cocuk' => 'Çocuk (4)', 'kadin_dogum' => 'Kadın D. (3)',
            'psikiyatri' => 'Psikiyatri (2)', 'acil' => 'Acil (1)', 'deri' => 'Deri (1)',
            'gogus' => 'Göğüs (1)', 'kardiyoloji' => 'Kardiyo. (1)', 'genel_cerrahi' => 'G. Cerrahi (1)',
        ];
        foreach ($kisaBaslik as $et) $mBas .= '<th>' . e($et) . '</th>';
        $mSatir = '';
        foreach ($aktifKisiler as $a) {
            $il = $ilerleme[$a['id']] ?? null;
            if (!$il) continue;
            $huc = '';
            foreach (array_keys($kisaBaslik) as $kod) {
                $rd = $il['rotasyonlar'][$kod];
                if ($rd['durum'] === 'tamam') $huc .= '<td class="pt-m-tamam" title="Tamamlandı">✓</td>';
                elseif ($rd['durum'] === 'aktif') $huc .= '<td class="pt-m-aktif" title="Devam ediyor">Devam</td>';
                elseif ($rd['durum'] === 'planli') $huc .= '<td class="pt-m-plan" title="Planlandı">Plan</td>';
                else $huc .= '<td class="muted">—</td>';
            }
            $mSatir .= '<tr><td><b>' . e($a['ad']) . '</b></td><td class="mono">' . $il['tamam_ay'] . '/18 ay' . ($il['toplam_uzama'] ? ' <small class="or-uyari">(+' . $il['toplam_uzama'] . 'g)</small>' : '') . '</td>' . $huc . '</tr>';
        }
        $icerikGovde .= '<h2>Tüm asistanların 18 aylık zorunlu rotasyon takibi</h2>'
            . '<p class="sub">Sercan\'dan geçmiş rotasyon listesi geldikçe yukarıdan eklendiğinde bu tablo otomatik güncellenir; kimin hangi zorunlu rotasyonu kaldığı tek bakışta görünür.</p>'
            . '<div class="tablewrap"><table class="asi pt-matris"><thead><tr>' . $mBas . '</tr></thead><tbody>' . $mSatir . '</tbody></table></div>';
    }
}

// ---- SEKME 3: EĞİTİM ASM ----
if ($sekme === 'asm') {
    $birimSec = '';
    foreach (PT_ASM_BIRIMLER as $b) $birimSec .= '<option value="' . e($b) . '">' . e($b) . '</option>';

    if ($duzenle) {
        $icerikGovde .= '<div class="yonetim-ust"><form method="post" id="pt-asm-form">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="asm"><input type="hidden" name="is" value="asm_ekle">'
            . '<b>Eğitim ASM görevlendirmesi / vekalet ekle</b>'
            . '<select name="birim">' . $birimSec . '</select>'
            . '<select name="tur" id="pt-asm-tur"><option value="asil">Asıl Asistan</option><option value="vekalet">Vekalet Eden Asistan</option><option value="hemsire">Hemşire</option></select>'
            . '<span id="pt-asm-kisi-wrap"><select name="kisi_id">' . $kisiSecenek() . '</select></span>'
            . '<span id="pt-asm-hem-wrap" hidden><input name="ad_soyad" placeholder="Hemşire Ad Soyad"> <input name="tc" placeholder="T.C. No (11 hane)" maxlength="11" style="width:130px"></span>'
            . '<label class="al">Başlangıç <input type="date" name="bas" value="' . e($hesap['ay_bas']) . '" required></label>'
            . '<label class="al">Bitiş <input type="date" name="bitis" value="' . e($hesap['ay_son']) . '"></label>'
            . '<button class="chip" type="submit">Ekle</button>'
            . '<small>Asıl asistanlar birimde devam ettiği sürece bitiş tarihini boş bırakabilir veya dönem sonunu yazabilirsiniz. Vekalet eklendiğinde vekalet eden kişinin Bölüm Puantajındaki o iş günleri otomatik olarak <code>08 17</code> olur.</small></form></div>'
            . '<script>(function(){var t=document.getElementById("pt-asm-tur"),kw=document.getElementById("pt-asm-kisi-wrap"),hw=document.getElementById("pt-asm-hem-wrap");if(!t)return;t.addEventListener("change",function(){var h=t.value==="hemsire";kw.hidden=h;hw.hidden=!h;});})();</script>';
    }

    $aSatir = '';
    foreach ($hesap['asm'] as $idx => $as) {
        $at = $as['atama'];
        $tcGoster = $duzenle ? $as['tc'] : ($as['tc'] !== '' ? substr($as['tc'], 0, 3) . '*****' . substr($as['tc'], -3) : '');
        $tcDurum = $tcGoster !== ''
            ? '<span class="mono">' . e($tcGoster) . '</span>'
            : '<span class="pt-rozet uyari">T.C. eksik</span>';
        $turEt = $as['tur'] === 'vekalet' ? ' <span class="pt-rozet">Vekalet</span>' : ($as['tur'] === 'hemsire' ? ' <span class="pt-rozet">Hemşire</span>' : '');
        $duzHuc = '';
        if ($duzenle) {
            $duzHuc = '<td><form method="post" class="pt-satir-form">'
                . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="asm"><input type="hidden" name="id" value="' . e($at['id']) . '">'
                . '<input type="date" name="bas" value="' . e($at['bas']) . '"> – <input type="date" name="bitis" value="' . e($at['bitis'] ?? '') . '">'
                . '<button class="chip" name="is" value="asm_guncelle">Kaydet</button> '
                . '<button class="chip sil" name="is" value="asm_sil" onclick="return confirm(\'Bu görevlendirme silinsin mi?\')">Sil</button>'
                . '</form></td>';
        }
        $aSatir .= '<tr>'
            . '<td class="mono">' . ($idx + 1) . '</td>'
            . '<td>' . $tcDurum . '</td>'
            . '<td><b>' . e($as['adi'] . ' ' . $as['soyadi']) . '</b>' . $turEt . '</td>'
            . '<td>' . e($as['unvan']) . '</td>'
            . '<td><b>' . e($as['birim']) . '</b></td>'
            . '<td class="mono">' . e(pt_tarih_tr($as['bas'])) . '</td>'
            . '<td class="mono">' . e(pt_tarih_tr($as['bitis'])) . '</td>'
            . '<td class="mono"><b>' . str_replace('.', ',', (string)$as['gun']) . '</b></td>'
            . $duzHuc
            . '</tr>';
    }
    if ($aSatir === '') $aSatir = '<tr><td colspan="' . ($duzenle ? 9 : 8) . '" class="muted">Bu ay için kayıtlı Eğitim ASM görevlendirmesi yok.</td></tr>';

    $icerikGovde .= '<div class="or-baslik"><h2>' . e($hesap['ay_yazi'] . ' ' . $hesap['yil']) . ' Eğitim ASM Personelleri Çalışma Bildirim Formu</h2>'
        . '<a class="chip" href="?ay=' . e($ym) . '&amp;belge=asm_xlsx">Resmi Excel indir (.xlsx)</a></div>'
        . '<div class="tablewrap"><table class="asi"><thead><tr><th>S.N.</th><th>T.C. Kimlik No</th><th>Adı Soyadı</th><th>Ünvanı</th><th>Birim Adı</th><th>Başlangıç</th><th>Bitiş</th><th>Çalışılan Gün</th>' . ($duzenle ? '<th>Genel görev aralığı</th>' : '') . '</tr></thead><tbody>' . $aSatir . '</tbody></table></div>';

    // Eğitim Sorumlusu (Ceyhun Yurtsever) aylık çizelgesi
    $scGunBas = '<th>Saat</th>';
    $scTopSec = '<td><small class="muted">Tüm gün</small></td>';
    for ($g = 1; $g <= $hesap['gun_sayisi']; $g++) {
        $ymd = sprintf('%04d-%02d-%02d', $hesap['yil'], $hesap['ay'], $g);
        $gd = $hesap['gun_durumlari'][$ymd];
        $hg = (int)date('N', strtotime($ymd));
        $cls = ($gd === 'haftasonu' || $gd === 'tam') ? ' class="pt-tatil"' : '';
        $scGunBas .= '<th' . $cls . '>' . $g . '<br><small>' . PT_GUN_KISA[$hg] . '</small></th>';
        $gunYizin = ($hesap['sorumlu'][$g][0] ?? '') === 'Y. izin';
        $scTopSec .= '<td' . $cls . '>' . ($duzenle ? '<select name="sg[' . $g . ']" style="font-size:11px;padding:1px"><option value="">—</option><option value="yizin"' . ($gunYizin ? ' selected' : '') . '>Y.İ</option></select>' : '') . '</td>';
    }
    $scSatirlar = $duzenle ? '<tr>' . $scTopSec . '</tr>' : '';
    foreach (PT_ASM_SAATLER as $si => $saatEt) {
        $huc = '<td class="mono" style="white-space:nowrap">' . e($saatEt) . '</td>';
        for ($g = 1; $g <= $hesap['gun_sayisi']; $g++) {
            $ymd = sprintf('%04d-%02d-%02d', $hesap['yil'], $hesap['ay'], $g);
            $gd = $hesap['gun_durumlari'][$ymd];
            $cls = ($gd === 'haftasonu' || $gd === 'tam') ? ' class="pt-tatil"' : '';
            $deger = $hesap['sorumlu'][$g][$si] ?? '';
            if ($duzenle) {
                $chk = $deger === 'X' ? ' checked' : '';
                $huc .= '<td' . $cls . ' style="text-align:center"><input type="checkbox" name="sc[' . $g . '][' . $si . ']" value="X"' . $chk . '></td>';
            } else {
                $huc .= '<td' . $cls . ' style="text-align:center">' . e($deger) . '</td>';
            }
        }
        $scSatirlar .= '<tr>' . $huc . '</tr>';
    }
    $icerikGovde .= '<details class="kat" open><summary><b>Eğitim Sorumlusu (' . e($d['imzalar']['asm_sorumlu_baslik']) . ') Aylık Saat Çizelgesi</b><span class="c">1. Excel sayfası</span></summary>'
        . '<form method="post"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="asm"><input type="hidden" name="is" value="sorumlu_kaydet">'
        . '<div class="tablewrap"><table class="asi pt-izgara"><thead><tr>' . $scGunBas . '</tr></thead><tbody>' . $scSatirlar . '</tbody></table></div>'
        . ($duzenle ? '<p style="margin:10px 0"><button class="chip" type="submit">Çizelgeyi kaydet</button> <button class="chip" type="submit" name="varsayilan" value="1">Varsayılan Çarşamba–Perşembe (08–14) düzenine sıfırla</button></p>' : '')
        . '</form></details>';

    // Kişi bazlı birikimli Eğitim ASM süreleri
    $asmTopSatir = '';
    foreach ($ilerleme as $il) {
        if ($il['asm_gun'] <= 0 && empty($il['asm_birimler'])) continue;
        $asmTopSatir .= '<tr><td><b>' . e($il['kisi']['ad']) . '</b></td><td>' . e(implode(', ', $il['asm_birimler'])) . '</td><td class="mono"><b>' . $il['asm_gun'] . ' gün</b> (~' . number_format($il['asm_gun'] / 30, 1, ',', '.') . ' ay)</td></tr>';
    }
    if ($asmTopSatir !== '') {
        $icerikGovde .= '<details class="kat"><summary><b>Kişi bazlı toplam Eğitim ASM çalışma süreleri</b></summary>'
            . '<div class="tablewrap"><table class="asi"><thead><tr><th>Asistan</th><th>Görev yaptığı birimler</th><th>Bugüne kadar toplam süre</th></tr></thead><tbody>' . $asmTopSatir . '</tbody></table></div></details>';
    }
}

// ---- SEKME 4: KİŞİLER, TATİLLER VE İÇE AKTAR ----
if ($sekme === 'kisiler') {
    if ($duzenle) {
        // 1) Mevcut Excel/Word dosyalarından tek tıkla içe aktarma
        $icerikGovde .= '<div class="yonetim-ust">'
            . '<form method="post" enctype="multipart/form-data">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="kisiler"><input type="hidden" name="is" value="ice_aktar">'
            . '<b>Mevcut dosyalardan tek tıkla içe aktar (' . e($hesap['ay_yazi'] . ' ' . $hesap['yil']) . ')</b>'
            . '<label class="al">Bölüm Puantajı (.xlsx) <input type="file" name="bolum_xlsx" accept=".xlsx"></label>'
            . '<label class="al">Rotasyon Mutemet (.docx) <input type="file" name="rotasyon_docx" accept=".docx"></label>'
            . '<label class="al">Eğitim ASM (.xlsx) <input type="file" name="asm_xlsx" accept=".xlsx"></label>'
            . '<button class="chip" type="submit">Dosyaları içe aktar</button>'
            . '<small>İlk kurulumda son ayın 3 dosyasını seçip yüklediğinizde tüm asistanlar, izinler, 8 Eğitim ASM birimi, T.C. kimlik numaraları ve aktif rotasyonlar otomatik olarak kaydedilir. T.C. numaraları yalnızca sunucudaki korumalı alanda tutulur.</small>'
            . '</form></div>';

        // 2) Bu ayın resmi tatil ve yarım gün (Arefe 08 12) ayarları
        $gunSeciciler = '';
        for ($g = 1; $g <= $hesap['gun_sayisi']; $g++) {
            $ymd = sprintf('%04d-%02d-%02d', $hesap['yil'], $hesap['ay'], $g);
            $hg = (int)date('N', strtotime($ymd));
            if ($hg >= 6) continue; // hafta sonu zaten tatil
            $durum = $hesap['gun_durumlari'][$ymd];
            $gunSeciciler .= '<label class="pt-gun-kutu ' . e($durum) . '"><span><b>' . $g . '</b> ' . PT_GUN_KISA[$hg] . '</span>'
                . '<select name="tatil[' . $ymd . ']">'
                . '<option value="mesai"' . ($durum === 'mesai' ? ' selected' : '') . '>Mesai</option>'
                . '<option value="yarim"' . ($durum === 'yarim' ? ' selected' : '') . '>08 12 (Yarım)</option>'
                . '<option value="tam"' . ($durum === 'tam' ? ' selected' : '') . '>Tatil</option>'
                . '</select></label>';
        }
        $kayitliDusum = $d['ay_ayar'][$ym]['asm_tatil_dusum'] ?? '';
        $icerikGovde .= '<details class="kat" open><summary><b>' . e($hesap['ay_yazi'] . ' ' . $hesap['yil']) . ' resmi tatil ve yarım gün (08 12) ayarları</b><span class="c">Gereken mesai: ' . str_replace('.', ',', (string)$hesap['gereken_saat']) . ' saat</span></summary>'
            . '<form method="post" style="padding:10px 0 12px;border-top:1px solid var(--line)">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="kisiler"><input type="hidden" name="is" value="tatil_kaydet">'
            . '<div class="pt-gun-izgara">' . $gunSeciciler . '</div>'
            . '<div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:10px;align-items:center">'
            . '<label class="al">Eğitim ASM gün hesabından düşülecek resmi tatil günü: <input type="text" name="asm_tatil_dusum" value="' . e((string)$kayitliDusum) . '" placeholder="Otomatik (' . str_replace('.', ',', (string)$hesap['varsayilan_dusum']) . ')" style="width:120px"></label>'
            . '<button class="chip" type="submit">Tatil ayarlarını kaydet</button>'
            . '<small class="muted">Ör. 28–29 Ekim\'de otomatik 1,5 gün düşülür (31 → 29,5 gün). Düşüm yapılmamasını istediğiniz ayda <code>0</code> yazabilirsiniz.</small>'
            . '</div></form></details>';

        // 3) Resmi belge imza isimleri
        $im = $d['imzalar'];
        $icerikGovde .= '<details class="kat"><summary><b>Resmi belgelerdeki imza ve sorumlu bilgileri</b></summary>'
            . '<form method="post" class="yonetim-ust" style="margin:10px 0"><div style="display:grid;gap:8px;width:100%">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="kisiler"><input type="hidden" name="is" value="imza_kaydet">'
            . '<label class="al">Rotasyon Mutemet Hazırlayan Ad: <input name="rotasyon_hazirlayan_ad" value="' . e($im['rotasyon_hazirlayan_ad']) . '" style="min-width:260px"></label>'
            . '<label class="al">Rotasyon Mutemet Hazırlayan Ünvan: <input name="rotasyon_hazirlayan_unvan" value="' . e($im['rotasyon_hazirlayan_unvan']) . '" style="flex:1;min-width:320px"></label>'
            . '<label class="al">Eğitim ASM Sorumlusu Başlık Adı: <input name="asm_sorumlu_baslik" value="' . e($im['asm_sorumlu_baslik']) . '" style="min-width:240px"></label>'
            . '<label class="al">Eğitim ASM Sol İmza: <input name="asm_sorumlu_imza" value="' . e($im['asm_sorumlu_imza']) . '" style="min-width:280px"></label>'
            . '<label class="al">Eğitim ASM Sağ İmza: <input name="asm_onay_imza" value="' . e($im['asm_onay_imza']) . '" style="min-width:280px"></label>'
            . '<div><button class="chip" type="submit">İmza bilgilerini kaydet</button></div>'
            . '</div></form></details>';

        // 4) Yeni asistan ekle
        $icerikGovde .= '<div class="yonetim-ust" style="margin-top:14px"><form method="post">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="kisiler"><input type="hidden" name="is" value="kisi_ekle">'
            . '<b>Yeni asistan ekle</b>'
            . '<input name="ad" placeholder="Ad Soyad" required>'
            . '<input name="tc" placeholder="T.C. Kimlik No (isteğe bağlı)" maxlength="11" style="width:185px">'
            . '<label class="al">Başlangıç <input type="date" name="baslangic"></label>'
            . '<input name="kullanici" placeholder="Hesap kullanıcı adı (boşsa oto)" style="width:190px">'
            . '<button class="chip" type="submit">Ekle</button>'
            . '</form></div>';
    }

    // Kayıtlı tüm asistanlar tablosu
    $kSatir = '';
    foreach ($d['asistanlar'] as $idx => $a) {
        if ($duzenle) {
            $fid = 'kf-' . $a['id'];
            $kSatir .= '<tr>'
                . '<td><input type="number" name="sira" form="' . $fid . '" value="' . (int)($a['sira'] ?? ($idx + 1)) . '" style="width:58px"></td>'
                . '<td><input name="ad" form="' . $fid . '" value="' . e($a['ad']) . '" required style="min-width:170px"></td>'
                . '<td><input name="tc" form="' . $fid . '" value="' . e($a['tc'] ?? '') . '" placeholder="11 hane" maxlength="11" class="mono" style="width:125px"></td>'
                . '<td><input name="kullanici" form="' . $fid . '" value="' . e($a['kullanici'] ?? '') . '" placeholder="ad.soyad" class="mono" style="width:140px"></td>'
                . '<td><input type="date" name="baslangic" form="' . $fid . '" value="' . e($a['baslangic'] ?? '') . '"></td>'
                . '<td><select name="durum" form="' . $fid . '"><option value="aktif"' . (($a['durum'] ?? 'aktif') === 'aktif' ? ' selected' : '') . '>Aktif</option><option value="ayrildi"' . (($a['durum'] ?? '') === 'ayrildi' ? ' selected' : '') . '>Ayrıldı / Uzman</option></select>'
                . '<input type="date" name="ayrilis" form="' . $fid . '" value="' . e($a['ayrilis'] ?? '') . '" title="Ayrılış tarihi" style="width:130px;margin-left:4px"></td>'
                . '<td class="pt-aksiyon"><form id="' . $fid . '" method="post" style="display:inline"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="ay" value="' . e($ym) . '"><input type="hidden" name="sekme" value="kisiler"><input type="hidden" name="id" value="' . e($a['id']) . '">'
                . '<button class="chip" name="is" value="kisi_guncelle">Kaydet</button> '
                . '<button class="chip sil" name="is" value="kisi_sil" onclick="return confirm(\'' . e(addslashes($a['ad'])) . ' kaydı tamamen silinsin mi? (Mezun olanlar için Ayrıldı durumunu seçmeniz önerilir.)\')">Sil</button></form></td>'
                . '</tr>';
        } else {
            // Hoca görünümünde T.C. numarası maskeli gösterilir
            $tcMask = !empty($a['tc']) ? (substr($a['tc'], 0, 3) . '*****' . substr($a['tc'], -3)) : '—';
            $kSatir .= '<tr><td class="mono">' . (int)($a['sira'] ?? ($idx + 1)) . '</td><td><b>' . e($a['ad']) . '</b></td><td class="mono">' . e($tcMask) . '</td><td class="mono">' . e($a['kullanici'] ?: '—') . '</td><td>' . e($a['baslangic'] ? pt_tarih_tr($a['baslangic']) : '—') . '</td><td>' . e(($a['durum'] ?? 'aktif') === 'aktif' ? 'Aktif' : 'Ayrıldı') . '</td></tr>';
        }
    }
    if ($kSatir === '') $kSatir = '<tr><td colspan="' . ($duzenle ? 7 : 6) . '" class="muted">Henüz kayıtlı asistan yok.</td></tr>';

    $icerikGovde .= '<div class="or-baslik"><h2>Asistan kadrosu (' . count($d['asistanlar']) . ')</h2>'
        . (hesap_yonetim_yetkisi() ? '<a class="chip" href="hesaplar.php">Toplu hesap aç / Yetkileri yönet →</a>' : '') . '</div>'
        . '<div class="tablewrap"><table class="asi"><thead><tr><th>Sıra</th><th>Ad Soyad</th><th>T.C. Kimlik No</th><th>Hesap adı</th><th>Başlangıç</th><th>Durum / Ayrılış</th>' . ($duzenle ? '<th></th>' : '') . '</tr></thead><tbody>' . $kSatir . '</tbody></table></div>';

    // Asistan profil formu bilgileri ve değişiklik kaydı: telefon yalnızca puantaj yetkililerine (admin, başasistan, puantaj sorumlusu) görünür
    if ($duzenle) {
        $pSatir = '';
        foreach ($d['asistanlar'] as $a) {
            $pr = $a['profil'] ?? [];
            $yer = !empty($pr['nerede']) ? PT_PROFIL_NEREDE[$pr['nerede']] . (!empty($pr['nerede_rot']) ? ': ' . pt_rotasyon_kisa_ad($pr['nerede_rot']) : '') : '';
            $pSatir .= '<tr><td><b>' . e($a['ad']) . '</b></td>'
                . '<td>' . (pt_profil_dolu($a) ? e($yer) : '<span class="pt-rozet uyari">Form doldurulmadı</span>') . '</td>'
                . '<td>' . e($pr['asm_birim'] ?? '') . '</td>'
                . '<td class="mono">' . e(isset($pr['telefon']) ? pt_telefon_goster($pr['telefon']) : '') . '</td>'
                . '<td>' . (!empty($pr['tarih']) ? e(date('d.m.Y H:i', (int)$pr['tarih'])) : '') . '</td>'
                . '<td>' . (($a['durum'] ?? 'aktif') === 'ayrildi' ? '' : implode('<br>', array_map(fn($x) => '<span class="pt-rozet uyari">' . e($x) . '</span>', pt_beyan_sorunlar($d, $a)))) . '</td></tr>';
        }
        $icerikGovde .= '<div class="or-baslik"><h2>Asistan profil bilgileri</h2></div>'
            . '<p class="muted"><small>Asistanların profil formunda kendi girdiği bilgiler (başlangıç tarihi ve rotasyonlar yukarıdaki kayıtlara işlenir). Telefon yalnızca sizin yetkinizle görünür.</small></p>'
            . '<div class="tablewrap"><table class="asi"><thead><tr><th>Ad Soyad</th><th>Şu an</th><th>Eğitim ASM birimi</th><th>Cep telefonu</th><th>Son güncelleme</th><th>Eksik / çakışan beyan</th></tr></thead><tbody>'
            . ($pSatir !== '' ? $pSatir : '<tr><td colspan="6" class="muted">Henüz kayıtlı asistan yok.</td></tr>') . '</tbody></table></div>';
        $lSatir = '';
        foreach (array_slice(array_reverse($d['profil_log']), 0, 60) as $l) {
            $lSatir .= '<tr><td class="mono">' . e(date('d.m.Y H:i', (int)$l['zaman'])) . '</td><td>' . e($l['ad']) . '</td><td>' . e($l['alan']) . '</td>'
                . '<td>' . e($l['eski'] !== '' ? $l['eski'] : '—') . '</td><td>' . e($l['yeni']) . '</td><td class="mono">' . e($l['kim']) . '</td></tr>';
        }
        $icerikGovde .= '<details style="margin:12px 0"><summary><b>Profil değişiklik kaydı</b> (son ' . min(60, count($d['profil_log'])) . ' / ' . count($d['profil_log']) . ')</summary>'
            . '<div class="tablewrap"><table class="asi"><thead><tr><th>Zaman</th><th>Asistan</th><th>Alan</th><th>Önce</th><th>Sonra</th><th>Yapan hesap</th></tr></thead><tbody>'
            . ($lSatir !== '' ? $lSatir : '<tr><td colspan="6" class="muted">Henüz değişiklik yok.</td></tr>') . '</tbody></table></div></details>';
    }
}

sayfa('Puantaj ve rotasyon', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Puantaj ve rotasyon</div>
    <h1>Puantaj, rotasyon ve Eğitim ASM</h1>
    <p class="lede">Tek veri kaynağından Bölüm Puantaj Listesi (SÇ. LS.03), Zorunlu Rotasyon Mutemet Listesi ve Eğitim ASM Çalışma Bildirim Formu üretimi.</p>
  </div>' . $kutu . $ustCubuk . $icerikGovde . '
  <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a>' . (hesap_yonetim_yetkisi() ? ' <a class="chip" href="hesaplar.php">Hesaplar ve yetkiler</a>' : '') . ' <a class="chip" href="oryantasyon.php">Oryantasyon</a> <a class="chip" href="calisma.php">Çalışma listesi</a></p>');
