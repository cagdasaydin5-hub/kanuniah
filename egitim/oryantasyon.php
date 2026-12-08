<?php
// Oryantasyon: yeni başlayan asistanların ilk 4 haftası ve oryantasyon sunumları (giriş gerekli).
//   Bloklar: Evde Sağlık + GETAT (2 hafta), Obezite Polikliniği (1 hafta), Aşı ve Aile Hekimliği Polikliniği (1 hafta).
//   Sıra kişiye göre otomatik seçilir: bir poliklinikte aynı gün en fazla POL_SINIR kişi.
//   Yönetici bir kişinin sırasını elle de sabitleyebilir; sabit sıralar önce yerleşir, otomatikler başlangıç tarihine göre dizilir.
// Veri depoda değil, sunucuda durur: egitim/arsiv/.oryantasyon.json. Sunumlar: egitim/arsiv/Oryantasyon/.
require __DIR__ . '/ortak.php';
giris_sart();
arsiv_hazirla();

const OR_JSON = ARSIV . '/.oryantasyon.json';
const OR_KLASOR = 'Oryantasyon';
const POL_SINIR = 2;
const BLOK = [
    'E' => ['ad' => 'Evde Sağlık + GETAT', 'hafta' => 2, 'sinir' => 0],
    'O' => ['ad' => 'Obezite Polikliniği', 'hafta' => 1, 'sinir' => POL_SINIR],
    'A' => ['ad' => 'Aşı ve Aile Hekimliği Polikliniği', 'hafta' => 1, 'sinir' => POL_SINIR],
];
const SIRALAR = ['EOA', 'EAO', 'OEA', 'AEO', 'OAE', 'AOE']; // ilki varsayılan

if (!is_dir(tam_yol(OR_KLASOR))) @mkdir(tam_yol(OR_KLASOR), 0755, true);

