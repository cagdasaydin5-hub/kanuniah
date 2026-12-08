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
    $rol = null; $ad = ''; $ek = false;
    foreach (['yonetici' => YONETICI_CFG, 'asistan' => ASISTAN_CFG] as $r => $dosya) {
        $c = hesap_oku($dosya);
        if ($c && strcasecmp($c['kullanici'], $k) === 0 && password_verify($s, $c['hash'])) { $rol = $r; $ad = $c['kullanici']; break; }
    }
    $ana = $rol === 'yonetici';
    if (!$rol) foreach (['yonetici' => EK_YONETICI_CFG, 'asistan' => EK_ASISTAN_CFG] as $r => $dosya) {
        foreach (ek_hesaplar($dosya) as $ekad => $hash) {
            if (strcasecmp($ekad, $k) === 0 && password_verify($s, $hash)) { $rol = $r; $ad = (string)$ekad; $ek = true; break 2; }
        }
    }
    if ($rol) {
        session_regenerate_id(true);
        $_SESSION['ok'] = 1;
        $_SESSION['rol'] = $rol;
        $_SESSION['ana'] = $ana;
        // Kimin girdiği: sifre.php kişinin kendi şifresini değiştirirken kullanır.
        $_SESSION['kullanici'] = $ad;
        $_SESSION['ek'] = $ek;
        // "Bu cihazda oturumu açık tut" işaretliyse cihaz çıkış yapana kadar açık kalır.
        if (!empty($_POST['h'])) kalici_ver(); else kalici_sil();
        header('Location: ./');
        exit;
    }
    sleep(1);
    $hata = 'Kullanıcı adı veya şifre hatalı.';
}

if (rol()) {
    $k = $_GET['k'] ?? '';
    $f = (preg_match('/^[a-z0-9-]+$/', $k) && is_file(__DIR__ . "/sayfa-$k.html")) ? "sayfa-$k.html" : 'icerik.html';
    $h = file_get_contents(__DIR__ . '/' . $f);
    $yon = rol() === 'yonetici'
        ? '<a class="tile" href="yonetim.php"><b>Dosya yönetimi</b><span>Yükle, klasör aç, yeniden adlandır, taşı, sil · yalnızca yönetici</span></a>'
        : '';
    // Ortak asistan hesabının şifresini kişiler değiştiremez (yalnızca yönetici, panelden); ona kutu gösterilmez.
    if (!ortak_asistan()) $yon = '<a class="tile" href="sifre.php"><b>Şifre değiştir</b><span>Kendi hesabınızın şifresini yenileyin</span></a>' . $yon;
    echo str_replace('<!--YONETIM-->', $yon, $h);
    exit;
}

$h = file_get_contents(__DIR__ . '/giris.html');
$kutu = $hata ? '<p class="giris-hata" role="alert">' . e($hata) . '</p>' : '';
echo str_replace('<!--HATA-->', $kutu, $h);
