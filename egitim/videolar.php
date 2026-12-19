<?php
// Eğitim videoları (giriş gerekli). Videolar yalnızca sunucuda, egitim/arsiv/Videolar/<Grup>/ altında durur
// (depoya girmez; arsiv/.htaccess doğrudan erişimi kapatır). Oynatma dosyalar.php?d=… üzerinden, giriş denetimiyle
// ve Range desteğiyle yapılır. Her alt klasör bir grup; grup ve video sırası ada göredir ("1 - Başlık.mp4").
// Yeni video: yönetici Dosya yönetiminden Videolar/<Grup>/ içine yükler.
require __DIR__ . '/ortak.php';
giris_sart();
arsiv_hazirla();

const VIDEO_KOK = 'Videolar';
const VIDEO_UZ = ['mp4', 'm4v', 'webm'];
if (!is_dir(tam_yol(VIDEO_KOK))) @mkdir(tam_yol(VIDEO_KOK), 0755);

// "1 - Sorumlu Hekim.mp4" → "1. Sorumlu Hekim"; alt çizgiler boşluk olur.
function video_basligi($ad) {
    $g = trim(preg_replace('/[_\s]+/u', ' ', preg_replace('/\.[^.]*$/u', '', $ad)));
    return preg_replace('/^(\d+)\s*[-–.]\s*/u', '$1. ', $g);
}

[$gruplar] = listele(VIDEO_KOK);
$govde = '';
foreach ($gruplar as $i => $g) {
    $rel = VIDEO_KOK . "/$g";
    [, $dosyalar] = listele($rel);
    $dosyalar = array_values(array_filter($dosyalar, function ($f) { return in_array(uzanti($f), VIDEO_UZ, true); }));
    if (!$dosyalar) continue;
    usort($dosyalar, 'strnatcasecmp');
    $kart = '';
    foreach ($dosyalar as $f) {
        $src = 'dosyalar.php?d=' . rawurlencode("$rel/$f");
        $kart .= '<figure class="video"><video controls preload="metadata" playsinline controlslist="nodownload" src="' . e($src) . '"></video>'
            . '<figcaption><b>' . e(video_basligi($f)) . '</b> <small class="mono">' . boyut(filesize(tam_yol("$rel/$f"))) . '</small></figcaption></figure>';
    }
    $govde .= '<section class="grup" aria-labelledby="v-' . $i . '"><h2 id="v-' . $i . '">' . e($g) . '</h2>'
        . '<div class="videolar">' . $kart . '</div></section>';
}
if ($govde === '') $govde = '<p class="empty">Henüz video eklenmedi.</p>';

$yonet = rol() === 'yonetici' ? ' <a class="chip" href="yonetim.php?y=' . rawurlencode(VIDEO_KOK) . '">Videoları yönet</a>' : '';
sayfa('Eğitim videoları', '
  <style>
    .videolar { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.25rem; margin: 1rem 0 2rem; }
    .video { margin: 0; }
    .video video { width: 100%; aspect-ratio: 16 / 9; background: #000; border-radius: 8px; display: block; }
    .video figcaption { margin-top: .4rem; display: flex; gap: .5rem; align-items: baseline; justify-content: space-between; }
  </style>
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Eğitim videoları</div>
    <h1>Eğitim videoları</h1>
    <p class="lede">Kılavuz sunumları ve eğitim videoları; yalnızca kliniğimize açıktır.</p>
  </div>' . $govde . '
  <p><a class="chip" href="./">‹ Eğitim</a>' . $yonet . '</p>');
