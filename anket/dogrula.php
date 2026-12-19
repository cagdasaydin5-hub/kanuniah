<?php
// E-posta doğrulama bağlantısı: dogrula.php?u=<üye>&k=<belirteç>. Doğruysa hesap açılır ve oturum başlar.
require __DIR__ . '/ortak.php';

$id = (string)($_GET['u'] ?? '');
$u = preg_match('/^[a-f0-9]{12}$/', $id) ? uye_al($id) : null;
if ($u && !empty($u['dogrulandi'])) { header('Location: ./'); exit; }
if ($u && belirtec_dogru($u, 'dogrula', $_GET['k'] ?? '')) {
    $u = uye_guncelle($id, ['dogrulandi' => time(), 'dogrula_ozet' => null, 'dogrula_son' => null]);
    oturum_ac($u);
    header('Location: ' . (profil_eksik($u) ? 'profil.php' : donus_al()));
    exit;
}
sayfa('Bağlantı geçersiz', '
<div class="giris">
  <h1>Bağlantı geçersiz</h1>
  <p class="sub">Bağlantının süresi dolmuş ya da daha yeni bir bağlantı gönderilmiş olabilir. Giriş sayfasından e-posta ve şifrenizle girmeyi deneyin; hesabınız doğrulanmamışsa oradan yeni bağlantı isteyebilirsiniz.</p>
  <p class="sub"><a href="./">Giriş sayfası</a></p>
</div>');