function or_oku() { $d = is_file(OR_JSON) ? json_decode(file_get_contents(OR_JSON), true) : null; return is_array($d) ? $d + ['kisiler' => []] : ['kisiler' => []]; }
function or_yaz($d) { $d['guncelleme'] = time(); return file_put_contents(OR_JSON, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false; }
function gun_ekle($ymd, $n) { return date('Y-m-d', strtotime(sprintf("%s %+d day", $ymd, $n))); }

// Bir sıranın bloklarını tarihleriyle çıkar: [[kod, bas, son(dahil)], …]
function bloklar($bas, $sira) {
    $out = []; $t = $bas;
    foreach (str_split($sira) as $k) { $n = BLOK[$k]['hafta'] * 7; $out[] = [$k, $t, gun_ekle($t, $n - 1)]; $t = gun_ekle($t, $n); }
    return $out;
}
// Sınırlı birimlerde gün gün doluluk; $ekle verilirse sayar, yoksa aşımı döndürür.
function asim(&$dol, $bl, $ekle = false) {
    $a = 0;
    foreach ($bl as [$k, $b, $s]) {
        if (!BLOK[$k]['sinir']) continue;
        for ($t = $b; $t <= $s; $t = gun_ekle($t, 1)) {
            if (date('N', strtotime($t)) > 5) continue; // hafta sonu sayılmaz
            if ($ekle) $dol[$k][$t] = ($dol[$k][$t] ?? 0) + 1;
            else $a += max(0, ($dol[$k][$t] ?? 0) + 1 - BLOK[$k]['sinir']);
        }
    }
    return $a;
}
// Herkesin sırasını hesapla: sabitler önce, otomatikler başlangıç tarihine göre ilk uyan sırayı alır.
function planla($kisiler) {
    usort($kisiler, function ($x, $y) { return [$x['bas'], $x['ad']] <=> [$y['bas'], $y['ad']]; });
    $dol = [];
    foreach ($kisiler as &$k) if ($k['sira'] !== 'oto') { $k['hesap'] = $k['sira']; $k['asim'] = asim($dol, bloklar($k['bas'], $k['sira'])); asim($dol, bloklar($k['bas'], $k['sira']), true); }
    unset($k);
    foreach ($kisiler as &$k) {
        if ($k['sira'] !== 'oto') continue;
        $en = null;
        foreach (SIRALAR as $s) { $a = asim($dol, bloklar($k['bas'], $s)); if ($en === null || $a < $en[1]) $en = [$s, $a]; if ($a === 0) break; }
        $k['hesap'] = $en[0]; $k['asim'] = $en[1];
        asim($dol, bloklar($k['bas'], $en[0]), true);
    }
    unset($k);
    return $kisiler;
}
// İş günü sonu: blok hafta sonunda biterse önceki Cuma
function is_sonu($ymd) { while (date('N', strtotime($ymd)) > 5) $ymd = gun_ekle($ymd, -1); return $ymd; }
function t($ymd) { return tarih(strtotime($ymd)); }

$mesaj = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && rol() === 'yonetici') {
    csrf_dogrula();
    $d = or_oku();
    $is = $_POST['is'] ?? '';
    if ($is === 'ekle') {
        $ad = trim(preg_replace('/\s+/u', ' ', $_POST['ad'] ?? ''));
        $resmi = $_POST['resmi'] ?? '';
        $bas = $_POST['bas'] ?? '';
        $sira = in_array($_POST['sira'] ?? '', SIRALAR, true) ? $_POST['sira'] : 'oto';
        if ($ad === '' || mb_strlen($ad) > 80) $mesaj = 'Ad girin.';
        elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $resmi) || !strtotime($resmi)) $mesaj = 'Resmi başlangıç tarihini seçin.';
        elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas) || !strtotime($bas)) $mesaj = 'Oryantasyon başlangıç tarihini seçin.';
        else { $d['kisiler'][] = ['id' => bin2hex(random_bytes(4)), 'ad' => $ad, 'resmi' => $resmi, 'bas' => $bas, 'sira' => $sira]; $mesaj = or_yaz($d) ? "$ad eklendi." : 'Kaydedilemedi.'; }
    } elseif ($is === 'sira' || $is === 'sil') {
        $id = $_POST['id'] ?? '';
        foreach ($d['kisiler'] as $i => $k) if ($k['id'] === $id) {
            if ($is === 'sil') { unset($d['kisiler'][$i]); $d['kisiler'] = array_values($d['kisiler']); $mesaj = "{$k['ad']} programdan çıkarıldı."; }
            else {
                $s = $_POST['sira'] ?? 'oto'; $d['kisiler'][$i]['sira'] = in_array($s, SIRALAR, true) ? $s : 'oto';
                $resmi = $_POST['resmi'] ?? '';
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $resmi) && strtotime($resmi)) $d['kisiler'][$i]['resmi'] = $resmi;
                $mesaj = "{$k['ad']} için kaydedildi.";
            }
            if (!or_yaz($d)) $mesaj = 'Kaydedilemedi.';
        }
    } elseif ($is === 'dosya_sil') {
        $f = basename((string)($_POST['f'] ?? ''));
        $yol = tam_yol(OR_KLASOR) . "/$f";
        if ($f === '' || $f[0] === '.' || !is_file($yol)) $mesaj = 'Dosya bulunamadı.';
        else {
            $cop = date('Ymd-His') . '.' . rtrim(strtr(base64_encode(OR_KLASOR . "/$f"), '+/', '-_'), '=');
            $mesaj = @rename($yol, COP . "/$cop") ? "Çöpe taşındı: $f (Dosya yönetimindeki çöp kutusundan geri alınabilir.)" : 'Silinemedi.';
        }
    } elseif ($is === 'yukle') {
        $f = $_FILES['f'] ?? null; $ok = 0; $red = [];
        foreach ((array)($f['name'] ?? []) as $i => $ad) {
            $temiz = ad_temizle(preg_replace('/[^\p{L}\p{N} ._\-(),;]+/u', ' ', $ad));
            if ($f['error'][$i] !== UPLOAD_ERR_OK) { $red[] = "$ad (boyut sınırı ya da yükleme hatası)"; continue; }
            if (!$temiz || !izinli_dosya($temiz)) { $red[] = "$ad (izin verilmeyen tür)"; continue; }
            $hedef = tam_yol(OR_KLASOR) . "/$temiz";
            for ($n = 2; is_file($hedef); $n++) $hedef = tam_yol(OR_KLASOR) . '/' . preg_replace('/(\.[^.]+)$/', " ($n)$1", $temiz);
            if (move_uploaded_file($f['tmp_name'][$i], $hedef)) $ok++; else $red[] = $ad;
        }
        $mesaj = "Yüklenen sunum: $ok" . ($red ? '. Yüklenemeyen: ' . implode(', ', $red) : '');
    }
}

