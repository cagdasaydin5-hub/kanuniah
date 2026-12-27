<?php
// Dosya yönetimi (yalnızca yönetici): Eğitim sayfalarındaki bütün dosyalar tek yerde.
//   yonetim.php              → bölümler (Kütüphane, Videolar, Oryantasyon), son eklenenler, arama
//   yonetim.php?y=Klasör     → klasör içeriği; yükle, klasör aç, yeniden adlandır, taşı, çöpe at
//   yonetim.php?q=kelime     → bütün arşivde dosya/klasör adı araması
//   yonetim.php?cop=1        → çöp kutusu (geri al / kalıcı sil)
//   yonetim.php?sifre=1      → ortak asistan ve admin şifresi (yalnızca admin)
// Dosyalar egitim/arsiv/ altında, yalnızca sunucuda durur (depoya girmez; FTP yüklemesi bunlara dokunmaz).
// Diğer sayfalar klasör adlarını okur (kutuphane.php, videolar.php, oryantasyon.php): bu klasörlerin adı buradan değişmez.
require __DIR__ . '/ortak.php';
giris_sart(true);
arsiv_hazirla();

// Sitede bir sayfaya bağlı bölümler: [başlık, ne işe yarar, sayfa, sayfa adı]
const YN_BOLUM = [
    'Kütüphane'   => ['Sunumlar', 'Seminer, makale, olgu, ASM ve hoca sunumları; Materyal kütüphanesinde konu konu görünür.', 'kutuphane.php', 'Materyal kütüphanesi'],
    'Videolar'    => ['Eğitim videoları', 'Her alt klasör, Eğitim videoları sayfasında bir grup olur.', 'videolar.php', 'Eğitim videoları'],
    'Oryantasyon' => ['Oryantasyon sunumları', 'Oryantasyon sayfasında, yeni başlayanlar için listelenir.', 'oryantasyon.php', 'Oryantasyon'],
];

function git($rel, $mesaj, $ek = '') {
    $_SESSION['mesaj'] = $mesaj;
    $q = ($rel === '' ? '' : 'y=' . rawurlencode($rel)) . $ek;
    header('Location: yonetim.php' . ($q === '' ? '' : '?' . ltrim($q, '&')));
    exit;
}
// Yüklenen dosya adındaki izin dışı karakterleri tireye çevirir.
function ad_uydur($ad) {
    $ad = preg_replace('/[^\p{L}\p{N} ._\-(),;]+/u', '-', son_ad(str_replace('\\', '/', (string)$ad)));
    $ad = trim(preg_replace('/\s+/u', ' ', $ad), " .-");
    if (mb_strlen($ad) > 120) { $u = uzanti($ad); $ad = mb_substr(preg_replace('/\.[^.]*$/u', '', $ad), 0, 110) . '.' . $u; }
    return ad_temizle($ad);
}
function bos_ad($klasor, $ad) {
    if (!file_exists("$klasor/$ad")) return $ad;
    $u = uzanti($ad); $k = $u === '' ? $ad : substr($ad, 0, -strlen($u) - 1);
    for ($i = 2; ; $i++) { $y = $u === '' ? "$k ($i)" : "$k ($i).$u"; if (!file_exists("$klasor/$y")) return $y; }
}
function sil_tum($p) {
    if (is_dir($p) && !is_link($p)) { foreach (array_diff(scandir($p), ['.', '..']) as $a) sil_tum("$p/$a"); return @rmdir($p); }
    return @unlink($p);
}
// Adı ve yeri sabit klasörler: bölümler ve kütüphane tür klasörleri (sayfalar bu adları arar).
function sabit_klasor($r) {
    if (isset(YN_BOLUM[$r])) return true;
    $p = explode('/', $r);
    return count($p) === 2 && $p[0] === 'Kütüphane' && isset(KUTUP_TURLERI[$p[1]]);
}
// Bir klasöre konan dosyanın sitede nerede görüneceği.
function yer_notu($r) {
    $p = $r === '' ? [] : explode('/', $r);
    $n = count($p);
    if ($n === 0) return 'Buradaki dosyalar hiçbir sayfada görünmez; bir bölümün içine yükleyin.';
    if ($p[0] === 'Kütüphane') {
        if ($n === 2 && isset(KUTUP_TURLERI[$p[1]])) return 'Materyal kütüphanesinde «' . KUTUP_TURLERI[$p[1]] . '» olarak görünür.';
        return 'Materyal kütüphanesinde görünmez; bir tür klasörüne (Seminerler, Makale Sunumları…) koyun.';
    }
    if ($p[0] === 'Videolar') {
        if ($n === 2) return 'Eğitim videoları sayfasında «' . $p[1] . '» klasöründe görünür (mp4, m4v, webm).';
        if ($n === 1) return 'Videolar buraya değil, bir grup klasörüne yüklenir; yoksa önce yeni klasör açın.';
        return 'Eğitim videoları sayfasında görünmez; videoyu bir üst klasöre taşıyın.';
    }
    if ($p[0] === 'Oryantasyon') return $n === 1 ? 'Oryantasyon sayfasında görünür; başlık dosya adıdır.' : 'Oryantasyon sayfasında görünmez; bir üst klasöre taşıyın.';
    return 'Hiçbir sayfada listelenmez; yalnızca Dosyalar sayfasından açılır.';
}
function klasor_etiketi($r) { return $r === '' ? 'Dosyalar (en üst)' : str_replace('/', ' › ', $r); }
// Arşivdeki bütün dosyalar: [yol, değişme zamanı, boyut]. Noktalı adlar (çöp, dizinler) atlanır.
function tum_dosyalar($rel = '', &$out = []) {
    [$k, $f] = listele($rel);
    foreach ($f as $ad) { $r = $rel === '' ? $ad : "$rel/$ad"; $p = tam_yol($r); $out[] = [$r, filemtime($p), filesize($p)]; }
    foreach ($k as $ad) tum_dosyalar($rel === '' ? $ad : "$rel/$ad", $out);
    return $out;
}

