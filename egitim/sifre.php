<?php
// Giriş yapan kişi kendi hesabının şifresini değiştirir (mevcut şifresini bilerek).
// İlk girişte (ya da sıfırlanan şifreyle girişte) başlangıç şifresini az önce giriş ekranında yazdığı için mevcut şifre
// bir daha sorulmaz; bu yalnızca o girişten sonraki 1 saat için geçerlidir. Açık bir oturumda yönetici "şifresini
// değiştirsin" derse ya da gönüllü değişiklikte mevcut şifre yine sorulur (başıboş kalmış oturum ele geçirilmesin).
// Kişiye özgü hesaplar içindir: panelden açılan ek asistan / ek yönetici hesapları ve ana yönetici.
// Ortak asistan hesabı (.htsifre.php) birçok kişice kullanıldığı için buradan değişmez; onu yönetici panelden değiştirir.
require __DIR__ . '/ortak.php';
giris_sart(false, true);

const SIFRE_ENAZ = 8;
const SIFRE_ENCOK = 72;      // bcrypt 72 bayttan sonrasını yok sayar
const SIFRE_DENEME = 5;      // bu kadar yanlış mevcut şifreden sonra oturum kapanır

$zorunlu = sifre_degismeli();
const SIFRE_ILK_SURE = 3600;
$eskiSorma = $zorunlu && !empty($_SESSION['ilk_sifre_dogrulandi']) && time() - (int)$_SESSION['ilk_sifre_dogrulandi'] < SIFRE_ILK_SURE;

function sifre_sayfa($govde, $zorunlu = false) {
    $alt = $zorunlu
        ? '<p><a class="chip" href="./?cikis=1">Çıkış yap</a></p>'
        : '<p><a class="chip" href="./">‹ Eğitim</a></p>';
    $baslik = $zorunlu ? 'İlk giriş — Şifre belirle' : 'Şifre değiştir';
    $ust = $zorunlu
        ? '<div class="eyebrow">Güvenlik adımı</div><h1>Yeni şifrenizi belirleyin</h1><p class="lede">İlk girişinizde (ya da şifreniz sıfırlandığında) size verilen başlangıç şifresini kendi şifrenizle değiştirmeniz gerekir.</p>'
        : '<div class="eyebrow"><a href="./">Eğitim</a> › Şifre değiştir</div><h1>Şifre değiştir</h1>';
    sayfa($baslik, '<div class="page-head">' . $ust . '</div>' . $govde . $alt);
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
    if ($eskiSorma) {
        if (password_verify($yeni, $hesap['hash'])) $don('Yeni şifre size verilen başlangıç şifresinden farklı olmalı.');
    } elseif (!password_verify($eski, $hesap['hash'])) {
        sleep(1);
        $_SESSION['sifre_deneme'] = ($_SESSION['sifre_deneme'] ?? 0) + 1;
        if ($_SESSION['sifre_deneme'] >= SIFRE_DENEME) { oturum_kapat(); header('Location: ./'); exit; }
        $don('Mevcut şifre hatalı.');
    }
    if (strlen($yeni) < SIFRE_ENAZ || strlen($yeni) > SIFRE_ENCOK) $don('Yeni şifre en az ' . SIFRE_ENAZ . ', en çok ' . SIFRE_ENCOK . ' karakter olmalı.');
    if ($yeni !== (string)($_POST['s2'] ?? '')) $don('Yeni şifre iki kez aynı yazılmalı.');
    if (!$eskiSorma && $yeni === $eski) $don('Yeni şifre mevcut şifreden farklı olmalı.');
    if (strcasecmp($yeni, $hesap['ad']) === 0) $don('Şifre kullanıcı adıyla aynı olamaz.');

    if ($hesap['ek']) {
        $ok = ek_hesap_kaydet($hesap['ad'], password_hash($yeni, PASSWORD_DEFAULT), $hesap['yetki'], $hesap['isim'] ?? '', false);
    } else {
        $ok = hesap_yaz($hesap['dosya'], $hesap['ad'], $yeni);
    }
    if (!$ok) $don('Şifre kaydedilemedi.');
    unset($_SESSION['sifre_deneme'], $_SESSION['ilk_sifre_dogrulandi']);
    session_regenerate_id(true);
    oturum_tazele();
    kalici_yenile();     // hesabın diğer cihazlardaki kalıcı girişleri düşer; bu cihaz açık kalır
    if ($zorunlu) {
        $_SESSION['ana_mesaj'] = 'Yeni şifreniz kaydedildi. Hoş geldiniz!';
        header('Location: ' . (profil_gerekli() ? 'profil.php' : './'));
        exit;
    }
    $don('Şifreniz değişti. Bundan sonra yeni şifrenizle giriş yapın.', true);
}

[$mesaj, $tamam] = $_SESSION['sifre_mesaj'] ?? ['', false];
unset($_SESSION['sifre_mesaj']);
$kutu = $mesaj === '' ? '' : ($tamam
    ? '<p class="callout" role="status">' . e($mesaj) . '</p>'
    : '<p class="giris-hata" role="alert">' . e($mesaj) . '</p>');
$zorunluNot = '';   // açıklama başlıkta var; ilk girişte ekran kısa kalsın
$yetkiAd = YETKI_ADLARI[$hesap['yetki'] ?? ''] ?? '';

sifre_sayfa($zorunluNot . ($tamam ? $kutu : '') . '
  <form class="giris" method="post" action="sifre.php">
    <input type="hidden" name="t" value="' . csrf() . '">
    <p class="sub">Hesap: <b>' . e($hesap['ad']) . '</b>' . (!empty($hesap['isim']) ? ' (' . e($hesap['isim']) . ')' : '') . ($yetkiAd ? ' · ' . e($yetkiAd) : '') . '</p>' . ($tamam ? '' : $kutu) . '
    <input type="text" name="k" value="' . e($hesap['ad']) . '" autocomplete="username" hidden readonly>
    ' . ($eskiSorma ? '' : '<label>' . ($zorunlu ? 'Size verilen başlangıç şifresi' : 'Mevcut şifre') . '<input name="m" type="password" autocomplete="current-password" required autofocus></label>') . '
    <label>Yeni şifre (en az ' . SIFRE_ENAZ . ' karakter)<input name="s" type="password" autocomplete="new-password" minlength="' . SIFRE_ENAZ . '" maxlength="' . SIFRE_ENCOK . '" required' . ($eskiSorma ? ' autofocus' : '') . '></label>
    <label>Yeni şifre (tekrar)<input name="s2" type="password" autocomplete="new-password" minlength="' . SIFRE_ENAZ . '" maxlength="' . SIFRE_ENCOK . '" required></label>
    <button type="submit" class="btn">' . ($zorunlu ? 'Yeni şifreyi kaydet ve devam et' : 'Şifreyi değiştir') . '</button>
  </form>', $zorunlu);
