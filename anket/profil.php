<?php
// Profil: kurum, kurum türü, il, asistanlık başlangıcı. Kanuni hesabının ilk girişinde ve eksik profilde buraya gelinir.
// Bu bilgiler ileride anketlerin uygun kişilere gösterilmesinde (yıl, kurum türü, il) kullanılacak.
require __DIR__ . '/ortak.php';
$u = giris_sart(true);
$baslangic = !asistan_degil($u);
$hata = []; $d = $u; $tamam = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    [$hata, $t] = profil_denetle($_POST, $baslangic);
    $d = $_POST + $u;
    if (!$hata) {
        $ilk = profil_eksik($u);
        $u = uye_guncelle($u['id'], $t);
        if ($ilk) { header('Location: ' . donus_al()); exit; }
        $tamam = 'Kaydedildi.'; $d = $u;
    }
}
$ust = profil_eksik($u)
    ? '<div class="eyebrow">Bir adım kaldı</div><h1>Profiliniz</h1><p class="sub">Anketlerin size uygun olanlarını gösterebilmek için kurumunuzu ve asistanlığa başladığınız ayı girin.</p>'
    : '<div class="eyebrow"><a href="./">Anketler</a></div><h1>Profil</h1>';
sayfa('Profil', '
<form class="giris genis" method="post" action="profil.php">
  ' . $ust . kutu_hata($hata ? 'Formdaki işaretli alanları düzeltin.' : '') . kutu_tamam($tamam) . csrf_alan() . '
  <p class="sub"><b>' . e($u['ad']) . '</b>' . (($u['eposta'] ?? '') !== '' ? ' · ' . e($u['eposta']) : '') . '</p>
  ' . profil_alanlari($d, $hata, $baslangic) . '
  <button type="submit" class="btn">Kaydet</button>
  <p class="sub" style="font-size:14px"><a href="./">Anketler</a> · <a href="./?cikis=1">Çıkış</a></p>
</form>');
