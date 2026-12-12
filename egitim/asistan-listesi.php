<?php
// Asistan listesi: ad, T.C. kimlik no, telefon, başlangıç tarihi, bulunduğu birim. Excel (.xlsx) indirme.
// Admin, başasistan, puantaj sorumlusu ve hoca T.C.'li tam listeyi görür ve Excel indirir; bireysel asistan hesabı T.C. ve Excel olmadan görür; ortak hesap göremez.
// Veri .htpuantaj.php içindedir; her görüntüleme ve indirme (kim, ne zaman, kaç satır) kayda yazılır, TC/telefon yazılmaz.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
require_once __DIR__ . '/liste-motor.php';
giris_sart();
if (!asistan_listesi_gorur()) { http_response_code(403); exit('Bu sayfa yalnızca bireysel hesaplara açıktır.'); }
$tam = asistan_listesi_yetkisi();
header('Cache-Control: private, no-store');

$link = asistan_profil_herkes(); // ad, asistan profil sayfasına bağlanır
$satirlar = li_satirlar(pt_oku(), null, $link, tum_ek_hesaplar());
$idler = [];
if ($link) foreach ($satirlar as $i => $s) { $idler[$i] = array_pop($s); $satirlar[$i] = $s; }
$baslik = ['Asistan adı', 'T.C. kimlik no', 'Telefon', 'Başlangıç tarihi', 'Bulunduğu birim'];
if (!$tam) { // T.C. ve başlangıç tarihi sunucuda atılır, sayfaya hiç gitmez (asistan görünümü yalnız iletişim içindir)
    unset($baslik[1], $baslik[3]); $baslik = array_values($baslik);
    foreach ($satirlar as $i => $s) { unset($s[1], $s[3]); $satirlar[$i] = array_values($s); }
}

if (isset($_GET['indir']) && $tam) {
    $ikili = li_xlsx($satirlar, $baslik);
    if ($ikili === null || $ikili === '') { http_response_code(500); exit('Excel dosyası oluşturulamadı.'); }
    li_log('indirdi', count($satirlar));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode('Asistan listesi ' . date('Y-m-d') . '.xlsx'));
    header('Content-Length: ' . strlen($ikili));
    echo $ikili;
    exit;
}

li_log('görüntüledi', count($satirlar));
$govde = '';
foreach ($satirlar as $gi => $s) {
    $ad = array_shift($s); $ytc = $tam ? array_shift($s) : null; $tel = array_shift($s); $bas = $tam ? array_shift($s) : null; $birim = array_shift($s);
    $govde .= '<tr><td><b>' . ($link && $idler[$gi] !== '' ? '<a href="asistan-profil.php?id=' . e(rawurlencode($idler[$gi])) . '">' . e($ad) . '</a>' : e($ad)) . '</b></td>' . ($tam ? '<td class="mono">' . e($ytc !== '' ? $ytc : '—') . '</td>' : '') . '<td class="mono">' . e($tel !== '' ? $tel : '—')
        . '</td>' . ($tam ? '<td data-s="' . e(preg_replace('/^(\d{2})\.(\d{2})\.(\d{4})$/', '$3$2$1', $bas)) . '">' . e($bas !== '' ? $bas : '—') . '</td>' : '') . '<td>' . e($birim !== '' ? $birim : '—') . '</td></tr>';
}
$ust = '';
foreach ($baslik as $i => $b) $ust .= '<th><button type="button" class="al-sirala" data-k="' . $i . '">' . e($b) . ' <span aria-hidden="true">↕</span></button></th>';

sayfa('Asistan listesi', '
<style>
.al-ara{font:inherit;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink);min-width:220px;max-width:100%}
.al-sirala{font:inherit;font-weight:700;background:none;border:0;padding:0;color:inherit;cursor:pointer;text-align:left}
.al-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-block:12px}
.tablewrap{overflow-x:auto}
</style>
<div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › Asistan listesi</div><h1>Asistan listesi</h1>
  <p class="lede">Aktif asistanların ad, ' . ($tam ? 'T.C. kimlik no, ' : '') . 'telefon, ' . ($tam ? 'başlangıç tarihi ' : '') . 've şu an bulundukları birim. Kişisel veri içerir; yalnızca bireysel hesaplara açıktır, her görüntüleme kayda geçer' . ($tam ? ' (indirme dahil)' : '. Telefon bilgisini yalnızca ekip içi iletişim için kullanın') . '.</p></div>
<div class="al-bar">
  <input class="al-ara" id="al-ara" type="search" placeholder="Ara: ad, ' . ($tam ? 'TC, ' : '') . 'telefon, birim" aria-label="Listede ara">
  ' . ($tam ? '<a class="chip" href="asistan-listesi.php?indir=1">Excel (.xlsx) indir</a>' : '') . '
  <span class="muted" id="al-sayi">' . count($satirlar) . ' asistan</span>
</div>
<div class="tablewrap"><table class="asi" id="al-tablo"><thead><tr>' . $ust . '</tr></thead><tbody>'
 . ($govde !== '' ? $govde : '<tr><td colspan="' . count($baslik) . '" class="muted">Henüz kayıtlı asistan yok.</td></tr>') . '</tbody></table></div>
<p><a class="chip" href="./">‹ Eğitim</a></p>
<script>
(function(){
  var t=document.getElementById("al-tablo"),b=t.tBodies[0],q=document.getElementById("al-ara"),n=document.getElementById("al-sayi"),yon={};
  function hucre(r,k){var c=r.cells[k];return (c.getAttribute("data-s")||c.textContent).trim();}
  t.querySelectorAll(".al-sirala").forEach(function(d){d.addEventListener("click",function(){
    var k=+d.getAttribute("data-k");yon[k]=!yon[k];
    var s=[].slice.call(b.rows).sort(function(x,y){return hucre(x,k).localeCompare(hucre(y,k),"tr",{numeric:true})*(yon[k]?1:-1);});
    s.forEach(function(r){b.appendChild(r);});});});
  q.addEventListener("input",function(){var a=q.value.toLocaleLowerCase("tr"),g=0;
    [].slice.call(b.rows).forEach(function(r){var e=r.textContent.toLocaleLowerCase("tr").indexOf(a)>-1;r.hidden=!e;if(e)g++;});
    n.textContent=g+" asistan";});
})();
</script>');
