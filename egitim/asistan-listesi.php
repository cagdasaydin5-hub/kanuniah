<?php
// Asistan listesi: ad, T.C. kimlik no, telefon, başlangıç tarihi, bulunduğu birim. Excel (.xlsx) indirme.
// Yalnızca admin, başasistan, puantaj sorumlusu ve hoca görür; asistan ve ortak hesap göremez.
// Veri .htpuantaj.php içindedir; her görüntüleme ve indirme (kim, ne zaman, kaç satır) kayda yazılır, TC/telefon yazılmaz.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
require_once __DIR__ . '/liste-motor.php';
giris_sart();
if (!asistan_listesi_yetkisi()) { http_response_code(403); exit('Bu sayfa yalnızca admin, başasistan, puantaj sorumlusu ve hocalara açıktır.'); }
header('Cache-Control: private, no-store');

$satirlar = li_satirlar(pt_oku());
$baslik = ['Asistan adı', 'T.C. kimlik no', 'Telefon', 'Başlangıç tarihi', 'Bulunduğu birim'];

if (isset($_GET['indir'])) {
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
foreach ($satirlar as $s) {
    $govde .= '<tr><td><b>' . e($s[0]) . '</b></td><td class="mono">' . e($s[1] !== '' ? $s[1] : '—') . '</td><td class="mono">' . e($s[2] !== '' ? $s[2] : '—')
        . '</td><td data-s="' . e(preg_replace('/^(\d{2})\.(\d{2})\.(\d{4})$/', '$3$2$1', $s[3])) . '">' . e($s[3] !== '' ? $s[3] : '—') . '</td><td>' . e($s[4] !== '' ? $s[4] : '—') . '</td></tr>';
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
  <p class="lede">Aktif asistanların ad, T.C. kimlik no, telefon, başlangıç tarihi ve şu an bulundukları birim. Kişisel veri içerir; yalnızca yetkili hesaplara açıktır ve her görüntüleme/indirme kayda geçer.</p></div>
<div class="al-bar">
  <input class="al-ara" id="al-ara" type="search" placeholder="Ara: ad, TC, telefon, birim" aria-label="Listede ara">
  <a class="chip" href="asistan-listesi.php?indir=1">Excel (.xlsx) indir</a>
  <span class="muted" id="al-sayi">' . count($satirlar) . ' asistan</span>
</div>
<div class="tablewrap"><table class="asi" id="al-tablo"><thead><tr>' . $ust . '</tr></thead><tbody>'
 . ($govde !== '' ? $govde : '<tr><td colspan="5" class="muted">Henüz kayıtlı asistan yok.</td></tr>') . '</tbody></table></div>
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
