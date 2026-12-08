<?php
// Giriş yapan kişi kendi hesabının şifresini değiştirir (mevcut şifresini bilerek).
// Kişiye özgü hesaplar içindir: panelden açılan ek asistan / ek yönetici hesapları ve ana yönetici.
// Ortak asistan hesabı (.htsifre.php) birçok kişice kullanıldığı için buradan değişmez; onu yönetici panelden değiştirir.
require __DIR__ . '/ortak.php';
giris_sart();

const SIFRE_ENAZ = 8;
const SIFRE_ENCOK = 72;      // bcrypt 72 bayttan sonrasını yok sayar
const SIFRE_DENEME = 5;      // bu kadar yanlış mevcut şifreden sonra oturum kapanır

function sifre_sayfa($govde) {
    sayfa('Şifre değiştir', '
  <div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › Şifre değiştir</div><h1>Şifre değiştir</h1></div>' . $govde . '
  <p><a class="chip" href="./">‹ Eğitim</a></p>');
}

if (ortak_asistan()) sifre_sayfa('
  <p class="callout">Ortak asistan hesabıyla giriş yaptınız. Bu hesabı birden çok kişi kullandığı için şifresi buradan değiştirilemez; değişmesi gerekiyorsa yöneticiye bildirin. Kendi adınıza açılmış bir hesabınız varsa çıkış yapıp onunla girin.</p>');

$hesap = oturum_hesabi();
if (!$hesap) sifre_sayfa('
  <p class="callout">Şifrenizi değiştirebilmek için bir kez <a href="./?cikis=1">çıkış yapıp</a> yeniden giriş yapın.</p>');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $don = function ($mesaj, $tamam = false) {
        $_SESSION['sifre_mesaj'] = [$mesaj, $tamam];
        header('Location: sifre.php');
        exit;
    };
    $eski = (string)($_POST['m'] ?? ''); $yeni = (string)($_POST['s'] ?? '');
    if (!password_verify($eski, $hesap['hash'])) {
        sleep(1);
        $_SESSION['sifre_deneme'] = ($_SESSION['sifre_deneme'] ?? 0) + 1;
        if ($_SESSION['sifre_deneme'] >= SIFRE_DENEME) { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
        $don('Mevcut şifre hatalı.');
    }
    if (strlen($yeni) < SIFRE_ENAZ || strlen($yeni) > SIFRE_ENCOK) $don('Yeni şifre en az ' . SIFRE_ENAZ . ', en çok ' . SIFRE_ENCOK . ' karakter olmalı.');
    if ($yeni !== (string)($_POST['s2'] ?? '')) $don('Yeni şifre iki kez aynı yazılmalı.');
    if ($yeni === $eski) $don('Yeni şifre mevcut şifreden farklı olmalı.');
    if (strcasecmp($yeni, $hesap['ad']) === 0) $don('Şifre kullanıcı adıyla aynı olamaz.');

    if ($hesap['ek']) {
        $d = ek_hesaplar($hesap['dosya']);
        if (!isset($d[$hesap['ad']])) $don('Hesap bulunamadı.');
        $d[$hesap['ad']] = password_hash($yeni, PASSWORD_DEFAULT);
        $ok = ek_hesaplar_yaz($d, $hesap['dosya']);
    } else {
        $ok = hesap_yaz($hesap['dosya'], $hesap['ad'], $yeni);
    }
    if (!$ok) $don('Şifre kaydedilemedi.');
    unset($_SESSION['sifre_deneme']);
    session_regenerate_id(true);
    oturum_hatirla_hesap_iptal(rol(), $hesap['ek'], $hesap['ad']);
    oturum_hatirla_olustur(rol(), $hesap['ad'], $hesap['ek']); // bu tarayıcı sabit girişte kalsın
    $don('Şifreniz değişti. Diğer cihazlardaki sabit girişler iptal edildi; bu tarayıcıda oturumunuz açık kaldı.', true);
}

[$mesaj, $tamam] = $_SESSION['sifre_mesaj'] ?? ['', false];
unset($_SESSION['sifre_mesaj']);
$kutu = $mesaj === '' ? '' : ($tamam
    ? '<p class="callout" role="status">' . e($mesaj) . '</p>'
    : '<p class="giris-hata" role="alert">' . e($mesaj) . '</p>');

sifre_sayfa(($tamam ? $kutu : '') . '
  <form class="giris" method="post" action="sifre.php">
    <input type="hidden" name="t" value="' . csrf() . '">
    <p class="sub">Hesap: <b>' . e($hesap['ad']) . '</b></p>' . ($tamam ? '' : $kutu) . '
    <input type="text" name="k" value="' . e($hesap['ad']) . '" autocomplete="username" hidden readonly>
    <label>Mevcut şifre<input name="m" type="password" autocomplete="current-password" required></label>
    <label>Yeni şifre (en az ' . SIFRE_ENAZ . ' karakter)<input name="s" type="password" autocomplete="new-password" minlength="' . SIFRE_ENAZ . '" maxlength="' . SIFRE_ENCOK . '" required></label>
    <label>Yeni şifre (tekrar)<input name="s2" type="password" autocomplete="new-password" minlength="' . SIFRE_ENAZ . '" maxlength="' . SIFRE_ENCOK . '" required></label>
    <button type="submit" class="btn">Şifreyi değiştir</button>
  </form>');