$d = or_oku();
$plan = planla($d['kisiler']);
$bugun = date('Y-m-d');
$yon = rol() === 'yonetici';
$sec = function ($secili) {
    $h = '<option value="oto"' . ($secili === 'oto' ? ' selected' : '') . '>Otomatik</option>';
    foreach (SIRALAR as $s) $h .= '<option value="' . $s . '"' . ($secili === $s ? ' selected' : '') . '>' . e(implode(' → ', array_map(function ($k) { return BLOK[$k]['ad']; }, str_split($s)))) . '</option>';
    return $h;
};

// Bu hafta kim nerede
$simdi = []; $suren = ''; $biten = ''; $uyari = [];
foreach ($plan as $k) {
    $bl = bloklar($k['bas'], $k['hesap']);
    $son = is_sonu(end($bl)[2]);
    $hucre = '';
    foreach ($bl as $i => [$kod, $b, $s]) {
        $su = $b <= $bugun && $bugun <= $s;
        if ($su) $simdi[$kod][] = $k['ad'];
        $metin = '<span class="ak-et">' . ($i + 1) . '. blok</span>' . e(BLOK[$kod]['ad']) . '<br><small class="muted">' . e(t($b)) . ' – ' . e(t(is_sonu($s))) . '</small>';
        $hucre .= '<td>' . ($su ? "<b>$metin</b>" : $metin) . '</td>';
    }
    if ($k['asim']) $uyari[] = $k['ad'];
    $resmi_t = $k['resmi'] ?? $k['bas'];
    $islem = $yon ? '<td><form method="post" class="chips"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="id" value="' . e($k['id']) . '">'
        . '<input type="date" name="resmi" value="' . e($resmi_t) . '" aria-label="Resmi başlangıç tarihi">'
        . '<select name="sira" aria-label="Sıra">' . $sec($k['sira']) . '</select><button class="chip" name="is" value="sira">Kaydet</button>'
        . '<button class="chip" name="is" value="sil">Sil</button></form></td>' : '';
    $satir = '<tr' . ($son < $bugun ? ' class="done"' : '') . '><td><b>' . e($k['ad']) . '</b>' . ($k['asim'] ? ' <small>(poliklinik sınırı aşılıyor)</small>' : '') . '</td><td>' . e(t($resmi_t)) . '</td>' . $hucre . $islem . '</tr>';
    if ($son < $bugun) $biten = $satir . $biten; else $suren .= $satir;
}
$bas = '<thead><tr><th>Ad</th><th>Resmi başlangıç</th><th>1. blok</th><th>2. blok</th><th>3. blok</th>' . ($yon ? '<th>Sıra</th>' : '') . '</tr></thead>';
$tablo = $suren !== '' ? '<div class="tablewrap"><table class="asi">' . $bas . '<tbody>' . $suren . '</tbody></table></div>' : '<p class="empty">Şu an oryantasyonda kimse yok.</p>';
$eski = $biten !== '' ? '<details class="kat"><summary><b>Tamamlananlar</b></summary><div class="tablewrap"><table class="asi">' . $bas . '<tbody>' . $biten . '</tbody></table></div></details>' : '';

$kart = '';
if ($simdi) {
    $kart = '<div class="ak-kart"><div class="ak-kart-bas"><b>Bu hafta</b><span class="muted">' . e(t($bugun)) . '</span></div>';
    foreach (BLOK as $kod => $b) $kart .= '<p><span class="ak-et">' . e($b['ad']) . '</span>' . e(isset($simdi[$kod]) ? implode(', ', $simdi[$kod]) : '—') . '</p>';
    $kart .= '</div>';
}

// Sunumlar
[, $dosyalar] = listele(OR_KLASOR);
$sun = '';
foreach ($dosyalar as $f) {
    $r = OR_KLASOR . "/$f";
    $sun .= '<tr><td><a href="dosyalar.php?d=' . rawurlencode($r) . '">' . e(preg_replace('/\.[^.]+$/', '', $f)) . '</a></td><td class="mono">' . e(strtoupper(uzanti($f))) . ' · ' . boyut(filesize(tam_yol($r))) . '</td><td><a href="dosyalar.php?d=' . rawurlencode($r) . '&amp;indir=1">indir</a>' . ($yon ? ' <form method="post" style="display:inline"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="f" value="' . e($f) . '"><button class="chip" name="is" value="dosya_sil" onclick="return confirm(\'' . e(addslashes($f)) . ' silinsin mi? Çöp kutusundan geri alınabilir.\')">sil</button></form>' : '') . '</td></tr>';
}
$sun = $sun !== '' ? '<div class="tablewrap"><table class="asi dosya"><tbody>' . $sun . '</tbody></table></div>' : '<p class="empty">Henüz sunum eklenmedi.</p>';