$rel = yol_temizle($_GET['y'] ?? $_POST['y'] ?? '');
if ($rel === null || !is_dir(tam_yol($rel))) $rel = '';
$burasi = tam_yol($rel);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) git($rel, 'Yükleme sunucu sınırını aştı (' . ini_get('post_max_size') . '). Daha az ya da daha küçük dosya seçin.');
    csrf_dogrula();
    $is = $_POST['is'] ?? '';
    $hedef = yol_temizle($_POST['h'] ?? '');
    $hp = ($hedef === null || $hedef === '') ? null : tam_yol($hedef);

    if ($is === 'yukle') {
        // Hedef klasör formda seçilir (varsayılan: açık olan klasör)
        $k = yol_temizle($_POST['k'] ?? $rel);
        if ($k === null || !is_dir(tam_yol($k))) git($rel, 'Yüklenecek klasör bulunamadı.');
        $kp = tam_yol($k);
        $f = $_FILES['f'] ?? null; $ok = 0; $red = [];
        if ($f && is_array($f['name'])) foreach ($f['name'] as $i => $ad) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $temiz = ad_uydur($ad);
            if ($f['error'][$i] !== UPLOAD_ERR_OK) { $red[] = "$ad (boyut sınırı ya da yükleme hatası)"; continue; }
            if (!$temiz || !izinli_dosya($temiz)) { $red[] = "$ad (izin verilmeyen tür)"; continue; }
            if (move_uploaded_file($f['tmp_name'][$i], "$kp/" . bos_ad($kp, $temiz))) $ok++; else $red[] = $ad;
        }
        git($k, ($ok ? "$ok dosya yüklendi: " . klasor_etiketi($k) . '.' : 'Dosya yüklenmedi.') . ($red ? ' Yüklenemeyen: ' . implode(', ', $red) : ''));
    }
    if ($is === 'klasor') {
        $ad = ad_temizle($_POST['ad'] ?? '');
        if (!$ad) git($rel, 'Klasör adı geçersiz (harf, rakam, boşluk ve . - _ ( ) , ; kullanılabilir).');
        if (file_exists("$burasi/$ad")) git($rel, 'Bu adda bir klasör ya da dosya zaten var.');
        git($rel, @mkdir("$burasi/$ad", 0755) ? "Klasör açıldı: $ad" : 'Klasör açılamadı.');
    }
    if (!$hp && in_array($is, ['adlandir', 'tasi', 'sil'], true)) git($rel, 'Öğe bulunamadı.');
    if (in_array($is, ['adlandir', 'tasi', 'sil'], true) && sabit_klasor($hedef)) git($rel, '«' . son_ad($hedef) . '» klasörü bir sayfaya bağlı; adı ve yeri değişmez.');
    if ($is === 'adlandir') {
        $ad = ad_temizle($_POST['ad'] ?? '');
        // Uzantısız yazılan dosya adına eski uzantı eklenir
        if ($ad && is_file($hp) && uzanti($ad) !== uzanti($hp)) $ad = izinli_dosya($ad) ? $ad : ad_temizle($ad . '.' . uzanti($hp));
        if (!$ad || (is_file($hp) && !izinli_dosya($ad))) git($rel, 'Yeni ad geçersiz (harf, rakam, boşluk ve . - _ ( ) , ; kullanılabilir).');
        $yeni = dirname($hp) . "/$ad";
        if (file_exists($yeni) && strcasecmp($yeni, $hp) !== 0) git($rel, 'Bu adda bir öğe zaten var.');
        if (!@rename($hp, $yeni)) git($rel, 'Ad değiştirilemedi.');
        if (is_file($yeni)) { $u = dirname($hedef); kutuphane_yol_guncelle($hedef, ($u === '.' ? '' : "$u/") . $ad); }
        git($rel, "Yeni ad: $ad");
    }
    if ($is === 'tasi') {
        $k = yol_temizle($_POST['k'] ?? '');
        if ($k === null || !is_dir(tam_yol($k))) git($rel, 'Hedef klasör bulunamadı.');
        if (is_dir($hp) && ($k === $hedef || strpos("$k/", "$hedef/") === 0)) git($rel, 'Klasör kendi içine taşınamaz.');
        $kp = tam_yol($k); $ad = son_ad($hp);
        if (dirname($hp) === $kp) git($rel, 'Öğe zaten bu klasörde.');
        $yeniAd = bos_ad($kp, $ad);
        if (!@rename($hp, "$kp/$yeniAd")) git($rel, 'Taşınamadı.');
        if (is_file("$kp/$yeniAd")) kutuphane_yol_guncelle($hedef, ($k === '' ? '' : "$k/") . $yeniAd);
        git($rel, "Taşındı: $ad → " . klasor_etiketi($k));
    }
    if ($is === 'sil') {
        $ad = date('Ymd-His') . '.' . b64e($hedef);
        git($rel, @rename($hp, COP . "/$ad") ? 'Çöpe taşındı: ' . son_ad($hedef) . ' (Çöp kutusundan geri alınabilir.)' : 'Silinemedi.');
    }
    if ($is === 'geri' || $is === 'kalici') {
        $c = basename($_POST['c'] ?? '');
        $cp = COP . "/$c";
        if ($c === '' || $c[0] === '.' || !file_exists($cp)) git('', 'Öğe çöpte bulunamadı.', '&cop=1');
        if ($is === 'kalici') git('', sil_tum($cp) ? 'Kalıcı olarak silindi.' : 'Silinemedi.', '&cop=1');
        $eski = yol_temizle(b64d(substr($c, strpos($c, '.') + 1)));
        $ust = $eski ? dirname($eski) : '.'; $ust = $ust === '.' ? '' : $ust;
        if ($eski === null || $eski === '' || !is_dir(tam_yol($ust))) $ust = '';
        $up = tam_yol($ust);
        $ad = bos_ad($up, $eski ? son_ad($eski) : $c);
        git($ust, @rename($cp, "$up/$ad") ? "Geri alındı: $ad" : 'Geri alınamadı.');
    }
    if ($is === 'sifre') {
        if (!ana_yonetici()) git($rel, 'Ortak asistan ve ana yönetici şifresini yalnızca admin değiştirebilir.');
        $yon = hesap_oku(YONETICI_CFG);
        $hangi = ($_POST['hangi'] ?? '') === 'yonetici' ? YONETICI_CFG : ASISTAN_CFG;
        $yeni = $_POST['s'] ?? '';
        if (!password_verify($_POST['m'] ?? '', $yon['hash'])) { sleep(1); git('', 'Mevcut yönetici şifresi hatalı.', '&sifre=1'); }
        if (strlen($yeni) < 8 || $yeni !== ($_POST['s2'] ?? '')) git('', 'Yeni şifre en az 8 karakter olmalı ve iki kez aynı yazılmalı.', '&sifre=1');
        $h = hesap_oku($hangi);
        $ok = hesap_yaz($hangi, $h['kullanici'], $yeni);
        if ($ok) kalici_yenile();     // değişen kendi hesabıysa bu cihazın kalıcı girişi yeni şifreye göre yenilenir
        git('', $ok ? 'Şifre değişti (' . ($hangi === YONETICI_CFG ? 'yönetici' : 'ortak asistan') . ' hesabı).' : 'Şifre kaydedilemedi.', '&sifre=1');
    }
    git($rel, 'Bilinmeyen işlem.');
}

