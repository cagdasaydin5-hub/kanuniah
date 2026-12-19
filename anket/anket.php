<?php
// Anket sayfası (sahibi ve site yöneticisi): bilgiler, soruların önizlemesi ve duruma göre işlemler.
// Sahibi: düzenle, onaydan geri çek, kapat, yeniden aç, sil. Site yöneticisi: onayla, düzeltme iste (notla), kapat, sil.
// Diğer üyeler doldurma sayfasına yönlendirilir.
require __DIR__ . '/ortak.php';
$u = giris_sart();
$a = anket_al((string)($_GET['a'] ?? ''));
if ($a && !anket_yetkili($u, $a)) { header('Location: doldur.php?a=' . $a['id']); exit; }
if (!$a) { http_response_code(404); sayfa('Bulunamadı', '<p class="callout">Anket bulunamadı.</p><p><a href="./">Anketler</a></p>'); }

$sahip = anket_sahibi($u, $a);
$yonetici = site_yoneticisi($u);
$hata = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = (string)($_POST['islem'] ?? '');
    $durum = $a['durum'];
    $git = 'anket.php?a=' . $a['id'];
    if ($islem === 'sil' && ($sahip || $yonetici)) {
        if (empty($_POST['eminim'])) $hata = 'Silmek için kutuyu işaretleyin.';
        else {
            if (!$sahip) anket_bildir($a, 'Anketiniz kaldırıldı', "\"{$a['baslik']}\" başlıklı anketiniz site yöneticisi tarafından kaldırıldı.");
            anket_sil($a['id']); flas_ver('Anket ve yanıtları silindi.'); header('Location: ./'); exit;
        }
    } elseif ($islem === 'davet_uret' && $sahip && davetli($a) && $durum !== 'kapali') {
        $yeni = davet_uret($a['id'], (int)($_POST['sayi'] ?? 0));
        flas_ver($yeni ? count($yeni) . ' yeni bağlantı üretildi.' : 'En çok ' . DAVET_ENCOK . ' bağlantı üretilebilir.');
        $git .= '#paylas';
    } elseif ($islem === 'geri_cek' && $sahip && $durum === 'onayda') {
        anket_guncelle($a['id'], ['durum' => 'taslak']); flas_ver('Anket onay sırasından çekildi.');
    } elseif ($islem === 'kapat' && ($sahip || $yonetici) && $durum === 'yayinda') {
        anket_guncelle($a['id'], ['durum' => 'kapali', 'kapanis' => time()]); flas_ver('Anket kapatıldı; yeni yanıt alınmaz.');
    } elseif ($islem === 'ac' && $sahip && $durum === 'kapali') {
        if (anket_suresi_doldu($a)) $hata = 'Son gün geçmiş; anket yeniden açılamaz.';
        else { anket_guncelle($a['id'], ['durum' => 'yayinda', 'kapanis' => null]); flas_ver('Anket yeniden açıldı.'); }
    } elseif ($islem === 'onayla' && $yonetici && $durum === 'onayda') {
        anket_guncelle($a['id'], ['durum' => 'yayinda', 'yayin' => time(), 'onaylayan' => $u['id'], 'ret_neden' => null]);
        anket_bildir($a, 'Anketiniz yayında', "\"{$a['baslik']}\" başlıklı anketiniz onaylandı ve hedef kitlenize açıldı.");
        flas_ver('Anket onaylandı ve yayına çıktı.'); $git = './';
    } elseif ($islem === 'reddet' && $yonetici && $durum === 'onayda') {
        $neden = trim(mb_substr(str_replace("\r", '', (string)($_POST['neden'] ?? '')), 0, 1000));
        if (mb_strlen($neden) < 5) $hata = 'Anket sahibine neyi düzeltmesi gerektiğini yazın.';
        else {
            anket_guncelle($a['id'], ['durum' => 'reddedildi', 'ret_neden' => $neden]);
            anket_bildir($a, 'Anketiniz için düzeltme istendi', "\"{$a['baslik']}\" başlıklı anketiniz için site yöneticisinin notu:\n\n$neden\n\nAnketi düzenleyip yeniden onaya gönderebilirsiniz.");
            flas_ver('Anket sahibine düzeltme notu gönderildi.'); $git = './';
        }
    }
    if ($hata === '') { header('Location: ' . $git); exit; }
    $a = anket_al($a['id']);
}

