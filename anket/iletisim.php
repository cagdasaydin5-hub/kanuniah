<?php
// Mesaj kutusu (üye tarafı): giriş yapmış üye site yöneticisine yazar, yanıtları burada görür.
// Giriş yoksa girişe gidilir, girişten sonra buraya dönülür. Profil tamamlanmış olması gerekmez.
require __DIR__ . '/ortak.php';
$u = giris_sart(true);
if (iletisim_yonetici($u)) { header('Location: gelen.php'); exit; }

$hata = ''; $m = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    [$hata, $m] = iletisim_denetle($_POST['mesaj'] ?? '');
    if ($hata === '') {
        $r = iletisim_ekle($u['id'], 'u', $m);
        if ($r === true) { iletisim_bildir($u['id'], 'u', $m); $_SESSION['iletisim_tamam'] = 1; header('Location: iletisim.php'); exit; }
        $hata = ['sik' => 'Biraz bekleyip yeniden gönderin.',
                 'bekleyen' => 'Yanıt gelmeden en fazla ' . ILETISIM_BEKLEYEN_ENCOK . ' mesaj gönderebilirsiniz; yöneticinin yanıtını bekleyin.',
                 'gunluk' => 'Bugünlük mesaj sınırına ulaştınız; yarın yeniden deneyin.'][$r] ?? 'Mesaj gönderilemedi.';
    }
}
$tamam = !empty($_SESSION['iletisim_tamam']); unset($_SESSION['iletisim_tamam']);

$k = iletisim_konu($u['id']);
if ($k) iletisim_oku($u['id'], 'u');   // sayfa açılınca yanıtlar okunmuş sayılır
sayfa('Mesaj kutusu', '
<div class="page-head"><div class="eyebrow">İletişim</div><h1>Mesaj kutusu</h1>
<p class="lede">Site yöneticisine yazın; yanıtı burada görürsünüz. Yeni yanıt gelince menüde "Mesajlar" yanında işaret çıkar.</p></div>
<div class="yazisma">' . ($k ? iletisim_goster($k, $u['ad'], false) : '<p class="callout">Henüz mesaj yok. Soru, düzeltme önerisi ya da iş birliği için yazabilirsiniz.</p>') . '</div>
<form class="giris genis" method="post" action="iletisim.php">
  ' . ($tamam ? kutu_tamam('Mesajınız iletildi.') : '') . kutu_hata($hata) . csrf_alan() . '
  <label>Mesajınız<textarea name="mesaj" rows="6" maxlength="' . ILETISIM_ENCOK . '" required>' . e($m) . '</textarea></label>
  <button type="submit" class="btn">Gönder</button>
  <p class="sub" style="font-size:14px">Lütfen hasta bilgisi yazmayın. Mesajlarınızı yalnızca siz ve site yöneticisi görür. Ayrıntı: <a href="aydinlatma.php">aydınlatma metni</a>.</p>
</form>');
