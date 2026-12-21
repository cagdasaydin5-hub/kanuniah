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
    header('Location: videolar.php');
    exit;
}

$yonetici = rol() === 'yonetici';
$t = $yonetici ? csrf() : '';
[$gruplar] = listele(VIDEO_KOK);
$govde = '';
foreach ($gruplar as $i => $g) {
    $rel = VIDEO_KOK . "/$g";
    [, $dosyalar] = listele($rel);
    $dosyalar = array_values(array_filter($dosyalar, function ($f) { return in_array(uzanti($f), VIDEO_UZ, true); }));
    if (!$dosyalar) continue;
    // Sıra numarasına, yoksa başlığa göre
    usort($dosyalar, function ($a, $b) {
        [$na, $ba] = video_parca($a); [$nb, $bb] = video_parca($b);
        return [$na === null ? PHP_INT_MAX : $na, $ba] <=> [$nb === null ? PHP_INT_MAX : $nb, $bb];
    });
    $kart = '';
    foreach ($dosyalar as $f) {
        [$no, $bas] = video_parca($f);
        $src = 'dosyalar.php?d=' . rawurlencode("$rel/$f");
        $duzenle = $yonetici ? '<details class="v-duzenle"><summary>Başlığı düzenle</summary><form method="post">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="d" value="' . e("$rel/$f") . '">'
            . '<label>Sıra <input type="number" name="no" min="0" max="999" value="' . e($no ?? '') . '"></label> '
            . '<label>Başlık <input type="text" name="baslik" value="' . e($bas) . '" maxlength="100" required></label> '
            . '<button class="chip" type="submit">Kaydet</button></form></details>' : '';
        $kart .= '<figure class="video"><video controls preload="metadata" playsinline controlslist="nodownload" src="' . e($src) . '"></video>'
            . '<figcaption><b>' . e(video_basligi($f)) . '</b> <small class="mono">' . boyut(filesize(tam_yol("$rel/$f"))) . '</small></figcaption>' . $duzenle . '</figure>';
    }
    $govde .= '<section class="grup" aria-labelledby="v-' . $i . '"><h2 id="v-' . $i . '">' . e($g) . '</h2>'
        . '<div class="videolar">' . $kart . '</div></section>';
}
if ($govde === '') $govde = '<p class="empty">Henüz video eklenmedi.</p>';
if (!empty($_SESSION['video_mesaj'])) { $govde = '<p class="callout" role="status">' . e($_SESSION['video_mesaj']) . '</p>' . $govde; unset($_SESSION['video_mesaj']); }

$yonet = $yonetici ? ' <a class="chip" href="yonetim.php?y=' . rawurlencode(VIDEO_KOK) . '">Videoları yönet</a>' : '';
sayfa('Eğitim videoları', '
  <style>
    .videolar { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.25rem; margin: 1rem 0 2rem; }
    .video { margin: 0; }
    .video video { width: 100%; aspect-ratio: 16 / 9; background: #000; border-radius: 8px; display: block; }
    .v-duzenle { margin-top: .3rem; font-size: .9em; } .v-duzenle input[type=number] { width: 4.5em; } .v-duzenle input[type=text] { width: 100%; max-width: 22em; }
    .video figcaption { margin-top: .4rem; display: flex; gap: .5rem; align-items: baseline; justify-content: space-between; }
  </style>
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Eğitim videoları</div>
    <h1>Eğitim videoları</h1>
    <p class="lede">Kılavuz sunumları ve eğitim videoları; yalnızca kliniğimize açıktır.</p>
  </div>' . $govde . '
  <p><a class="chip" href="./">‹ Eğitim</a>' . $yonet . '</p>');