$durum = $a['durum'];
$s = uye_al($a['sahip'] ?? '');
$islemler = '';
$dugme = function ($islem, $yazi, $sinif = 'chip') { return '<button type="submit" name="islem" value="' . $islem . '" class="' . $sinif . '">' . $yazi . '</button>'; };
if ($sahip && in_array($durum, ['taslak', 'reddedildi', 'onayda'], true)) $islemler .= '<a class="chip" href="olustur.php?a=' . e($a['id']) . '">Düzenle</a> ';
if ($sahip && $durum === 'onayda') $islemler .= $dugme('geri_cek', 'Onaydan geri çek') . ' ';
if (($sahip || $yonetici) && $durum === 'yayinda') $islemler .= $dugme('kapat', 'Anketi kapat') . ' ';
if ($sahip && $durum === 'kapali' && !anket_suresi_doldu($a)) $islemler .= $dugme('ac', 'Yeniden aç') . ' ';
if (in_array($durum, ['yayinda', 'kapali'], true)) $islemler .= '<a class="chip" href="sonuc.php?a=' . e($a['id']) . '">Sonuçlar</a> ';

// Kişiye özel bağlantıları CSV olarak indir (yalnızca sahibi)
if ($sahip && davetli($a) && isset($_GET['davetler'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="anket-baglantilari-' . $a['id'] . '.csv"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBFBağlantı;Durum\r\n";
    foreach ($a['davetler'] ?? [] as $k => $v) echo davet_adresi($a, $k) . ';' . ($v ? 'Kullanıldı' : 'Kullanılmadı') . "\r\n";
    exit;
}
// Paylaşma: yayındaki anketin doğrudan bağlantısı (giriş yapmamış kişi girişten sonra ankete gelir)
$paylas = '';
if ($sahip && davetli($a) && $durum !== 'kapali') {
    $dv = $a['davetler'] ?? [];
    $bos = array_keys(array_filter($dv, function ($v) { return !$v; }));
    $paylas = '<div class="paylas" id="paylas"><h2>Kişiye özel bağlantılar</h2>'
        . '<p class="sub">Her bağlantı bir kez çalışır; her kişiye ayrı bağlantı gönderin. Toplam ' . count($dv) . ', kullanılan ' . (count($dv) - count($bos)) . '.'
        . ($durum !== 'yayinda' ? ' Bağlantılar anket yayına çıkınca çalışır.' : '') . '</p>'
        . '<form method="post" class="paylas-satir" action="anket.php?a=' . e($a['id']) . '">' . csrf_alan()
        . '<input type="number" name="sayi" min="1" max="500" value="20" style="flex:0 0 100px" aria-label="Bağlantı sayısı">'
        . '<button type="submit" name="islem" value="davet_uret" class="chip">Bağlantı üret</button>'
        . ($dv ? '<a class="chip" href="anket.php?a=' . e($a['id']) . '&amp;davetler=1">CSV indir</a>' : '') . '</form>'
        . ($bos ? '<label class="sub" style="display:grid;gap:4px;margin-top:10px">Kullanılmamış bağlantılar (' . count($bos) . ')'
            . '<textarea id="paylas-adres" rows="6" readonly>' . e(implode("\n", array_map(function ($k) use ($a) { return davet_adresi($a, $k); }, $bos))) . '</textarea></label>'
            . '<p class="chips"><button type="button" class="chip" id="paylas-kopyala">Hepsini kopyala</button></p>' : '')
        . '</div>' . ($bos ? '<script>(function(){var i=document.getElementById("paylas-adres"),b=document.getElementById("paylas-kopyala");'
        . 'b.addEventListener("click",function(){var y=function(){b.textContent="Kopyalandı";setTimeout(function(){b.textContent="Hepsini kopyala";},2000);};'
        . 'if(navigator.clipboard){navigator.clipboard.writeText(i.value).then(y,function(){i.select();document.execCommand("copy");y();});}else{i.select();document.execCommand("copy");y();}});})();</script>' : '');
} elseif ($durum === 'yayinda' && !anket_suresi_doldu($a) && !davetli($a)) {
    $adres = anket_paylas_adresi($a);
    $paylas = '<div class="paylas"><h2>Paylaş</h2><p class="sub">' . (herkese_acik($a) ? 'Bu bağlantıyı açan herkes hesap açmadan doldurabilir.' : 'Bu bağlantıyı asistanlara gönderin. Açan kişi giriş yapınca (hesabı yoksa açınca) doğrudan ankete gelir; anketi yalnızca hedef kitlesindekiler doldurabilir.') . '</p>'
        . '<div class="paylas-satir"><input type="text" id="paylas-adres" value="' . e($adres) . '" readonly aria-label="Anket bağlantısı">'
        . '<button type="button" class="chip" id="paylas-kopyala">Kopyala</button>'
        . '<a class="chip" href="https://wa.me/?text=' . rawurlencode($a['baslik'] . ' ' . $adres) . '" target="_blank" rel="noopener noreferrer">WhatsApp</a></div></div>'
        . '<script>(function(){var i=document.getElementById("paylas-adres"),b=document.getElementById("paylas-kopyala");'
        . 'i.addEventListener("focus",function(){i.select();});'
        . 'b.addEventListener("click",function(){var y=function(){b.textContent="Kopyalandı";setTimeout(function(){b.textContent="Kopyala";},2000);};'
        . 'if(navigator.clipboard){navigator.clipboard.writeText(i.value).then(y,function(){i.select();document.execCommand("copy");y();});}else{i.select();document.execCommand("copy");y();}});})();</script>';
}
$onay = '';
if ($yonetici && $durum === 'onayda')
    $onay = '<form method="post" class="giris genis onay-kutu" action="anket.php?a=' . e($a['id']) . '">' . csrf_alan()
        . '<h2>Onay</h2><p class="sub">Uygunsa yayına alın; değilse sahibine neyi düzeltmesi gerektiğini yazın (e-postayla gider).</p>'
        . $dugme('onayla', 'Onayla ve yayınla', 'btn')
        . '<label>Düzeltme notu<textarea name="neden" rows="3" maxlength="1000"></textarea></label>'
        . $dugme('reddet', 'Düzeltme iste') . '</form>';

$bilgi = '<dl class="anket-bilgi">'
    . '<dt>Durum</dt><dd>' . e(durum_etiketi($a)) . '</dd>'
    . '<dt>Açan</dt><dd>' . e($s ? $s['ad'] . ' · ' . $s['kurum'] . ' · ' . $s['il'] : '—') . '</dd>'
    . '<dt>Hedef kitle</dt><dd>' . e(hedef_ozet($a)) . '</dd>'
    . '<dt>Son gün</dt><dd>' . (($a['bitis'] ?? '') !== '' ? e(tarih_tr($a['bitis'])) : 'Yok') . '</dd>'
    . '<dt>Yanıt</dt><dd>' . (int)($a['yanit'] ?? 0) . '</dd></dl>';

sayfa($a['baslik'], '
<div class="page-head"><div class="eyebrow"><a href="./">Anketler</a></div><h1>' . e($a['baslik']) . '</h1></div>
' . kutu_hata($hata) . kutu_tamam(flas_al())
    . ($durum === 'reddedildi' && !empty($a['ret_neden']) ? '<p class="callout"><b>Yöneticinin notu:</b> ' . nl2br(e($a['ret_neden'])) . '</p>' : '')
    . $bilgi
    . ($islemler !== '' ? '<form method="post" class="chips" action="anket.php?a=' . e($a['id']) . '">' . csrf_alan() . $islemler . '</form>' : '')
    . $onay . $paylas . '
<h2>Önizleme</h2>
<div class="giris genis anket-doldur onizleme">'
    . ($a['aciklama'] !== '' ? '<p class="sub">' . nl2br(e($a['aciklama'])) . '</p>' : '')
    . soru_alanlari($a, [], [], true) . '</div>
<details class="sil"><summary>Anketi sil</summary>
<form method="post" class="giris genis" action="anket.php?a=' . e($a['id']) . '">' . csrf_alan() . '
<p class="sub">Anket ve gelen bütün yanıtlar kalıcı olarak silinir.</p>
<label class="onay"><input type="checkbox" name="eminim" value="1"> Eminim, silinsin</label>
' . $dugme('sil', 'Sil') . '</form></details>');
