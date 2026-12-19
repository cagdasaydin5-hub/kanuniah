<?php
// Anket doldurma: doldur.php?a=<id>. Yalnızca hedef kitledeki, anketi daha önce doldurmamış asistanlar.
// Yanıt kimlik bilgisi olmadan kaydedilir; üye kaydına yalnızca "bu anketi doldurdu" işareti düşer.
require __DIR__ . '/ortak.php';
$u = giris_sart();
$a = anket_al((string)($_GET['a'] ?? ''));
$bulunamadi = function () { http_response_code(404); sayfa('Bulunamadı', '<p class="callout">Anket bulunamadı ya da yayında değil.</p><p><a href="./">Anketler</a></p>'); };
if (!$a || (($a['durum'] ?? '') !== 'yayinda' && ($a['durum'] ?? '') !== 'kapali' && !anket_yetkili($u, $a))) $bulunamadi();
$geri = '<p><a href="./">Anketler</a></p>';
$ust = '<div class="page-head"><div class="eyebrow"><a href="./">Anketler</a></div><h1>' . e($a['baslik']) . '</h1></div>';

if (doldurdu_mu($u, $a['id'])) sayfa($a['baslik'], $ust . '<p class="giris-tamam">Bu anketi doldurdunuz. Teşekkürler.</p>' . $geri);
if (!anket_acik($a)) sayfa($a['baslik'], $ust . '<p class="callout">Bu anket yanıt almıyor.</p>' . $geri);
if ($neden = hedef_disi($u, $a)) sayfa($a['baslik'], $ust . '<p class="callout">' . e($neden) . '</p>' . $geri);

$hata = []; $d = []; $genel = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    [$hata, $y] = yanit_denetle($a, $_POST);
    $d = $_POST;
    if (!$hata) {
        if (!$y) $genel = 'En az bir soruyu yanıtlayın.';
        else {
            $r = yanit_kaydet($u['id'], $a, $y);
            if ($r === true || $r === 'dolduruldu') { flas_ver('Yanıtınız kaydedildi. Teşekkürler.'); header('Location: ./'); exit; }
            sayfa($a['baslik'], $ust . '<p class="callout">Anket siz doldururken kapandı; yanıtınız kaydedilmedi.</p>' . $geri);
        }
    } else $genel = 'İşaretli soruları düzeltin.';
}

$s = uye_al($a['sahip'] ?? '');
sayfa($a['baslik'], $ust . '
<form class="giris genis anket-doldur" method="post" action="doldur.php?a=' . e($a['id']) . '">
  <p class="sub">' . e($s ? $s['ad'] . ' · ' . $s['kurum'] : '') . (($a['bitis'] ?? '') !== '' ? ' · son gün ' . e(tarih_tr($a['bitis'])) : '') . '</p>
  ' . ($a['aciklama'] !== '' ? '<p>' . nl2br(e($a['aciklama'])) . '</p>' : '') . '
  <p class="sub" style="font-size:14px">Yanıtlarınız adınızla ilişkilendirilmeden kaydedilir; anketi açan kişi kimin ne yanıt verdiğini göremez. <span class="zorunlu">*</span> zorunlu soru.</p>
  ' . kutu_hata($genel) . csrf_alan() . soru_alanlari($a, $d, $hata) . '
  <button type="submit" class="btn">Gönder</button>
  <p class="sub" style="font-size:14px">Gönderdikten sonra yanıtlar değiştirilemez.</p>
</form>');
