<?php
// Anket doldurma: doldur.php?a=<id>. Yalnızca hedef kitledeki, anketi daha önce doldurmamış asistanlar.
// Herkese açık (hesapsız) ankette giriş istenmez; tekrar doldurma tarayıcı çereziyle önlenir.
// Yanıt kimlik bilgisi olmadan kaydedilir; üye kaydına yalnızca "bu anketi doldurdu" işareti düşer.
require __DIR__ . '/ortak.php';
$a = anket_al((string)($_GET['a'] ?? ''));
$hesapsiz = $a && herkese_acik($a);
$u = $hesapsiz ? ben() : giris_sart();
$bulunamadi = function () { http_response_code(404); sayfa('Bulunamadı', '<p class="callout">Anket bulunamadı ya da yayında değil.</p><p><a href="./">Anketler</a></p>'); };
if (!$a || (($a['durum'] ?? '') !== 'yayinda' && ($a['durum'] ?? '') !== 'kapali' && !($u && anket_yetkili($u, $a)))) $bulunamadi();
$geri = '<p><a href="./">Anketler</a></p>';
$ust = '<div class="page-head"><div class="eyebrow"><a href="./">Anketler</a></div><h1>' . e($a['baslik']) . '</h1></div>';

if (($u && doldurdu_mu($u, $a['id'])) || ($hesapsiz && !davetli($a) && in_array($a['id'], cerez_doldu(), true))) sayfa($a['baslik'], $ust . '<p class="giris-tamam">Bu anketi doldurdunuz. Teşekkürler.</p>' . $geri);
if (!anket_acik($a)) sayfa($a['baslik'], $ust . '<p class="callout">Bu anket yanıt almıyor.</p>' . $geri);
$kod = (string)($_GET['d'] ?? '');
if (davetli($a)) {
    $dd = davet_durumu($a, $kod);
    if ($dd === 'yok') sayfa($a['baslik'], $ust . '<p class="callout">Bu anket kişiye özel bağlantıyla doldurulur. Size gönderilen bağlantıyı açın.</p>');
    if ($dd === 'kullanildi') sayfa($a['baslik'], $ust . '<p class="giris-tamam">Bu bağlantıyla anket doldurulmuş. Teşekkürler.</p>');
}
if (!$hesapsiz && ($neden = hedef_disi($u, $a))) sayfa($a['baslik'], $ust . '<p class="callout">' . e($neden) . '</p>' . $geri);

$hata = []; $d = []; $genel = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    // Hesapsız ankette basit bot koruması: görünmez alan dolu ya da form 3 saniyeden kısa sürede gönderildiyse sessizce kaydedilmez
    if ($hesapsiz && (trim((string)($_POST['web'] ?? '')) !== '' || time() - (int)($_SESSION['doldur_t'][$a['id']] ?? 0) < 3))
        sayfa($a['baslik'], $ust . '<p class="giris-tamam">Yanıtınız kaydedildi. Teşekkürler.</p>');
    [$hata, $y] = yanit_denetle($a, $_POST);
    $d = $_POST;
    if (!$hata) {
        if (!$y) $genel = 'En az bir soruyu yanıtlayın.';
        else {
            if (davetli($a) && !davet_kullan($a['id'], $kod)) sayfa($a['baslik'], $ust . '<p class="giris-tamam">Bu bağlantıyla anket doldurulmuş. Teşekkürler.</p>');
            $r = yanit_kaydet($u ? $u['id'] : null, $a, $y);
            if ($hesapsiz) cerez_doldu_ekle($a['id']);
            if (($r === true || $r === 'dolduruldu') && !$u) sayfa($a['baslik'], $ust . '<p class="giris-tamam">Yanıtınız kaydedildi. Teşekkürler.</p>');
            if ($r === true || $r === 'dolduruldu') { flas_ver('Yanıtınız kaydedildi. Teşekkürler.'); header('Location: ./'); exit; }
            sayfa($a['baslik'], $ust . '<p class="callout">Anket siz doldururken kapandı; yanıtınız kaydedilmedi.</p>' . $geri);
        }
    } else $genel = 'İşaretli soruları düzeltin.';
}

$_SESSION['doldur_t'][$a['id']] = time();
$s = uye_al($a['sahip'] ?? '');
sayfa($a['baslik'], $ust . '
<form class="giris genis anket-doldur" method="post" action="doldur.php?a=' . e($a['id']) . (davetli($a) ? '&amp;d=' . e($kod) : '') . '">
  <p class="sub">' . e($s ? $s['ad'] . ' · ' . $s['kurum'] : '') . (($a['bitis'] ?? '') !== '' ? ' · son gün ' . e(tarih_tr($a['bitis'])) : '') . '</p>
  ' . ($a['aciklama'] !== '' ? '<p>' . nl2br(e($a['aciklama'])) . '</p>' : '') . '
  <p class="sub" style="font-size:14px">Yanıtlarınız adınızla ilişkilendirilmeden kaydedilir; anketi açan kişi kimin ne yanıt verdiğini göremez. <span class="zorunlu">*</span> zorunlu soru.</p>
  ' . kutu_hata($genel) . csrf_alan() . ($hesapsiz ? '<label class="gizli-alan" aria-hidden="true">Web sitesi<input name="web" type="text" tabindex="-1" autocomplete="off"></label>' : '') . soru_alanlari($a, $d, $hata) . '
  <button type="submit" class="btn">Gönder</button>
  <p class="sub" style="font-size:14px">Gönderdikten sonra yanıtlar değiştirilemez.</p>
</form>');
