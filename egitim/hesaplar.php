<?php
// Bireysel hesap ve yetki yönetimi (Admin ve Başasistan erişir).
// Admin: Başasistan, Hoca, Puantaj Sorumlusu ve Asistan hesaplarını açar, yetki değiştirir, şifre sıfırlar, siler.
// Başasistan: Asistan ve Puantaj Sorumlusu hesaplarını açar, şifre sıfırlar, siler.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
require_once __DIR__ . '/liste-motor.php';
giris_sart();
if (!hesap_yonetim_yetkisi()) { dur(403, 'Bu sayfa yalnızca admin ve başasistan hesabına açıktır.'); }

$admin = ana_yonetici();
$izinliYetkiler = $admin
    ? ['asistan' => 'Asistan', 'sahu' => 'SAHU Hekimi', 'puantaj' => 'Puantaj Sorumlusu', 'basasistan' => 'Başasistan', 'hoca' => 'Hoca (Öğretim Üyesi)']
    : ['asistan' => 'Asistan', 'sahu' => 'SAHU Hekimi', 'puantaj' => 'Puantaj Sorumlusu'];

// Puantaj dosyasındaki asistan kayıtlarını okuyup kullanıcı adı eşleştirmesini güncel tutmak için yardımcı
function hp_puantaj_oku() {
    if (!is_file(PUANTAJ_CFG)) return null;
    $h = @fopen(PUANTAJ_CFG, 'r');
    if (!$h) return null;
    flock($h, LOCK_SH);
    $s = (string)stream_get_contents($h);
    flock($h, LOCK_UN); fclose($h);
    $i = strpos($s, "\n");
    return $i === false ? null : (json_decode(substr($s, $i + 1), true) ?: null);
}
function hp_puantaj_bagla($kullanici, $isim) {
    if ($isim === '' || !is_file(PUANTAJ_CFG)) return;
    $h = @fopen(PUANTAJ_CFG, 'c+');
    if (!$h) return;
    flock($h, LOCK_EX);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $d = $i === false ? [] : (json_decode(substr($s, $i + 1), true) ?: []);
    $hedef = kat_katla($isim);
    $degisti = false;
    if (!isset($d['asistanlar'])) $d['asistanlar'] = [];
    foreach ($d['asistanlar'] as &$a) {   // "?? []" ile referans döngüsü kopyayı değiştirirdi; bağlantı yazılmazdı
        if (kat_katla($a['ad'] ?? '') === $hedef && ($a['kullanici'] ?? '') !== $kullanici) {
            $a['kullanici'] = $kullanici;
            $degisti = true;
        }
    }
    unset($a);
    if ($degisti) {
        rewind($h); ftruncate($h, 0);
        fwrite($h, "<?php exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($h); @chmod(PUANTAJ_CFG, 0600);
    }
    flock($h, LOCK_UN); fclose($h);
}

function hp_don($mesaj, $ek = '') {
    $_SESSION['hp_mesaj'] = $mesaj;
    header('Location: hesaplar.php' . $ek);
    exit;
}

function hp_sabit_cakisma($k) {
    foreach ([YONETICI_CFG] as $f) {
        $h = hesap_oku($f);
        if ($h && !empty($h['kullanici']) && strcasecmp($h['kullanici'], $k) === 0) return true;
    }
    return false;
}

// Çakışmasız kullanıcı adı önerisi için mevcut isimleri ve kullanıcı adlarını derler.
function hp_mevcut_baglam($pd = null) {
    $isimler = [];
    $kullanicilar = [];
    foreach ([YONETICI_CFG] as $f) {
        $h = hesap_oku($f);
        if ($h && !empty($h['kullanici'])) {
            $kullanicilar[strtolower((string)$h['kullanici'])] = '';
        }
    }
    foreach (tum_ek_hesaplar() as $ad => $m) {
        $kullanicilar[strtolower($ad)] = $m['isim'];
        if ($m['isim'] !== '') $isimler[] = $m['isim'];
    }
    if ($pd === null) $pd = hp_puantaj_oku();
    foreach ($pd['asistanlar'] ?? [] as $a) {
        if (($a['durum'] ?? 'aktif') === 'aktif' && !empty($a['ad'])) {
            $isimler[] = $a['ad'];
        }
    }
    return [$isimler, $kullanicilar];
}

// Bir asistan satırının zaten ana admin hesabına ait olup olmadığını tespit eder (ör. Çağdaş Aydın -> cagdas).
function hp_admin_kisi_mi($adSoyad, $adminKul) {
    if ($adminKul === '' || $adSoyad === '') return false;
    $w = kullanici_kelimeler($adSoyad);
    if (!$w) return false;
    $birlesik = implode('', $w);
    return $w[0] === $adminKul || ($w[0] . ($w[1] ?? '')) === $adminKul || $birlesik === $adminKul;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $is = $_POST['is'] ?? '';

    if ($is === 'ekle') {
        $isim = trim(preg_replace('/\s+/u', ' ', (string)($_POST['isim'] ?? '')));
        $k = trim((string)($_POST['k'] ?? ''));
        $yetki = (string)($_POST['yetki'] ?? 'asistan');
        if (!isset($izinliYetkiler[$yetki])) hp_don('Bu yetki türünde hesap açma izniniz yok.');
        if ($isim === '' && $k === '') hp_don('Ad soyad girin.');
        if ($k === '' && $isim !== '') {
            [$mevIsim, $mevKul] = hp_mevcut_baglam();
            $oner = kullanici_adlari_oner([$isim], $mevIsim, $mevKul);
            $k = $oner[0] ?? '';
        }
        $s = (string)($_POST['s'] ?? '');
        $uretildi = false;
        if ($s === '') { $s = li_gecici_sifre(); $uretildi = true; }   // boşsa rastgele üretilir, bir kez gösterilir
        if (!preg_match('/^[\p{L}\p{N}._-]{2,40}$/u', $k)) hp_don('Kullanıcı adı 2–40 karakter olmalı ve boşluk içermemeli.');
        if (strlen($s) < 4 || strlen($s) > 72) hp_don('Başlangıç şifresi en az 4 karakter olmalı.');
        if (hp_sabit_cakisma($k)) hp_don('Bu kullanıcı adı ana yönetici hesabında kullanılıyor.');
        $mevcut = kullanici_bul($k);
        if ($mevcut && $mevcut['ek'] && !$admin && in_array($mevcut['yetki'], ['basasistan', 'hoca'], true)) {
            hp_don('Başasistan ve hoca hesaplarını yalnızca admin düzenleyebilir.');
        }
        $kayitAd = $mevcut ? $mevcut['ad'] : $k;
        $etiket = YETKI_ADLARI[$yetki] ?? $yetki;
        // Asistan sayılan yetkilerde puantaj kaydı da açılır. Başlangıç tarihi, T.C. ve telefon isteğe bağlıdır:
        // boş bırakılanları asistan ilk girişte profil formunda (profil.php) kendisi doldurur; girilen alan doğrulanır.
        $kisi = null;
        $listede = null;
        if (!$mevcut && yetki_asistan_sayilir($yetki)) {
            if (!is_file(PUANTAJ_CFG)) hp_don('Puantaj kayıt dosyası bulunamadı; önce Puantaj ve rotasyon sayfasını kurun.');
            $pdMevcut = hp_puantaj_oku();
            if ($pdMevcut === null) hp_don('Puantaj kayıt dosyası okunamadı.');
            // Puantaj listesinde zaten olan (ör. Kişiler sekmesinden eklenmiş) ve hesabı olmayan kişi: yeni kayıt açmadan hesaba bağlanır
            foreach ($pdMevcut['asistanlar'] ?? [] as $pa) {
                if (kat_katla($pa['ad'] ?? '') === kat_katla(ad_bas($isim))) { $listede = $pa; break; }
            }
            if ($listede && !empty($listede['kullanici']) && kullanici_bul($listede['kullanici'])) {
                hp_don('Hesap açılmadı: ' . $isim . ' puantaj listesinde zaten ' . $listede['kullanici'] . ' hesabına bağlı.');
            }
            foreach (tum_ek_hesaplar() as $hAd => $hk) {
                if ($hk['isim'] !== '' && kat_katla($hk['isim']) === kat_katla(ad_bas($isim))) {
                    hp_don('Hesap açılmadı: ' . $isim . ' adına zaten bir hesap var (' . $hAd . '). Aşağıdaki listeden düzenleyebilirsiniz.');
                }
            }
        }
        if (!$mevcut && yetki_asistan_sayilir($yetki) && !$listede) {
            $dog = li_dogrula([['no' => 1, 'ad' => $isim, 'tarih' => (string)($_POST['bas'] ?? ''), 'tc' => (string)($_POST['tc'] ?? ''),
                                'tel' => (string)($_POST['tel'] ?? ''), 'birim' => '']], array_replace(pt_bos_veri(), $pdMevcut), true);
            if (!$dog[0]['ok']) hp_don('Hesap açılmadı: ' . implode('; ', $dog[0]['hata']) . '.');
            $kisi = $dog[0];
        }
        $ok = ek_hesap_kaydet($kayitAd, password_hash($s, PASSWORD_DEFAULT), $yetki, $isim !== '' ? $isim : ($mevcut['isim'] ?? ''), true);
        if ($ok && $kisi) {
            $yazildi = pt_yaz(function (&$d) use ($kisi, $kayitAd) { return li_kayit_ekle($d, $kisi, $kayitAd); });
            if (!$yazildi) { ek_hesap_sil($kayitAd); hp_don('Puantaj kaydı yazılamadığı için hesap açılmadı.'); }
            li_log('asistan ekledi', 1);
        } elseif ($ok && $isim !== '') {
            hp_puantaj_bagla($kayitAd, $isim);
        }
        if ($ok && $uretildi) $_SESSION['hp_toplu_sonuc'] = [ad_bas($isim !== '' ? $isim : $kayitAd) . ' → ' . $kayitAd . " ($etiket) — geçici şifre: $s (yalnızca şimdi gösterilir)"];
        hp_don($ok
            ? ($mevcut ? "Hesap güncellendi: $kayitAd ($etiket) — İlk girişte yeni şifresini belirleyecek." : "Hesap açıldı: $kayitAd ($etiket) — İlk girişte kendi şifresini belirleyecek" . ($kisi || $listede ? ', eksik bilgilerini (başlangıç tarihi, T.C., telefon, rotasyonlar) profil formunda kendisi dolduracak.' : '.'))
            : 'Hesap kaydedilemedi.');
    }

    if ($is === 'guncelle') {
        $k = trim((string)($_POST['k'] ?? ''));
        $mevcut = kullanici_bul($k);
        if (!$mevcut || !$mevcut['ek']) hp_don('Hesap bulunamadı.');
        if (!$admin && in_array($mevcut['yetki'], ['basasistan', 'hoca'], true)) {
            hp_don('Başasistan ve hoca hesaplarını yalnızca admin düzenleyebilir.');
        }
        $yetki = isset($_POST['yetki']) ? (string)$_POST['yetki'] : $mevcut['yetki'];
        if (!isset($izinliYetkiler[$yetki])) $yetki = $mevcut['yetki'];
        $isim = isset($_POST['isim']) ? trim(preg_replace('/\s+/u', ' ', (string)$_POST['isim'])) : $mevcut['isim'];
        $yeniSifre = trim((string)($_POST['s'] ?? ''));
        $zorla = !empty($_POST['zorla']);
        $hash = $mevcut['hash'];
        $ilk = $mevcut['ilk'];
        if ($yeniSifre !== '') {
            if (strlen($yeniSifre) < 4 || strlen($yeniSifre) > 72) hp_don('Yeni başlangıç şifresi en az 4 karakter olmalı.');
            $hash = password_hash($yeniSifre, PASSWORD_DEFAULT);
            $ilk = true;
        } elseif ($zorla) {
            $ilk = true;
        }
        $ok = ek_hesap_kaydet($mevcut['ad'], $hash, $yetki, $isim, $ilk);
        if ($ok && $isim !== '') hp_puantaj_bagla($mevcut['ad'], $isim);
        $not = $ok && $ilk && !$mevcut['ilk'] ? ' Açık oturumu varsa bir sonraki sayfada, yoksa girişte şifresini değiştirmesi istenecek.' : '';
        hp_don($ok ? "{$mevcut['ad']} hesabı güncellendi." . $not : 'Güncellenemedi.');
    }

    if ($is === 'sil') {
        $k = trim((string)($_POST['k'] ?? ''));
        $mevcut = kullanici_bul($k);
        if (!$mevcut || !$mevcut['ek']) hp_don('Hesap bulunamadı.');
        if (strcasecmp($mevcut['ad'], (string)($_SESSION['kullanici'] ?? '')) === 0) hp_don('Kendi açık hesabınızı silemezsiniz.');
        if (!$admin && in_array($mevcut['yetki'], ['basasistan', 'hoca'], true)) {
            hp_don('Başasistan ve hoca hesaplarını yalnızca admin silebilir.');
        }
        hp_don(ek_hesap_sil($mevcut['ad']) ? "Hesap silindi: {$mevcut['ad']}" : 'Hesap silinemedi.');
    }

    if ($is === 'toplu_secili') {
        $s = (string)($_POST['s'] ?? '');
        if (strlen($s) < 4 || strlen($s) > 72) hp_don('Başlangıç şifresi en az 4 karakter olmalı.');
        $secilen = (array)($_POST['sec'] ?? []);
        if (!$secilen) hp_don('Hesap açılacak en az bir kişi seçin.');

        $adlar = (array)($_POST['ad'] ?? []);
        $kullar = (array)($_POST['kul'] ?? []);
        $roller = (array)($_POST['rol'] ?? []);

        $acilan = [];
        $uyarilar = [];
        $ortakHash = password_hash($s, PASSWORD_DEFAULT);

        foreach ($secilen as $idx) {
            $isim = trim(preg_replace('/\s+/u', ' ', (string)($adlar[$idx] ?? '')));
            $k = trim((string)($kullar[$idx] ?? ''));
            $yetki = (string)($roller[$idx] ?? 'asistan');
            if ($isim === '' || !isset($izinliYetkiler[$yetki])) continue;
            if (!preg_match('/^[\p{L}\p{N}._-]{2,40}$/u', $k)) {
                $uyarilar[] = "$isim (geçersiz kullanıcı adı: $k)";
                continue;
            }
            if (hp_sabit_cakisma($k) || kullanici_bul($k)) {
                $uyarilar[] = "$isim ($k kullanıcı adı zaten mevcut)";
                continue;
            }
            if (ek_hesap_kaydet($k, $ortakHash, $yetki, ad_bas($isim), true)) {
                hp_puantaj_bagla($k, $isim);
                $etiket = YETKI_ADLARI[$yetki] ?? $yetki;
                $acilan[] = ad_bas($isim) . ' → ' . $k . " ($etiket)";
            } else {
                $uyarilar[] = "$isim (kaydedilemedi)";
            }
        }
        if ($acilan) $_SESSION['hp_toplu_sonuc'] = $acilan;
        $ozet = count($acilan) . ' yeni hesap açıldı. Başlangıç şifresi kalıcıdır; herkes ilk girişte kendi yeni şifresini belirleyecek.';
        if ($uyarilar) $ozet .= ' Atlananlar: ' . implode(', ', $uyarilar) . '.';
        hp_don($ozet);
    }

    if ($is === 'tel_aktar') {   // "Ad Soyad;telefon" satırları: hesabı olana telefon yazar; olmayana (işaretliyse) SAHU hesabı açar. Numara kayda/loga yazılmaz.
        $uygula = !empty($_POST['uygula']);
        $sahuAc = !empty($_POST['sahu_ac']) && isset($izinliYetkiler['sahu']);
        [$mevIsim, $mevKul] = hp_mevcut_baglam();
        $hesaplar = tum_ek_hesaplar();
        $cikti = []; $say = ['tel' => 0, 'yeni' => 0, 'atla' => 0];
        foreach (preg_split('/\R/u', (string)($_POST['liste'] ?? '')) as $satir) {
            $p = preg_split('/[;\t]/u', trim($satir));
            $isim = trim(preg_replace('/\s+/u', ' ', (string)$p[0]));
            if ($isim === '') continue;
            $tel = pt_telefon_norm($p[1] ?? '');
            if ($tel === '') { $cikti[] = "$isim — atlandı: numara geçersiz"; $say['atla']++; continue; }
            $aday = array_filter($hesaplar, fn($h) => $h['yetki'] !== 'hoca' && ($admin || $h['yetki'] !== 'basasistan') && $h['isim'] !== '' && li_ayni_kisi($h['isim'], $isim));
            if (count($aday) > 1) { $tam = array_filter($aday, fn($h) => kat_katla($h['isim']) === kat_katla($isim)); if (count($tam) === 1) $aday = $tam; }
            if (count($aday) > 1) { $cikti[] = "$isim — atlandı: birden fazla hesapla eşleşti"; $say['atla']++; continue; }
            if ($aday) {
                $h = reset($aday);
                if ($uygula && !ek_hesap_kaydet($h['ad'], $h['hash'], $h['yetki'], $h['isim'], $h['ilk'], $tel)) { $cikti[] = "$isim — kaydedilemedi"; $say['atla']++; continue; }
                $cikti[] = ad_bas($isim) . " → {$h['ad']}: telefon " . ($uygula ? 'yazıldı' : 'yazılacak'); $say['tel']++;
            } elseif ($sahuAc) {
                $k = kullanici_adlari_oner([$isim], $mevIsim, $mevKul)[0] ?? '';
                $s = li_gecici_sifre();
                if ($k === '' || hp_sabit_cakisma($k) || ($uygula && !ek_hesap_kaydet($k, password_hash($s, PASSWORD_DEFAULT), 'sahu', ad_bas($isim), true, $tel))) { $cikti[] = "$isim — atlandı: hesap açılamadı"; $say['atla']++; continue; }
                $mevIsim[] = $isim; $mevKul[strtolower($k)] = $isim;
                $cikti[] = ad_bas($isim) . " → $k (SAHU Hekimi)" . ($uygula ? " — geçici şifre: $s" : ' — hesap açılacak'); $say['yeni']++;
            } else { $cikti[] = "$isim — hesap yok (SAHU hesabı açma işaretli değil)"; $say['atla']++; }
        }
        $_SESSION['hp_toplu_sonuc'] = $cikti;
        hp_don(($uygula ? 'Uygulandı' : 'Önizleme, hiçbir şey yazılmadı') . ": {$say['tel']} telefon, {$say['yeni']} yeni SAHU hesabı, {$say['atla']} atlandı.");
    }

    hp_don('Bilinmeyen işlem.');
}

$t = csrf();
$mesaj = $_SESSION['hp_mesaj'] ?? ''; unset($_SESSION['hp_mesaj']);
$topluSonuc = $_SESSION['hp_toplu_sonuc'] ?? []; unset($_SESSION['hp_toplu_sonuc']);
$kutu = $mesaj !== '' ? '<p class="callout" role="status">' . e($mesaj) . '</p>' : '';
if ($topluSonuc) {
    $kutu .= '<div class="callout"><b>Yeni açılan hesaplar:</b><pre class="mono" style="margin:8px 0 0;white-space:pre-wrap;font-size:13px">' . e(implode("\n", $topluSonuc)) . '</pre></div>';
}

$yetkiSecenek = function ($secili = 'asistan') use ($izinliYetkiler) {
    $h = '';
    foreach ($izinliYetkiler as $k => $et) {
        $h .= '<option value="' . e($k) . '"' . ($secili === $k ? ' selected' : '') . '>' . e($et) . '</option>';
    }
    return $h;
};

// Puantaj listesinde henüz bireysel hesabı olmayan aktif asistanları derle
$pd = hp_puantaj_oku();
[$tumIsimler, $tumKullanicilar] = hp_mevcut_baglam($pd);
$hesaplar = tum_ek_hesaplar();
$mevcutIsimAnahtar = [];
foreach ($hesaplar as $ad => $h) {
    if ($h['isim'] !== '') $mevcutIsimAnahtar[kat_katla($h['isim'])] = $ad;
}
$adminHesap = hesap_oku(YONETICI_CFG);
$adminKul = strtolower((string)($adminHesap['kullanici'] ?? ''));

$bekleyenAsistanlar = [];
foreach ($pd['asistanlar'] ?? [] as $a) {
    if (($a['durum'] ?? 'aktif') !== 'aktif') continue;
    $ad = trim((string)($a['ad'] ?? ''));
    if ($ad === '') continue;
    if (!empty($a['kullanici']) && kullanici_bul($a['kullanici'])) continue;
    if (isset($mevcutIsimAnahtar[kat_katla($ad)])) continue;
    $bekleyenAsistanlar[] = $ad;
}

$bekleyenOnerilen = kullanici_adlari_oner($bekleyenAsistanlar, $tumIsimler, $tumKullanicilar);
$hesapsizSayi = count($bekleyenAsistanlar);

// Tekli hesap formundaki JS için çakışan ilk isimler listesi
$benzersizIsim = [];
foreach ($tumIsimler as $ti) {
    $k = trim(kat_katla($ti));
    if ($k !== '' && !isset($benzersizIsim[$k])) $benzersizIsim[$k] = $ti;
}
$ilkAdSayac = [];
foreach ($benzersizIsim as $ti) {
    $w = kullanici_kelimeler($ti);
    if ($w) $ilkAdSayac[$w[0]] = ($ilkAdSayac[$w[0]] ?? 0) + 1;
}
$cakisanIlkAdlar = [];
foreach ($ilkAdSayac as $ilk => $n) {
    if ($n > 1) $cakisanIlkAdlar[$ilk] = true;
}
foreach (array_keys($tumKullanicilar) as $tk) {
    $cakisanIlkAdlar[$tk] = true;
}

$satirlar = '';
$sayac = ['basasistan' => 0, 'hoca' => 0, 'puantaj' => 0, 'asistan' => 0, 'sahu' => 0];
foreach ($hesaplar as $ad => $h) {
    $y = $h['yetki'];
    $sayac[$y] = ($sayac[$y] ?? 0) + 1;
    $duzenleyebilir = $admin || !in_array($y, ['basasistan', 'hoca'], true);
    $durumEtiket = $h['ilk']
        ? '<span class="pt-rozet uyari">Şifre değiştirecek</span>'
        : '<span class="pt-rozet tamam">Şifresini değiştirdi</span>';

    if ($duzenleyebilir) {
        $yetkiHucre = '<select name="yetki" form="hf-' . md5($ad) . '" aria-label="Yetki">' . $yetkiSecenek($y) . '</select>';
        $isimHucre = '<input name="isim" form="hf-' . md5($ad) . '" value="' . e($h['isim']) . '" placeholder="Ad Soyad" style="min-width:150px">';
        $islemHucre = '<form id="hf-' . md5($ad) . '" method="post" class="pt-satir-form">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="is" value="guncelle"><input type="hidden" name="k" value="' . e($ad) . '">'
            . '<input type="text" name="s" placeholder="Yeni başlangıç şifresi" style="width:150px" autocomplete="off">'
            . (!$h['ilk'] ? '<label class="pt-kucuk-sec"><input type="checkbox" name="zorla" value="1"> Sonraki girişte şifresini değiştirsin</label>' : '')
            . '<button class="chip" type="submit">Kaydet</button>'
            // Sil düğmesi aynı satırda kalsın diye ayrı (boş) forma form="" ile bağlı; önceden satırın sağına taşıp görünmüyordu
            . '<button class="chip sil hp-sil" type="submit" form="hs-' . md5($ad) . '" onclick="return confirm(\'' . e(addslashes($ad)) . ' hesabı silinsin mi? Giriş yapamaz, açık oturumu kapanır. Puantaj, rotasyon ve sunum kayıtları silinmez.\')">Hesabı sil</button></form>'
            . '<form id="hs-' . md5($ad) . '" method="post" hidden><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="is" value="sil"><input type="hidden" name="k" value="' . e($ad) . '"></form>';
    } else {
        $yetkiHucre = e(YETKI_ADLARI[$y] ?? $y);
        $isimHucre = e($h['isim'] !== '' ? $h['isim'] : '—');
        $islemHucre = '<span class="muted">Yalnızca admin düzenler</span>';
    }

    $satirlar .= '<tr>'
        . '<td class="mono hp-kul"><b>' . e($ad) . '</b></td>'
        // Telefonda (kart görünümü) kullanıcı adı ilk hücre yerine burada, etiketiyle gösterilir
        . '<td><span class="hp-kul-m"><small>Kullanıcı adı</small><b>' . e($ad) . '</b></span><small class="hp-kul-m hp-et">Ad Soyad</small>' . $isimHucre . '</td>'
        . '<td data-et="Yetki">' . $yetkiHucre . '</td>'
        . '<td>' . $durumEtiket . '</td>'
        . '<td class="pt-aksiyon" data-et="Şifre / işlem">' . $islemHucre . '</td>'
        . '</tr>';
}
if ($satirlar === '') $satirlar = '<tr><td colspan="5" class="muted">Henüz açılmış bireysel hesap yok.</td></tr>';

$ozetParca = [];
foreach (['basasistan' => 'Başasistan', 'hoca' => 'Hoca', 'puantaj' => 'Puantaj Sorumlusu', 'asistan' => 'Asistan', 'sahu' => 'SAHU'] as $k => $et) {
    if (!empty($sayac[$k])) $ozetParca[] = $sayac[$k] . ' ' . $et;
}
$ozetMetin = $ozetParca ? implode(' · ', $ozetParca) : 'Henüz hesap yok';

$puantajTopluKutu = '';
if ($hesapsizSayi > 0) {
    $onizlemeSatir = '';
    foreach ($bekleyenAsistanlar as $i => $ad) {
        $onerKul = $bekleyenOnerilen[$i] ?? '';
        $adminMi = hp_admin_kisi_mi($ad, $adminKul);
        $chk = $adminMi ? '' : ' checked';
        $not = $adminMi ? ' <span class="pt-rozet">Admin hesabınız var</span>' : '';
        $onizlemeSatir .= '<tr>'
            . '<td style="text-align:center"><input type="checkbox" name="sec[]" value="' . $i . '"' . $chk . '></td>'
            . '<td><b>' . e($ad) . '</b>' . $not . '<input type="hidden" name="ad[' . $i . ']" value="' . e($ad) . '"></td>'
            . '<td><input name="kul[' . $i . ']" value="' . e($onerKul) . '" class="mono" style="min-width:155px" required pattern="[A-Za-z0-9._-]{2,40}"></td>'
            . '<td><select name="rol[' . $i . ']">' . $yetkiSecenek('asistan') . '</select></td>'
            . '</tr>';
    }
    $puantajTopluKutu = '
    <details class="kat" open style="margin:0">
      <summary><b>Puantaj listesindeki asistanlara toplu hesap aç</b><span class="c">' . $hesapsizSayi . ' kişi</span></summary>
      <form method="post" style="display:block;border:0;padding:10px 0 12px;margin:0;border-top:1px solid var(--line)">
        <input type="hidden" name="t" value="' . $t . '">
        <input type="hidden" name="is" value="toplu_secili">
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px">
          <input type="text" name="s" placeholder="Başlangıç şifresi" required minlength="4" autocomplete="off" style="min-width:255px">
          <button class="chip" type="submit">Seçilenlere hesap aç</button>
        </div>
        <div class="tablewrap">
          <table class="asi">
            <thead><tr><th style="width:42px;text-align:center">Aç</th><th>Ad Soyad</th><th>Kullanıcı adı</th><th>Yetki</th></tr></thead>
            <tbody>' . $onizlemeSatir . '</tbody>
          </table>
        </div>
      </form>
    </details>';
}

$telAktarKutu = '
    <details class="kat" style="margin:0">
      <summary><b>Telefon aktar / SAHU hesabı aç (toplu)</b><span class="c">Ad Soyad;telefon</span></summary>
      <form method="post" style="display:block;border:0;padding:10px 0 12px;margin:0;border-top:1px solid var(--line)">
        <input type="hidden" name="t" value="' . $t . '">
        <input type="hidden" name="is" value="tel_aktar">
        <textarea name="liste" rows="8" class="mono" style="width:100%" placeholder="Ad Soyad;05xx xxx xx xx  (her satıra bir kişi)" required></textarea>
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:8px">
          <label><input type="checkbox" name="sahu_ac" value="1"> Hesabı olmayanlara SAHU Hekimi hesabı aç</label>
          <label><input type="checkbox" name="uygula" value="1"> Uygula (işaretli değilse yalnızca önizleme)</label>
          <button class="chip" type="submit">Çalıştır</button>
        </div>
      </form>
    </details>';

sayfa('Hesaplar ve yetkiler', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Hesaplar ve yetkiler</div>
    <h1>Hesaplar ve yetkiler</h1>
  </div>' . $kutu . '

  <details class="kat kural">
    <summary><b>Yetki düzeyleri ne işe yarar?</b><span class="c">' . e($ozetMetin) . '</span></summary>
    <div class="kural-ic" style="border-top:1px solid var(--line);padding-top:10px">
      <p><span class="ak-et">Admin</span> Tüm sistem, dosya yönetimi, puantaj/rotasyon ve tüm hesap türlerini (başasistan ve hocalar dahil) yönetir.</p>
      <p><span class="ak-et">Başasistan</span> Eğitim dosyalarını, oryantasyonu, akademik programı, puantaj/rotasyon sistemini ve asistan/puantaj hesaplarını yönetir.</p>
      <p><span class="ak-et">Puantaj</span> Eğitim materyallerini asistan gibi kullanır; <b>Puantaj ve rotasyon</b> ekranında ise tam yönetim ve resmi belge indirme yetkisine sahiptir.</p>
      <p><span class="ak-et">Hoca</span> Eğitim dosyalarını, hoca sunumlarını ve programları yönetir; puantaj ve rotasyon özetlerini görüntüler.</p>
      <p><span class="ak-et">Asistan</span> Eğitim materyallerini kullanır, sunum yükler; puantaj ekranında kendi izin/rapor bildirimini yapar ve kendi rotasyon ilerlemesini görür.</p>
    </div>
  </details>

  <div class="yonetim-ust">
    <form method="post" id="hp-ekle" class="hp-ekle">
      <input type="hidden" name="t" value="' . $t . '">
      <input type="hidden" name="is" value="ekle">
      <b>Hesap ekle</b>
      <input name="isim" id="hp-isim" placeholder="Ad Soyad" required autocomplete="off">
      <select name="yetki" id="hp-yetki" aria-label="Yetki">' . $yetkiSecenek('asistan') . '</select>
      <input name="k" id="hp-kul" placeholder="Kullanıcı adı" autocomplete="off">
      <input type="text" name="s" placeholder="Başlangıç şifresi" minlength="4" autocomplete="off">
      <span class="hp-asistan" id="hp-asistan">
        <input name="bas" type="text" placeholder="Başlangıç tarihi (isteğe bağlı)" inputmode="numeric" autocomplete="off">
        <input name="tc" placeholder="T.C. (isteğe bağlı)" inputmode="numeric" maxlength="11" autocomplete="off">
        <input name="tel" placeholder="Telefon (isteğe bağlı)" inputmode="tel" autocomplete="off">
      </span>
      <small class="muted" id="hp-asistan-not" style="flex-basis:100%">Yalnızca ad soyad yeterli. Kullanıcı adı ve şifre boşsa otomatik üretilir; asistan başlangıç tarihi, T.C., telefon ve rotasyonlarını ilk girişte kendisi doldurur.</small>
      <button class="chip" type="submit">Hesap ekle</button>
    </form>' . $telAktarKutu . $puantajTopluKutu . '
  </div>

  <h2>Kayıtlı bireysel hesaplar (' . count($hesaplar) . ')</h2>
  <div class="tablewrap">
    <table class="asi dosya hp-tablo">
      <thead><tr><th>Kullanıcı adı</th><th>Ad Soyad</th><th>Yetki</th><th>Şifre durumu</th><th>İşlem</th></tr></thead>
      <tbody>' . $satirlar . '</tbody>
    </table>
  </div>
  <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a> <a class="chip" href="puantaj.php">Puantaj ve rotasyon</a>' . (rol() === 'yonetici' ? ' <a class="chip" href="yonetim.php">Dosya yönetimi</a>' : '') . '</p>
  <script>
  (function(){
    var isim=document.getElementById("hp-isim"), kul=document.getElementById("hp-kul"), elle=false;
    var cakisan=' . json_encode($cakisanIlkAdlar) . ';
    var yt=document.getElementById("hp-yetki"), as=document.getElementById("hp-asistan");
    function goster(){var a=yt&&yt.value!=="hoca";if(as){as.style.display=a?"contents":"none";as.querySelectorAll("input").forEach(function(i){i.disabled=!a;});}var n=document.getElementById("hp-asistan-not");if(n)n.style.display=a?"":"none";}
    if(yt){yt.addEventListener("change",goster);goster();}
    if(!isim||!kul)return;
    kul.addEventListener("input",function(){elle=kul.value.trim()!=="";});
    isim.addEventListener("input",function(){
      if(elle)return;
      var s=isim.value.replace(/İ/g,"i").replace(/I/g,"ı").toLowerCase();
      var m={"ı":"i","ş":"s","ğ":"g","ü":"u","ö":"o","ç":"c","â":"a","î":"i","û":"u"};
      var w=s.replace(/[ışğüöçâîû]/g,function(c){return m[c]||c;}).replace(/[^a-z0-9]+/g," ").trim().split(/\s+/).filter(Boolean);
      if(!w.length){kul.value="";return;}
      var u=(cakisan[w[0]]&&w.length>=2)?(w[0]+w[1]):w[0];
      kul.value=u.slice(0,40);
    });
  })();
  </script>');
