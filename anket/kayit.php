<?php
// Hesap açma: ad soyad, e-posta, şifre, kurum, kurum türü, il, asistanlık başlangıcı, beyan ve aydınlatma onayı.
// Hesap e-posta doğrulanınca açılır. Kurumsal e-posta (saglik.gov.tr, .edu.tr) zorunlu değil; kullananın yanında işaret çıkar.
// Bot önlemi: görünmez alan ve formun 3 saniyeden kısa sürede gönderilmemesi.
require __DIR__ . '/ortak.php';
if (ben()) { header('Location: ./'); exit; }

$hata = []; $d = []; $genel = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $d = $_POST;
    $bot = trim((string)($_POST['web'] ?? '')) !== '' || time() - (int)($_SESSION['kayit_t'] ?? 0) < 3;
    [$hata, $t] = kayit_denetle($_POST);
    if (!$hata && !$bot) {
        $var = uye_eposta_ile($t['eposta']);
        if ($var && ($var['kaynak'] ?? '') === 'kayit' && empty($var['dogrulandi'])) {
            // Daha önce kaydolup doğrulamamış: bilgileri yenilenir, bağlantı yeniden gönderilir.
            uye_guncelle($var['id'], $t + ['hash' => password_hash($_POST['sifre'], PASSWORD_DEFAULT)]);
            $u = uye_al($var['id']);
        } elseif ($var) {
            $genel = 'Bu e-posta adresiyle açılmış bir hesap var. Giriş yapın ya da şifrenizi yenileyin.';
        } else {
            $u = uye_ekle($t + ['kaynak' => 'kayit', 'hash' => password_hash($_POST['sifre'], PASSWORD_DEFAULT), 'kayit' => time()]);
            if (!$u) $genel = 'Bu e-posta adresiyle açılmış bir hesap var. Giriş yapın ya da şifrenizi yenileyin.';
        }
        if (!$genel) {
            $g = dogrulama_gonder($u);
            sayfa('E-postanızı doğrulayın', '
<div class="giris">
  <div class="eyebrow">Son adım</div>
  <h1>E-postanızı doğrulayın</h1>
  ' . ($g === false ? kutu_hata('E-posta şu an gönderilemedi. Birkaç dakika sonra giriş sayfasından yeniden gönderebilirsiniz.') : '') . '
  <p class="sub"><b>' . e($u['eposta']) . '</b> adresine bir bağlantı gönderdik. Hesabınız bağlantıya tıklayınca açılır (' . DOGRULAMA_SAAT . ' saat geçerli). Gelmediyse istenmeyen klasörüne bakın.</p>
  <p class="sub"><a href="./">Giriş sayfası</a></p>
</div>');
        }
    } elseif ($bot && !$hata) {
        sleep(2);
        $genel = 'Form çok hızlı gönderildi; lütfen yeniden deneyin.';
    }
}
$_SESSION['kayit_t'] = time();

$alan = function ($ad) use ($hata) { return isset($hata[$ad]) ? '<small class="alan-hata">' . e($hata[$ad]) . '</small>' : ''; };
sayfa('Hesap aç', '
<form class="giris genis" method="post" action="kayit.php" autocomplete="on" novalidate>
  <div class="eyebrow">Aile hekimliği asistanları</div>
  <h1>Hesap aç</h1>
  <p class="sub">Türkiye\'deki aile hekimliği asistanlarına açıktır. Anket açmak da doldurmak da hesap ister.</p>
  ' . kutu_hata($genel ?: ($hata ? 'Formdaki işaretli alanları düzeltin.' : '')) . csrf_alan() . '
  <label class="gizli-alan" aria-hidden="true">Web sitesi<input name="web" type="text" tabindex="-1" autocomplete="off"></label>
  <label>Ad Soyad<input name="ad" type="text" maxlength="80" autocomplete="name" value="' . e($d['ad'] ?? '') . '" required>' . $alan('ad') . '</label>
  <label>E-posta<input name="eposta" type="email" maxlength="120" autocomplete="email" autocapitalize="none" value="' . e($d['eposta'] ?? '') . '" required>' . $alan('eposta')
  . '<small class="muted">Kurum adresi (saglik.gov.tr, edu.tr) kullanırsanız hesabınızda işaret görünür; zorunlu değildir.</small></label>
  <label>Şifre<input name="sifre" type="password" minlength="' . SIFRE_ENAZ . '" maxlength="' . SIFRE_ENCOK . '" autocomplete="new-password" required>' . $alan('sifre') . '</label>
  <label>Şifre (tekrar)<input name="sifre2" type="password" autocomplete="new-password" required></label>
  ' . profil_alanlari($d, $hata) . '
  <label class="onay"><input type="checkbox" name="beyan" value="1"' . (!empty($d['beyan']) ? ' checked' : '') . '> <span>Aile hekimliği asistanıyım (uzmanlık öğrencisi).' . $alan('beyan') . '</span></label>
  <label class="onay"><input type="checkbox" name="aydinlatma" value="1"' . (!empty($d['aydinlatma']) ? ' checked' : '') . '> <span><a href="aydinlatma.php" target="_blank" rel="noopener">Aydınlatma metnini</a> okudum.' . $alan('aydinlatma') . '</span></label>
  <button type="submit" class="btn">Hesap aç</button>
  <p class="sub" style="font-size:14px">Hesabınız var mı? <a href="./">Giriş yapın</a></p>
</form>');
