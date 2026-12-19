<?php
// Anket açma ve düzenleme. olustur.php → yeni anket; olustur.php?a=<id> → kendi anketini düzenleme (yayına çıkmadan önce).
// "Onaya gönder" anketi site yöneticisinin onay sırasına koyar; site yöneticisinin kendi anketi doğrudan yayına çıkar.
// Sorular olustur.js ile tarayıcıda düzenlenir ve gizli alanda JSON olarak gelir; denetim sunucuda anket_denetle ile yapılır.
require __DIR__ . '/ortak.php';
$u = giris_sart();

$a = null;
if (isset($_GET['a'])) {
    $a = anket_al((string)$_GET['a']);
    if (!anket_sahibi($u, $a)) { http_response_code(404); sayfa('Bulunamadı', '<p class="callout">Anket bulunamadı.</p><p><a href="./">Anketler</a></p>'); }
    if (!in_array($a['durum'], ['taslak', 'reddedildi', 'onayda'], true)) { header('Location: anket.php?a=' . $a['id']); exit; }
}
$yonetici = site_yoneticisi($u);

$hata = []; $d = $a ?? ['baslik' => '', 'aciklama' => '', 'hedef' => [], 'bitis' => '', 'sorular' => []];
$aktarim = ''; $aktarim_hata = ''; $gf_adres = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'google' && !$a) {
    // Google Form'daki soruları forma doldurur; kaydetmez, kişi gözden geçirip kaydeder.
    csrf_dogrula();
    $gf_adres = trim((string)($_POST['gf'] ?? ''));
    [$html, $aktarim_hata] = google_form_getir($gf_adres);
    if ($html !== null) {
        [$g, $atlanan] = google_form_coz($html);
        if ($g === null) $aktarim_hata = $atlanan;
        else {
            $d = $g + ['hedef' => [], 'bitis' => ''];
            $aktarim = count($g['sorular']) . ' soru aktarıldı. Gözden geçirip kaydedin.'
                . ($atlanan ? ' Karşılığı olmadığı için atlanan sorular (tablo, dosya yükleme vb.): ' . implode('; ', array_slice($atlanan, 0, 8)) . '.' : '');
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    [$hata, $t] = anket_denetle($_POST);
    $d = $t;
    $gonder = ($_POST['islem'] ?? '') === 'gonder';
    if (!$hata) {
        $durum = $gonder ? ($yonetici ? 'yayinda' : 'onayda') : 'taslak';
        $t += ['durum' => $durum, 'guncelleme' => time(), 'ret_neden' => null];
        if ($gonder) $t['gonderim'] = time();
        if ($durum === 'yayinda') $t += ['yayin' => time(), 'onaylayan' => $u['id']];
        if ($a) $a = anket_guncelle($a['id'], $t);
        else $a = anket_ekle($t + ['sahip' => $u['id'], 'olusturma' => time(), 'yanit' => 0]);
        flas_ver($durum === 'yayinda' ? 'Anket yayına çıktı.' : ($durum === 'onayda' ? 'Anket onaya gönderildi. Onaylanınca e-postayla haber verilir.' : 'Taslak kaydedildi.'));
        header('Location: anket.php?a=' . $a['id']); exit;
    }
}

$hd = $d['hedef'] ?? [];
$kutular = function ($ad, $liste, $secili, $anahtar = false) {
    $h = '';
    foreach ($liste as $k => $x) {
        $deger = $anahtar ? $k : $x;
        $h .= '<label class="onay"><input type="checkbox" name="' . $ad . '[]" value="' . e($deger) . '"'
            . (in_array($deger, $secili, true) ? ' checked' : '') . '> ' . e($x) . '</label>';
    }
    return $h;
};
$alan = function ($ad) use ($hata) { return isset($hata[$ad]) ? '<small class="alan-hata">' . e($hata[$ad]) . '</small>' : ''; };
$iller_secili = $hd['iller'] ?? [];
// Yeni ankette hiçbir erişim seçeneği önceden işaretli gelmez (hedef kitle bölümü yalnızca "hesabı olan asistanlar" seçilince açılır).
$erisim = $d['erisim'] ?? ($a ? 'uye' : '');

// Google Form aktarma alanı ana formun içinde durur ama ayrı forma (gf-form) gönderir.
$google = $a ? '' : '
  <fieldset class="gf-aktar"><legend>Google Form\'dan aktar <small class="muted">isteğe bağlı</small></legend>
    <p class="sub" style="font-size:14px">Herkese açık bir Google Form bağlantısı yapıştırın; sorular bu forma gelir, kaydetmeden önce düzenlersiniz. Yanıtlar aktarılmaz.</p>
    ' . kutu_hata($aktarim_hata) . kutu_tamam($aktarim) . '
    <input name="gf" type="url" form="gf-form" placeholder="https://forms.gle/..." value="' . e($gf_adres) . '" aria-label="Google Form bağlantısı">
    <div class="chips"><button type="submit" form="gf-form" name="islem" value="google" class="chip">Soruları getir</button></div>
  </fieldset>';
$gf_form = $a ? '' : '<form id="gf-form" method="post" action="olustur.php">' . csrf_alan() . '</form>';

sayfa($a ? 'Anketi düzenle' : 'Yeni anket', $gf_form . '
<form class="giris anket-form" method="post" action="olustur.php' . ($a ? '?a=' . e($a['id']) : '') . '" id="anket-form">
  <div class="eyebrow"><a href="./">Anketler</a></div>
  <h1>' . ($a ? 'Anketi düzenle' : 'Yeni anket') . '</h1>
  ' . ($a && ($a['durum'] ?? '') === 'reddedildi' && !empty($a['ret_neden']) ? '<p class="callout"><b>Yöneticinin notu:</b> ' . e($a['ret_neden']) . '</p>' : '') . '
  <p class="sub">' . ($yonetici ? 'Kaydettiğiniz anketi "Yayınla" ile hedef kitlenize açarsınız.'
      : 'Anket, bir hoca ya da site yöneticisi onayladıktan sonra hedef kitlenize görünür. Yayına çıkan anketin soruları değiştirilemez.') . '
  Yanıtlar kimlik bilgisi olmadan tutulur; ' . SONUC_ENAZ . ' yanıt gelmeden sonuç gösterilmez.</p>
  ' . kutu_hata($hata ? 'Formdaki işaretli alanları düzeltin.' : '') . csrf_alan() . $google . '
  <label>Başlık<input name="baslik" type="text" maxlength="120" value="' . e($d['baslik']) . '" required>' . $alan('baslik') . '</label>
  <label>Açıklama <small class="muted">Amaç, kimin yürüttüğü, tahmini süre, etik kurul bilgisi</small><textarea name="aciklama" rows="4" maxlength="1500">' . e($d['aciklama']) . '</textarea>' . $alan('aciklama') . '</label>
  <fieldset class="erisim"><legend>Kimler doldurabilir</legend>
    <label class="onay"><input type="radio" name="erisim" value="uye" required' . ($erisim === 'uye' ? ' checked' : '') . '> <span><b>Hesabı olan asistanlar</b><br><small class="muted">Ne için: Asistanlara yönelik anketler. Hedef kitleye (yıl, kurum türü, il) göre listede görünür.</small><br><small class="erisim-dikkat"><b>Dikkat:</b> Herkes yalnızca bir kez doldurur; en güvenilir seçenek. Doldurmak için hesap gerekir, hesabı olmayan kişiler katılamaz.</small></span></label>
    <label class="onay"><input type="radio" name="erisim" value="herkes"' . ($erisim === 'herkes' ? ' checked' : '') . '> <span><b>Hesapsız, tek ortak bağlantı</b><br><small class="muted">Ne için: Hesabı olmayan kişiler (sahadaki aile hekimleri gibi) ve hızlı, kesin sonuç gerektirmeyen anketler.</small><br><small class="erisim-dikkat"><b>Dikkat:</b> Bağlantı kimseyle sınırlı değildir; paylaşılan her yere yayılabilir. Tekrar doldurma yalnızca tarayıcı çerezine bağlıdır: başka tarayıcı ya da gizli pencereyle yeniden doldurulabilir, bu yüzden sonuçlar daha az güvenilirdir. Hedef kitle seçimi uygulanmaz.</small></span></label>
    <label class="onay"><input type="radio" name="erisim" value="davet"' . ($erisim === 'davet' ? ' checked' : '') . '> <span><b>Hesapsız, kişiye özel tek kullanımlık bağlantılar</b><br><small class="muted">Ne için: Hesapsız ama her kişinin tam bir kez dolduracağı anketler.</small><br><small class="erisim-dikkat"><b>Dikkat:</b> Anket sayfasından bağlantı üretirsiniz; her kişiye ayrı bağlantıyı tek tek siz göndermelisiniz. Bir bağlantı bir kez çalışır, bağlantı ele geçirilirse yanıt o kişi yerine verilebilir. Hedef kitle seçimi uygulanmaz.</small></span></label>
  </fieldset>
  <fieldset class="hedef"><legend>Hedef kitle <small class="muted">Hiçbiri işaretli değilse herkes</small></legend>
    <div class="kutular"><b>Asistanlık yılı</b>' . $kutular('yillar', ASISTANLIK_YILLARI, $hd['yillar'] ?? [], true) . '</div>
    <div class="kutular"><b>Kurum türü</b>' . $kutular('kurum_turleri', KURUM_TURLERI, $hd['kurum_turleri'] ?? []) . '</div>
    <details class="kutular"' . ($iller_secili ? ' open' : '') . '><summary><b>İl</b> <span class="muted">' . ($iller_secili ? count($iller_secili) . ' il seçili' : 'tüm iller') . '</span></summary>
      <div class="il-kutulari">' . $kutular('iller', ILLER, $iller_secili) . '</div></details>
  </fieldset>
  <label>Son gün <small class="muted">İsteğe bağlı; bu günden sonra anket kapanır</small><input name="bitis" type="date" min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+1 year')) . '" value="' . e($d['bitis'] ?? '') . '" style="max-width:200px">' . $alan('bitis') . '</label>
  <fieldset class="sorular"><legend>Sorular</legend>' . $alan('sorular') . '
    <input type="hidden" name="sorular" id="sorular-json" value="' . e(json_encode($d['sorular'], JSON_UNESCAPED_UNICODE)) . '">
    <div id="soru-listesi"></div>
    <noscript><p class="giris-hata">Soruları düzenlemek için tarayıcınızda JavaScript açık olmalı.</p></noscript>
    <p class="chips"><button type="button" class="chip" id="soru-ekle">+ Soru ekle</button></p>
  </fieldset>
  <div class="chips">
    <button type="submit" name="islem" value="kaydet" class="chip">Taslağı kaydet</button>
    <button type="submit" name="islem" value="gonder" class="btn">' . ($yonetici ? 'Yayınla' : 'Onaya gönder') . '</button>
  </div>
</form>
<script>window.SORU_TURLERI = ' . json_encode(SORU_TURLERI, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>
<script src="olustur.js?v=' . (int)@filemtime(__DIR__ . '/olustur.js') . '"></script>
<script>(function(){var h=document.querySelector("fieldset.hedef");function g(){var r=document.querySelector("input[name=erisim]:checked");h.style.display=(r&&r.value==="uye")?"":"none";}
Array.prototype.forEach.call(document.querySelectorAll("input[name=erisim]"),function(x){x.addEventListener("change",g);});g();})();</script>');
