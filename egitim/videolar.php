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

// Dosya adından sıra ve başlık: "1 - Sorumlu Hekim.mp4" → [1, "Sorumlu Hekim"]. Önde tarih ya da grup adı olan
// adlarda ("2026-12-19_ESH_kilavuz-2-ekipler.mp4") son sıra numarası ve ardındaki sözcükler alınır → [2, "Ekipler"].
// Tamamı küçük harf ve Türkçe karaktersiz yazılmış adlar sözcük başları büyük, bilinen sözcükler Türkçe harfle yazılır.
const VIDEO_TR = ['goruntulu' => 'görüntülü', 'kilavuz' => 'kılavuz', 'kilavuzu' => 'kılavuzu', 'egitim' => 'eğitim',
    'saglik' => 'sağlık', 'gorusme' => 'görüşme', 'ozet' => 'özet',
    'giris' => 'giriş', 'kayit' => 'kayıt', 'surec' => 'süreç', 'sureci' => 'süreci', 'gorev' => 'görev', 'gorevleri' => 'görevleri'];
function video_parca($ad) {
    $g = trim(preg_replace('/\.[^.]*$/u', '', $ad));
    // Önde tarih ("2026-12-21_", kesik "026-12-21 ") başlığa girmez
    $g = preg_replace('/^\d{2,4}[-_.]\d{1,2}[-_.]\d{1,2}[\s_\-–.]*/u', '', $g);
    $no = null;
    if (preg_match('/(?:^|[^\d])(\d{1,3})\s*[-–._ ]+\s*([^\d]+)$/u', $g, $m)) { $no = (int)$m[1]; $g = $m[2]; }
    $g = trim(preg_replace('/[\s_\-–]+/u', ' ', $g), ' .');
    if ($g !== '' && !preg_match('/[A-ZÇĞİÖŞÜ]|[^\x00-\x7F]/u', $g)) {
        $w = [];
        foreach (explode(' ', $g) as $x) {
            $x = VIDEO_TR[$x] ?? $x;
            $ilk = mb_substr($x, 0, 1);
            $w[] = ($ilk === 'i' ? 'İ' : mb_strtoupper($ilk)) . mb_substr($x, 1);
        }
        $g = implode(' ', $w);
    }
    return [$no, $g !== '' ? $g : 'Video'];
}
function video_basligi($ad) { [$no, $b] = video_parca($ad); return ($no !== null ? "$no. " : '') . $b; }

// Yönetici başlığı sayfadan düzeltir: dosya "Sıra - Başlık.uzantı" olarak yeniden adlandırılır.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && rol() === 'yonetici') {
    csrf_dogrula();
    $rel = yol_temizle($_POST['d'] ?? '');
    $p = $rel ? tam_yol($rel) : '';
    $msg = 'Video bulunamadı.';
    if ($rel && count(explode('/', $rel)) === 3 && strpos($rel, VIDEO_KOK . '/') === 0 && is_file($p) && in_array(uzanti($p), VIDEO_UZ, true)) {
        $no = preg_match('/^\d{1,3}$/', trim($_POST['no'] ?? '')) ? (int)$_POST['no'] : null;
        $yeni = ad_temizle(($no !== null ? "$no - " : '') . trim($_POST['baslik'] ?? '') . '.' . uzanti($p));
        $hedef = $yeni ? dirname($p) . "/$yeni" : '';
        if (!$yeni || trim($_POST['baslik'] ?? '') === '') $msg = 'Başlık geçersiz (harf, rakam, boşluk ve . - _ ( ) , ; kullanılabilir).';
        elseif (file_exists($hedef) && $hedef !== $p) $msg = 'Bu adda bir video zaten var.';
        else $msg = @rename($p, $hedef) ? 'Başlık kaydedildi.' : 'Ad değiştirilemedi.';
    }
    $_SESSION['video_mesaj'] = $msg;
    $parca = explode('/', (string)$rel);
    header('Location: videolar.php' . (count($parca) === 3 ? '?k=' . rawurlencode($parca[1]) : ''));
    exit;
}