$t = csrf();
$mesaj = $_SESSION['mesaj'] ?? ''; unset($_SESSION['mesaj']);
$kutu = $mesaj ? '<p class="callout" role="status">' . e($mesaj) . '</p>' : '';
$gizli = '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="y" value="' . e($rel) . '">';
$copSayi = count(array_filter(@scandir(COP) ?: [], fn($a) => $a[0] !== '.'));
$geriYonetim = '<p><a class="chip" href="yonetim.php">‹ Dosya yönetimi</a></p>';

// Şifre görünümü (yalnızca admin): dosyalarla ilgisi olmadığı için ayrı sayfada
if (isset($_GET['sifre'])) {
    if (!ana_yonetici()) dur(403, 'Ortak asistan ve admin şifresini yalnızca admin değiştirebilir.');
    sayfa('Ortak şifreler', '
  <div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › <a href="yonetim.php">Dosya yönetimi</a> › Şifreler</div><h1>Ortak asistan ve admin şifresi</h1>
  <p class="lede">Ortak asistan hesabını birçok kişi kullanır; şifresi değişince herkes yeni şifreyle girer. Kendi adına açılmış hesapların şifresi <a href="hesaplar.php">Hesaplar</a> sayfasından sıfırlanır.</p></div>' . $kutu . '
  <form method="post" class="sifre">' . $gizli . '<input type="hidden" name="is" value="sifre">
    <label>Hesap <select name="hangi"><option value="asistan">Ortak asistan hesabı</option><option value="yonetici">Ana yönetici (admin) hesabı</option></select></label>
    <label>Mevcut admin şifresi <input type="password" name="m" autocomplete="current-password" required></label>
    <label>Yeni şifre (en az 8 karakter) <input type="password" name="s" autocomplete="new-password" required></label>
    <label>Yeni şifre (tekrar) <input type="password" name="s2" autocomplete="new-password" required></label>
    <button class="chip">Kaydet</button></form>' . $geriYonetim);
}

// Çöp kutusu görünümü
if (isset($_GET['cop'])) {
    $satir = '';
    $ogeler = array_values(array_filter(@scandir(COP) ?: [], fn($a) => $a[0] !== '.'));
    rsort($ogeler);
    foreach ($ogeler as $c) {
        $eski = b64d(substr($c, strpos($c, '.') + 1));
        $ts = DateTime::createFromFormat('Ymd-His', substr($c, 0, 15));
        $klasor = is_dir(COP . "/$c");
        $ust = dirname($eski); $ust = $ust === '.' ? '' : $ust;
        $satir .= '<li class="yn-oge"><span class="yn-tur">' . ($klasor ? 'KLASÖR' : e(strtoupper(uzanti($eski)) ?: 'DOSYA')) . '</span><div class="yn-ad"><b>' . e(son_ad($eski)) . '</b>'
            . '<small>' . e(klasor_etiketi($ust)) . ($ts ? ' · silinme ' . tarih($ts->getTimestamp()) : '') . '</small></div><div class="yn-is">'
            . '<form method="post" class="satir">' . $gizli . '<input type="hidden" name="c" value="' . e($c) . '"><button class="chip" name="is" value="geri">Geri al</button> '
            . '<button class="chip" name="is" value="kalici" onclick="return confirm(\'Kalıcı olarak silinsin mi? Geri alınamaz.\')">Kalıcı sil</button></form></div></li>';
    }
    if ($satir === '') $satir = '<li class="yn-bos">Çöp kutusu boş.</li>';
    sayfa('Çöp kutusu', '
  <div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › <a href="yonetim.php">Dosya yönetimi</a> › Çöp kutusu</div><h1>Çöp kutusu</h1>
  <p class="lede">Silinenler burada durur; asistanlar görmez. Geri alınan öğe eski klasörüne döner.</p></div>' . $kutu . '
  <ul class="yn-liste">' . $satir . '</ul>' . $geriYonetim);
}

$agac = klasor_agaci();
$kutup = [];   // kütüphane dizini: yol → kayıt (sitedeki başlığı göstermek için)
foreach (kutuphane_dizini() as $x) if (!empty($x['path'])) $kutup[nfc('Kütüphane/' . $x['path'])] = $x;

// Bir dosyanın sitede hangi adla göründüğü ('' = ham adla ya da hiç görünmez)
function sitedeki_ad($r, $kutup) {
    $p = explode('/', $r);
    if ($p[0] === 'Videolar' && count($p) === 3 && in_array(uzanti($r), ['mp4', 'm4v', 'webm'], true)) return video_basligi(son_ad($r));
    if ($p[0] === 'Kütüphane' && count($p) === 3 && isset(KUTUP_TURLERI[$p[1]])) {
        $x = $kutup[nfc($r)] ?? null;
        return $x ? trim($x['title'] . (!empty($x['presenter']) ? ' — ' . $x['presenter'] : '')) : '';
    }
    return '';
}
function klasor_secenek($agac, $secili, $haric = null, $bos = false) {
    $s = $bos ? '<option value="" disabled' . ($secili === null ? ' selected' : '') . '>Klasör seçin</option>' : '';
    foreach ($agac as $k) {
        if ($haric !== null && ($k === $haric || strpos("$k/", "$haric/") === 0)) continue;
        $s .= '<option value="' . e($k) . '" data-not="' . e(yer_notu($k)) . '"' . ($k === $secili ? ' selected' : '') . '>' . e(klasor_etiketi($k)) . '</option>';
    }
    return $s;
}
// Liste satırı: dosya ya da klasör, işlemleriyle
function satir($r, $klasor, $gizli, $agac, $kutup, $yolGoster = false) {
    $ad = son_ad($r);
    $ust = dirname($r); $ust = $ust === '.' ? '' : $ust;
    $p = tam_yol($r);
    $islem = '';
    if (!sabit_klasor($r)) {
        $h = '<input type="hidden" name="h" value="' . e($r) . '">';
        $yeniAd = $klasor ? $ad : preg_replace('/\.[^.]*$/u', '', $ad);
        $islem = '<details class="islem yn-duzen"><summary>Düzenle</summary>'
            . '<form method="post">' . $gizli . $h . '<label>Yeni ad<input name="ad" value="' . e($yeniAd) . '" required></label><button class="chip" name="is" value="adlandir">Kaydet</button></form>'
            . '<form method="post">' . $gizli . $h . '<label>Taşı<select name="k">' . klasor_secenek($agac, $ust, $klasor ? $r : null) . '</select></label><button class="chip" name="is" value="tasi">Taşı</button></form>'
            . (!$klasor && isset($kutup[nfc($r)]) ? '<p><a href="sunum-degistir.php?p=' . rawurlencode(substr($r, strlen('Kütüphane/'))) . '">Yeni sürümünü yükle</a> <small>(kütüphanedeki başlık ve sunan aynı kalır)</small></p>' : '')
            . '<form method="post">' . $gizli . $h . '<button class="chip yn-sil" name="is" value="sil" onclick="return confirm(\'' . e(addslashes($ad)) . ' çöpe taşınsın mı?\')">Çöpe at</button></form>'
            . '</details>';
    }
    if ($klasor) {
        $tum = tum_dosyalar($r); [$alt] = listele($r);
        $boy = array_sum(array_column($tum, 2));
        $bilgi = count($tum) . ' dosya' . ($alt ? ' · ' . count($alt) . ' klasör' : '') . ($boy ? ' · ' . boyut($boy) : '');
        return '<li class="yn-oge yn-klasor"><span class="yn-tur" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2h8.5A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5z"/></svg></span>'
            . '<div class="yn-ad"><a href="?y=' . rawurlencode($r) . '"><b>' . e($ad) . '</b></a><small>' . e($bilgi) . ($yolGoster && $ust !== '' ? ' · ' . e(klasor_etiketi($ust)) : '') . '</small></div>'
            . '<div class="yn-is">' . $islem . '</div></li>';
    }
    $site = sitedeki_ad($r, $kutup);
    $link = 'dosyalar.php?d=' . rawurlencode($r);
    $alt = [];
    if ($site !== '') $alt[] = e($ad);
    if ($yolGoster) $alt[] = '<a href="?y=' . rawurlencode($ust) . '">' . e(klasor_etiketi($ust)) . '</a>';
    $alt[] = boyut(filesize($p)) . ' · ' . tarih(filemtime($p));
    return '<li class="yn-oge"><span class="yn-tur">' . e(strtoupper(uzanti($ad)) ?: 'DOSYA') . '</span>'
        . '<div class="yn-ad"><a href="' . $link . '"><b>' . e($site !== '' ? $site : $ad) . '</b></a><small>' . implode(' · ', $alt) . '</small></div>'
        . '<div class="yn-is"><a class="chip" href="' . $link . '&amp;indir=1">İndir</a>' . $islem . '</div></li>';
}

// Yan sütun: yükle, yeni klasör, bağlantılar
$bolum = $rel === '' ? '' : explode('/', $rel)[0];
$kutupTur = count(explode('/', $rel)) === 2 && $bolum === 'Kütüphane' && isset(KUTUP_TURLERI[son_ad($rel)]);
$yukleNot = $rel === '' ? 'Önce nereye gideceğini seçin; dosya o sayfada kendiliğinden görünür.' : yer_notu($rel);
$yan = '<aside class="yn-yan">'
    . ($bolum === 'Kütüphane' || $rel === '' ? '<div class="yn-kart yn-vurgu"><b>Sunum mu ekleyeceksiniz?</b><p>Başlık, sunan ve yılı formda yazın; dosya adını değiştirmeniz gerekmez, kütüphanede doğru konunun altına girer.</p><a class="chip" href="sunum-ekle.php' . ($kutupTur ? '?tur=' . rawurlencode(KUTUP_TURLERI[son_ad($rel)]) : '') . '">Sunum ekle</a></div>' : '')
    . '<form class="yn-kart" method="post" enctype="multipart/form-data">' . $gizli . '<b>Dosya yükle</b>'
    . '<label>Nereye<select name="k" required class="yn-hedef">' . klasor_secenek($agac, $rel === '' ? null : $rel, null, $rel === '') . '</select></label>'
    . '<small class="yn-hedef-not">' . e($yukleNot) . '</small>'
    . '<input type="file" name="f[]" multiple required><button class="chip" name="is" value="yukle">Yükle</button>'
    . '<small>Dosyaları özgün adıyla yükleyebilirsiniz. Tek dosya en çok ' . e(ini_get('upload_max_filesize')) . ', bir seferde ' . e(ini_get('post_max_size')) . '. Hasta verisi yüklemeyin.</small></form>'
    . '<form class="yn-kart" method="post">' . $gizli . '<b>Yeni klasör</b><small>' . e(klasor_etiketi($rel)) . ' içinde</small><input name="ad" placeholder="Klasör adı" required><button class="chip" name="is" value="klasor">Oluştur</button></form>'
    . '<nav class="yn-kart yn-baglanti"><a href="?cop=1">Çöp kutusu' . ($copSayi ? ' (' . $copSayi . ')' : '') . '</a>'
    . (hesap_yonetim_yetkisi() ? '<a href="hesaplar.php">Hesaplar ve yetkiler</a>' : '')
    . (ana_yonetici() ? '<a href="?sifre=1">Ortak asistan ve admin şifresi</a>' : '')
    . '<a href="./">‹ Eğitim</a></nav></aside>';

$q = trim((string)($_GET['q'] ?? ''));
if (trim(kat_katla($q)) === '') $q = '';
$ara = '<form class="yn-ara" method="get" role="search"><label class="search"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>'
    . '<input type="search" name="q" value="' . e($q) . '" placeholder="Bütün dosyalarda ara: ör. hipertansiyon, ESH" aria-label="Dosya ara"></label></form>';
$js = '<script>document.querySelectorAll(".yn-hedef").forEach(function(s){var n=s.closest("form").querySelector(".yn-hedef-not");s.addEventListener("change",function(){var o=s.options[s.selectedIndex];if(n&&o)n.textContent=o.dataset.not||"";});});</script>';

// Arama sonuçları
if ($q !== '') {
    $aranan = kat_katla($q); $sonuc = '';
    $n = 0;
    foreach (array_slice($agac, 1) as $k) if (strpos(kat_katla(son_ad($k)), trim($aranan)) !== false && $n++ < 100) $sonuc .= satir($k, true, $gizli, $agac, $kutup, true);
    foreach (tum_dosyalar() as [$r]) {
        $metin = kat_katla(son_ad($r) . ' ' . sitedeki_ad($r, $kutup));
        if (strpos($metin, trim($aranan)) !== false && $n++ < 100) $sonuc .= satir($r, false, $gizli, $agac, $kutup, true);
    }
    sayfa('Dosya ara', '
  <div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › <a href="yonetim.php">Dosya yönetimi</a> › Arama</div><h1>«' . e($q) . '»</h1>
  <p class="lede">' . ($n ? $n . ' sonuç' . ($n > 100 ? ' (ilk 100 gösteriliyor)' : '') : 'Bu adda dosya ya da klasör yok.') . '</p></div>' . $kutu . '
  <div class="yn">' . $yan . '<div class="yn-ana">' . $ara . '<ul class="yn-liste">' . $sonuc . '</ul></div></div>' . $js);
}

// Ana görünüm: bölümler ve son eklenenler
if ($rel === '') {
    [$klasorler, $dosyalar] = listele('');
    $tum = tum_dosyalar();
    $kart = '';
    foreach (YN_BOLUM as $k => [$baslik, $acik, $sayfaUrl, $sayfaAd]) {
        if (!is_dir(tam_yol($k))) continue;
        $bt = array_filter($tum, fn($x) => strpos($x[0], "$k/") === 0);
        $son = $bt ? max(array_column($bt, 1)) : 0;
        $kart .= '<div class="tile yn-bolum"><b>' . e($baslik) . '</b><span>' . e($acik) . '</span>'
            . '<span class="yn-sayi">' . count($bt) . ' dosya' . ($bt ? ' · ' . boyut(array_sum(array_column($bt, 2))) : '') . ($son ? '<br>son ekleme ' . preg_replace('/ \S+$/u', '', tarih($son)) : '') . '</span>'
            . '<span class="yn-dugme"><a class="chip" href="?y=' . rawurlencode($k) . '">Dosyaları aç</a>'
            . ' <a class="chip" href="' . $sayfaUrl . '">' . e($sayfaAd) . ' ›</a></span></div>';
    }
    usort($tum, fn($a, $b) => $b[1] <=> $a[1]);
    $son = '';
    foreach (array_slice($tum, 0, 8) as [$r]) $son .= satir($r, false, $gizli, $agac, $kutup, true);
    $diger = '';
    foreach ($klasorler as $k) if (!isset(YN_BOLUM[$k])) $diger .= satir($k, true, $gizli, $agac, $kutup);
    foreach ($dosyalar as $f) $diger .= satir($f, false, $gizli, $agac, $kutup);
    sayfa('Dosya yönetimi', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Dosya yönetimi</div>
    <h1>Dosya yönetimi</h1>
    <p class="lede">Eğitim sayfalarındaki bütün dosyalar burada. Bir bölüme girip yükleyin; dosya o sayfada kendiliğinden görünür. Silinen her şey önce çöp kutusuna gider.</p>
  </div>' . $kutu . '
  <div class="yn">' . $yan . '<div class="yn-ana">' . $ara . '
    <div class="grid yn-bolumler">' . $kart . '</div>
    <h2 class="yn-baslik">Son eklenenler</h2>
    <ul class="yn-liste">' . ($son !== '' ? $son : '<li class="yn-bos">Henüz dosya yok.</li>') . '</ul>'
    . ($diger !== '' ? '<h2 class="yn-baslik">Diğer klasörler ve dosyalar</h2><p class="yn-not">' . e(yer_notu('')) . '</p><ul class="yn-liste">' . $diger . '</ul>' : '') . '
  </div></div>' . $js);
}

// Klasör görünümü
[$klasorler, $dosyalar] = listele($rel);
$liste = '';
foreach ($klasorler as $k) $liste .= satir("$rel/$k", true, $gizli, $agac, $kutup);
foreach ($dosyalar as $f) $liste .= satir("$rel/$f", false, $gizli, $agac, $kutup);
if ($liste === '') $liste = '<li class="yn-bos">Bu klasör boş.</li>';
$sayfaBag = isset(YN_BOLUM[$bolum]) ? ' <a href="' . YN_BOLUM[$bolum][2] . '">' . e(YN_BOLUM[$bolum][3]) . ' sayfasını aç ›</a>' : '';
$ipucu = '';
if ($bolum === 'Videolar' && count(explode('/', $rel)) === 2) $ipucu = ' Sıra ve başlık dosya adından okunur; kalın yazı videonun sitedeki adıdır. Düzeltmek için Eğitim videoları sayfasında «Başlığı düzenle».';
if ($kutupTur) $ipucu = ' Kalın yazı sunumun kütüphanedeki başlığıdır. Kaydı olmayan dosyalar kütüphanede «Yeni eklenenler» altına düşer; bunun yerine Sunum ekle formunu kullanın.';

sayfa(son_ad($rel) . ' · Dosya yönetimi', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › ' . str_replace('>Dosyalar<', '>Dosya yönetimi<', kirinti($rel, 'yonetim.php')) . '</div>
    <h1>' . e(son_ad($rel)) . '</h1>
    <p class="lede">' . e(yer_notu($rel) . $ipucu) . $sayfaBag . '</p>
  </div>' . $kutu . '
  <div class="yn">' . $yan . '<div class="yn-ana">' . $ara . '<ul class="yn-liste">' . $liste . '</ul>'
    . ($rel !== '' ? '<p><a class="chip" href="?y=' . rawurlencode(dirname($rel) === '.' ? '' : dirname($rel)) . '">‹ ' . e(dirname($rel) === '.' ? 'Dosya yönetimi' : son_ad(dirname($rel))) . '</a></p>' : '') . '
  </div></div>' . $js);
