<?php
// Şifremi unuttum: e-postaya yenileme bağlantısı gider (sifre.php?u=..&k=..), bağlantıdan yeni şifre belirlenir.
// Hesabın var olup olmadığı yanıttan anlaşılmaz. Kanuni EAH hesaplarının şifresi Eğitim bölümünden değişir.
require __DIR__ . '/ortak.php';

$id = (string)($_GET['u'] ?? $_POST['u'] ?? '');
$k = (string)($_GET['k'] ?? $_POST['k'] ?? '');

if ($id !== '' || $k !== '') {
    $u = preg_match('/^[a-f0-9]{12}$/', $id) ? uye_al($id) : null;
    if (!$u || !belirtec_dogru($u, 'sifirla', $k)) sayfa('Bağlantı geçersiz', '
<div class="giris"><h1>Bağlantı geçersiz</h1>
<p class="sub">Bağlantının süresi dolmuş ya da kullanılmış. Yeniden şifre yenileme isteyebilirsiniz.</p>
<p class="sub"><a href="sifre.php">Şifremi unuttum</a> · <a href="./">Giriş</a></p></div>');
    $hata = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_dogrula();
        $hata = sifre_denetle($_POST['sifre'] ?? '', $_POST['sifre2'] ?? '', $u['eposta']);
        if (!$hata) {
            // Bağlantıya tıklamak e-postanın sahibi olduğunu da gösterir: doğrulanmamış hesap da açılır.
            $u = uye_guncelle($u['id'], ['hash' => password_hash($_POST['sifre'], PASSWORD_DEFAULT), 'sifirla_ozet' => null,
                'sifirla_son' => null, 'hata' => null, 'kilit' => null] + (empty($u['dogrulandi']) ? ['dogrulandi' => time()] : []));
            oturum_ac($u);
            header('Location: ./');
            exit;
        }
    }
    sayfa('Yeni şifre', '
<form class="giris" method="post" action="sifre.php">
  <h1>Yeni şifre</h1>' . kutu_hata($hata) . csrf_alan() . '
  <input type="hidden" name="u" value="' . e($u['id']) . '"><input type="hidden" name="k" value="' . e($k) . '">
  <input type="text" name="kullanici" value="' . e($u['eposta']) . '" autocomplete="username" hidden>
  <label>Yeni şifre<input name="sifre" type="password" minlength="' . SIFRE_ENAZ . '" maxlength="' . SIFRE_ENCOK . '" autocomplete="new-password" required autofocus></label>
  <label>Yeni şifre (tekrar)<input name="sifre2" type="password" autocomplete="new-password" required></label>
  <button type="submit" class="btn">Kaydet</button>
</form>');
}

$tamam = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $u = uye_eposta_ile($_POST['eposta'] ?? '');
    if ($u && ($u['kaynak'] ?? '') === 'kayit') sifirlama_gonder($u);
    else sleep(1);
    $tamam = true;
}
sayfa('Şifremi unuttum', '
<form class="giris" method="post" action="sifre.php">
  <h1>Şifremi unuttum</h1>
  ' . ($tamam ? kutu_tamam('Bu adresle bir hesap varsa yenileme bağlantısı gönderildi (' . SIFIRLA_SAAT . ' saat geçerli).') : '') . csrf_alan() . '
  <p class="sub">Hesabınızın e-posta adresini yazın; yeni şifre belirleme bağlantısı gönderelim.</p>
  <label>E-posta<input name="eposta" type="email" autocomplete="email" autocapitalize="none" required autofocus></label>
  <button type="submit" class="btn">Bağlantı gönder</button>
  <p class="sub" style="font-size:14px">Kanuni EAH hesabıyla giriyorsanız şifreniz Eğitim bölümünden değişir. <a href="./">Giriş</a></p>
</form>');