$yonetici = rol() === 'yonetici';
$t = $yonetici ? csrf() : '';
[$gruplar] = listele(VIDEO_KOK);
function videolari($rel) {
    [, $d] = listele($rel);
    return array_values(array_filter($d, function ($f) { return in_array(uzanti($f), VIDEO_UZ, true); }));
}
// Klasör görünümü: videolar.php → kategori klasörleri; videolar.php?k=<Klasör> → o klasörün videoları.
$secilen = in_array($_GET['k'] ?? '', $gruplar, true) ? $_GET['k'] : null;
$govde = '';
if ($secilen === null) {
    $kutu = '';
    foreach ($gruplar as $g) {
        $n = count(videolari(VIDEO_KOK . "/$g"));
        if ($n) $kutu .= '<a class="tile v-klasor" href="?k=' . rawurlencode($g) . '"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2h8.5A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5z"/></svg><b>' . e($g) . '</b><span>' . $n . ' video</span></a>';
    }
    if ($kutu !== '') $govde = '<div class="grid kutular v-klasorler">' . $kutu . '</div>';
}
foreach ($secilen === null ? [] : [$secilen] as $i => $g) {
    $rel = VIDEO_KOK . "/$g";
    $dosyalar = videolari($rel);
    if (!$dosyalar) { $govde = '<p class="empty">Bu klasörde video yok.</p>'; continue; }
    // Sıra numarasına, yoksa başlığa göre
    usort($dosyalar, function ($a, $b) {
        [$na, $ba] = video_parca($a); [$nb, $bb] = video_parca($b);
        return [$na === null ? PHP_INT_MAX : $na, $ba] <=> [$nb === null ? PHP_INT_MAX : $nb, $bb];
    });
    $liste = ''; $form = ''; $ilk = null;
    foreach ($dosyalar as $j => $f) {
        [$no, $bas] = video_parca($f);
        $src = 'dosyalar.php?d=' . rawurlencode("$rel/$f");
        if ($ilk === null) $ilk = [$src, video_basligi($f)];
        $liste .= '<li><button type="button" class="v-oge' . ($j === 0 ? ' secili' : '') . '" data-src="' . e($src) . '" data-baslik="' . e(video_basligi($f)) . '"'
            . ($j === 0 ? ' aria-current="true"' : '') . '><span class="v-no">' . ($no ?? ($j + 1)) . '</span><span class="v-ad">' . e($bas) . '</span></button></li>';
        if ($yonetici) $form .= '<form method="post" class="v-form"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="d" value="' . e("$rel/$f") . '">'
            . '<input type="number" name="no" min="0" max="999" value="' . e($no ?? '') . '" aria-label="Sıra">'
            . '<input type="text" name="baslik" value="' . e($bas) . '" maxlength="100" required aria-label="Başlık">'
            . '<button class="chip" type="submit">Kaydet</button></form>';
    }
    $govde .= '<section class="vgrup" aria-labelledby="v-' . $i . '"><h2 id="v-' . $i . '" class="v-baslik">' . count($dosyalar) . ' video</h2>'
        . '<div class="v-ic' . (count($dosyalar) === 1 ? ' tek' : '') . '"><div class="v-oynat"><video controls preload="metadata" playsinline controlslist="nodownload" src="' . e($ilk[0]) . '"></video>'
        . '<p class="v-simdi">' . e($ilk[1]) . '</p></div>'
        . (count($dosyalar) > 1 ? '<ol class="v-liste">' . $liste . '</ol>' : '') . '</div>'
        . ($yonetici ? '<details class="v-duzenle"><summary>Başlıkları düzenle</summary>' . $form . '</details>' : '') . '</section>';
}
if ($govde === '') $govde = '<p class="empty">Henüz video eklenmedi.</p>';
if (!empty($_SESSION['video_mesaj'])) { $govde = '<p class="callout" role="status">' . e($_SESSION['video_mesaj']) . '</p>' . $govde; unset($_SESSION['video_mesaj']); }

$yonet = $yonetici ? ' <a class="chip" href="yonetim.php?y=' . rawurlencode(VIDEO_KOK . ($secilen !== null ? "/$secilen" : '')) . '">Videoları yönet</a>' : '';
$kirinti = $secilen === null ? 'Eğitim videoları' : '<a href="videolar.php">Eğitim videoları</a> › ' . e($secilen);
$geri = $secilen === null ? '<a class="chip" href="./">‹ Eğitim</a>' : '<a class="chip" href="videolar.php">‹ Tüm klasörler</a>';
sayfa($secilen ?? 'Eğitim videoları', '
  <style>
    .vgrup { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 18px 20px; margin: 22px 0; }
    .vgrup .v-baslik { margin: 0 0 12px; font: 500 14px var(--sans); color: var(--muted); }
    .v-klasorler { margin: 22px 0; } .v-klasor svg { color: var(--pine); margin-bottom: 6px; }
    .v-ic { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 20px; align-items: start; }
    .v-ic.tek { grid-template-columns: minmax(0, 760px); }
    .v-oynat video { width: 100%; aspect-ratio: 16 / 9; background: #000; border-radius: 8px; display: block; }
    .v-simdi { margin: 10px 0 0; font-weight: 600; font-size: 17px; }
    .v-liste { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
    .v-oge { width: 100%; display: flex; gap: 12px; align-items: center; text-align: left; background: none; border: 1px solid transparent; border-radius: 8px; padding: 10px 12px; font: inherit; color: inherit; cursor: pointer; }
    .v-oge:hover { background: var(--sunk); }
    .v-oge.secili { background: var(--pine-soft); border-color: var(--line); }
    .v-no { flex: none; width: 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; background: var(--sunk); font: 600 13px var(--mono); }
    .v-oge.secili .v-no { background: var(--pine); color: var(--pine-ink); }
    .v-ad { font-weight: 500; line-height: 1.3; }
    .v-duzenle { margin-top: 14px; font-size: 14px; color: var(--muted); } .v-duzenle summary { cursor: pointer; }
    .v-form { display: flex; gap: 8px; margin-top: 8px; flex-wrap: wrap; } .v-form input[type=number] { width: 4.5em; } .v-form input[type=text] { flex: 1; min-width: 14em; }
    @media (max-width: 820px) { .v-ic { grid-template-columns: 1fr; } }
  </style>
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › ' . $kirinti . '</div>
    <h1>' . e($secilen ?? 'Eğitim videoları') . '</h1>
    <p class="lede">' . ($secilen === null ? 'Bir klasör seçin. Videolar yalnızca kliniğimize açıktır.' : 'Listeden bir video seçin.') . '</p>
  </div>' . $govde . '
  <p>' . $geri . $yonet . '</p>
  <script>
    document.querySelectorAll(".vgrup").forEach(function (g) {
      var v = g.querySelector("video"), yazi = g.querySelector(".v-simdi");
      g.querySelectorAll(".v-oge").forEach(function (b) {
        b.addEventListener("click", function () {
          g.querySelectorAll(".v-oge").forEach(function (x) { x.classList.remove("secili"); x.removeAttribute("aria-current"); });
          b.classList.add("secili"); b.setAttribute("aria-current", "true");
          v.src = b.dataset.src; yazi.textContent = b.dataset.baslik; v.play().catch(function () {});
        });
      });
    });
  </script>');
