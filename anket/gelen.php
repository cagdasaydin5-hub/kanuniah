<?php
// Gelen kutusu (yönetici tarafı): üyelerin mesajları; yanıt buradan yazılır. Yalnızca site yöneticileri.
require __DIR__ . '/ortak.php';
$u = giris_sart(true);
if (!iletisim_yonetici($u)) { http_response_code(403); sayfa('Gelen kutusu', '<p class="callout">Bu sayfa yalnızca site yöneticileri içindir.</p><p><a href="./">Anketler</a></p>'); }

$uid = (string)($_GET['u'] ?? $_POST['u'] ?? '');
if ($uid !== '' && !preg_match('/^[a-f0-9]{12}$|^k-[a-f0-9]{12}$/', $uid)) $uid = '';
$hata = ''; $m = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = (string)($_POST['islem'] ?? '');
    if ($islem === 'hepsi') { iletisim_hepsi_okundu(); header('Location: gelen.php'); exit; }
    if ($uid !== '' && iletisim_konu($uid)) {
        if ($islem === 'yanit') {
            [$hata, $m] = iletisim_denetle($_POST['mesaj'] ?? '');
            if ($hata === '' && iletisim_ekle($uid, 'y', $m) === true) { iletisim_bildir($uid, 'y', $m); header('Location: gelen.php?u=' . $uid); exit; }
            if ($hata === '') $hata = 'Yanıt kaydedilemedi.';
        } elseif ($islem === 'okunmadi') { iletisim_oku($uid, 'y', false); header('Location: gelen.php'); exit; }
        elseif ($islem === 'sil') { iletisim_sil($uid); header('Location: gelen.php'); exit; }
    }
}

$kisi = function ($id) { $x = uye_al($id); return $x ? $x : ['ad' => 'Silinmiş hesap', 'kurum' => '', 'kaynak' => '']; };
$etiket = function ($x) { return e($x['ad']) . ($x['kurum'] !== '' ? ' · ' . e($x['kurum']) : '') . (($x['kaynak'] ?? '') === 'kanuni' ? ' · Kanuni EAH hesabı' : ' · anket hesabı'); };

if ($uid !== '' && ($k = iletisim_konu($uid))) {
    $x = $kisi($uid);
    iletisim_oku($uid, 'y');
    sayfa('Gelen kutusu', '
<div class="page-head"><div class="eyebrow"><a href="gelen.php">Gelen kutusu</a></div><h1>' . e($x['ad']) . '</h1>
<p class="lede">' . $etiket($x) . '</p></div>
<div class="yazisma">' . iletisim_goster($k, $x['ad'], true) . '</div>
<form class="giris genis" method="post" action="gelen.php?u=' . e($uid) . '">
  ' . kutu_hata($hata) . csrf_alan() . '<input type="hidden" name="islem" value="yanit">
  <label>Yanıtınız<textarea name="mesaj" rows="5" maxlength="' . ILETISIM_ENCOK . '" required>' . e($m) . '</textarea></label>
  <button type="submit" class="btn">Yanıtla</button>
</form>
<div class="chips">
  <form method="post" action="gelen.php?u=' . e($uid) . '" style="display:inline">' . csrf_alan() . '<input type="hidden" name="islem" value="okunmadi"><button class="chip" type="submit">Okunmadı yap</button></form>
  <form method="post" action="gelen.php?u=' . e($uid) . '" style="display:inline">' . csrf_alan() . '<input type="hidden" name="islem" value="sil"><button class="chip" type="submit" onclick="return confirm(\'Bu yazışma kalıcı olarak silinsin mi?\')">Yazışmayı sil</button></form>
</div>');
}

$liste = iletisim_konulari();
$okunmamis = 0; foreach ($liste as $k) if (empty($k['y_oku'])) $okunmamis++;
$h = '<div class="page-head"><div class="eyebrow"><a href="./">Anketler</a></div><h1>Gelen kutusu</h1>
<p class="lede">' . count($liste) . ' yazışma, ' . $okunmamis . ' okunmamış.</p></div>';
if ($okunmamis) $h .= '<form method="post" action="gelen.php">' . csrf_alan() . '<input type="hidden" name="islem" value="hepsi"><button class="chip" type="submit">Hepsini okundu işaretle</button></form>';
if (!$liste) $h .= '<p class="callout">Henüz mesaj yok.</p>';
foreach ($liste as $k) {
    $x = $kisi($k['uye']); $son = end($k['ileti']);
    $h .= '<a class="gelen-mesaj' . (empty($k['y_oku']) ? ' yeni' : '') . '" href="gelen.php?u=' . e($k['uye']) . '">'
        . '<p class="sub">' . (empty($k['y_oku']) ? '<span class="rozet">Yeni</span> ' : '') . $etiket($x) . ' · ' . e(date('d.m.Y H:i', (int)$k['son'])) . '</p>'
        . '<p>' . e(($son['k'] === 'y' ? 'Siz: ' : '') . mb_substr(preg_replace('/\s+/u', ' ', $son['m']), 0, 140, 'UTF-8')) . '</p></a>';
}
sayfa('Gelen kutusu', $h);