$form = '';
if ($yon) {
    $form = '<div class="yonetim-ust">'
        . '<form method="post"><input type="hidden" name="t" value="' . csrf() . '"><b>Yeni başlayan ekle</b>'
        . '<input name="ad" placeholder="Ad Soyad" required maxlength="80">'
        . '<label class="al">Resmi başlangıç<input type="date" name="resmi" required aria-label="Resmi başlangıç tarihi"></label>'
        . '<label class="al">Oryantasyon başlangıcı<input type="date" name="bas" required aria-label="Oryantasyon başlangıç tarihi"></label>'
        . '<select name="sira" aria-label="Sıra">' . $sec('oto') . '</select><button class="chip" name="is" value="ekle">Ekle</button>'
        . '<small>Resmi başlangıç asistanlığın başladığı tarihtir; oryantasyon programı farklı bir günde başlayabilir. Otomatik sırada bir poliklinikte aynı gün en fazla ' . POL_SINIR . ' kişi olur; sırayı elle de seçebilirsiniz.</small></form>'
        . '<form method="post" enctype="multipart/form-data"><input type="hidden" name="t" value="' . csrf() . '"><b>Sunum yükle</b>'
        . '<input type="file" name="f[]" multiple required><button class="chip" name="is" value="yukle">Yükle</button>'
        . '<small>Silmek ya da yeniden adlandırmak için <a href="yonetim.php?y=' . rawurlencode(OR_KLASOR) . '">klasörü yönetin</a>.</small></form></div>';
}
$kutu = $mesaj ? '<p class="callout" role="status">' . e($mesaj) . '</p>' : '';
$uy = $uyari && $yon ? '<p class="callout">Poliklinik sınırı aşılıyor: ' . e(implode(', ', $uyari)) . '. Başlangıç tarihini ya da sırayı değiştirin.</p>' : '';

sayfa('Oryantasyon', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Oryantasyon</div>
    <h1>Oryantasyon</h1>
    <p class="lede">Kliniğe yeni başlayan asistanların 4 haftalık uyum eğitimi: 2 hafta Evde Sağlık ve GETAT, 1 hafta Obezite Polikliniği, 1 hafta Aşı ve Aile Hekimliği Polikliniği. Sıra kişiye göre değişir; bir poliklinikte aynı hafta en fazla 2 kişi olur.</p>
  </div>' . $kutu . $uy . $kart . '
  <details class="kat kural" open>
    <summary><b>Kısaca işleyiş</b><span class="c">Ders, mesai, birimler, izin</span></summary>
    <div class="kural-ic">
      <p><span class="ak-et">Ders</span> Salı 08.30, yemekhane yanındaki salon. Katılım zorunludur, yoklama alınır.</p>
      <p><span class="ak-et">Mesai</span> 08.00–08.30 başlar, 16.00\'da biter; bazı birimler 08.00\'de başlar. Öğle arası 12.00–13.00.</p>
      <p><span class="ak-et">Birimler</span> Evde Sağlık, YAŞAM ve GETAT: Kaşüstü, acilin karşısındaki konteynerler. Aşı, Aile Hekimliği ve Sigara Bırakma poliklinikleri: hastane zemin kat. Obezite Merkezi: Numune.</p>
      <p><span class="ak-et">Rotasyon</span> Uyum eğitiminden sonra çalışmaya Evde Sağlık\'ta başlanır; asistanlığın ilk 6 ayı burada geçer ve bu sürede rotasyon yazılmaz. Sonrasında rotasyonlar kıdem sırasına göre planlanır.</p>
      <p><span class="ak-et">İzin</span> Yıllık izin akademik takvim dışında (15 Haziran–15 Eylül), tek seferde ve en fazla 15 gün kullanılır.</p>
    </div>
  </details>
  <h2>Program</h2>' . $tablo . $eski . '
  <h2>Oryantasyon sunumları</h2>' . $sun . '
  <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a> <a class="chip" href="calisma.php">Çalışma listesi</a></p>
  ' . $form);
