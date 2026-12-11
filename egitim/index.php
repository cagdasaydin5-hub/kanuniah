<?php
require __DIR__ . '/ortak.php';
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');

if (!is_file(ASISTAN_CFG)) { header('Location: kurulum.php'); exit; }

if (isset($_GET['cikis'])) {
    oturum_kapat();
    header('Location: ../');
    exit;
}

$hata = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $k = trim($_POST['k'] ?? '');
    $s = $_POST['s'] ?? '';
    $hesap = kullanici_bul($k);
    if ($hesap && password_verify($s, $hesap['hash'])) {
        session_regenerate_id(true);
        oturum_yaz($hesap);
        unset($_SESSION['profil_tamam'], $_SESSION['profil_gec']);
        // "Bu cihazda oturumu açık tut" işaretliyse cihaz çıkış yapana kadar açık kalır.
        if (!empty($_POST['h'])) kalici_ver(); else kalici_sil();
        header('Location: ' . (sifre_degismeli() ? 'sifre.php' : (profil_gerekli() ? 'profil.php' : './')));
        exit;
    }
    sleep(1);
    $hata = 'Kullanıcı adı veya şifre hatalı.';
}

if (rol()) {
    if (sifre_degismeli()) { header('Location: sifre.php'); exit; }
    if (profil_gerekli()) { header('Location: profil.php'); exit; }
    $k = $_GET['k'] ?? '';
    $f = (preg_match('/^[a-z0-9-]+$/', $k) && is_file(__DIR__ . "/sayfa-$k.html")) ? "sayfa-$k.html" : 'icerik.html';
    $h = file_get_contents(__DIR__ . '/' . $f);
    $klinik = '';
    $hesapGrup = '';
    if (!ortak_asistan()) {
        $kim = trim(($_SESSION['isim'] ?? '') !== '' ? $_SESSION['isim'] : ($_SESSION['kullanici'] ?? ''));
        $yetkiAd = YETKI_ADLARI[hesap_yetki()] ?? '';
        $etiket = trim($kim . ($yetkiAd ? " · $yetkiAd" : ''));
        $hesapGrup .= '<a class="tile" href="sifre.php"><b>Şifre değiştir</b><span>' . ($etiket !== '' ? e($etiket) : 'Hesabınızın şifresini yenileyin') . '</span></a>';
    }
    // Asistan, başasistan ve puantaj sorumlusu (kendi adına açılmış hesaplar) asistan_sayilir() ile aynı kutuları görür.
    if (asistan_sayilir()) {
        $klinik .= '<a class="tile" href="tez.php"><b>Tezim</b><span>Tez konusu, danışman, izlem ve teslim süreleri</span></a>';
        $klinik .= '<a class="tile" href="profil.php"><b>Profilim</b><span>Başlangıç, rotasyonlar, şu anki yeriniz, telefon</span></a>';
    } elseif (hesap_yetki() === 'hoca') {
        $klinik .= '<a class="tile" href="tez.php"><b>Tez danışmanlığı</b><span>Danışmanı olduğunuz asistanlar, geciken izlemler</span></a>';
    } elseif (hesap_yetki() === 'admin') {
        $klinik .= '<a class="tile" href="tez.php"><b>Tez takibi</b><span>Tüm asistanların tez süreleri ve danışmanları</span></a>';
    }
    if (hesap_yonetim_yetkisi()) {
        $hesapGrup .= '<a class="tile" href="hesaplar.php"><b>Hesaplar ve yetkiler</b><span>Hesap açın, yetki verin, şifre sıfırlayın</span></a>';
    }
    if (rol() === 'yonetici') {
        $hesapGrup .= '<a class="tile" href="yonetim.php"><b>Dosya yönetimi</b><span>Yükle, klasör aç, taşı, sil · yalnız yönetici</span></a>';
    }
    if (!empty($_SESSION['ana_mesaj'])) {
        $bilgi = '<p class="callout" role="status">' . e($_SESSION['ana_mesaj']) . '</p>';
        unset($_SESSION['ana_mesaj']);
        $h = str_replace('<!--BILGI-->', $bilgi, $h);
    }
    $h = str_replace(['<!--BILGI-->', '<!--KLINIK-->', '<!--HESAP-->'], ['', $klinik, $hesapGrup], $h);
    // Kutusu kalmayan grubun başlığı gösterilmez.
    echo preg_replace('~<section class="grup"[^>]*>\s*<h2[^>]*>[^<]*</h2>\s*<div class="grid">\s*</div>\s*</section>\s*~u', '', $h);
    exit;
}

$h = file_get_contents(__DIR__ . '/giris.html');
$kutu = $hata ? '<p class="giris-hata" role="alert">' . e($hata) . '</p>' : '';
echo str_replace('<!--HATA-->', $kutu, $h);
