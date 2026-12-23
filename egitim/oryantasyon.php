<?php
// Oryantasyon: yeni başlayan asistanların ilk 4 haftası ve oryantasyon sunumları (giriş gerekli).
//   Bloklar: Evde Sağlık + GETAT (2 hafta), Obezite Polikliniği (1 hafta), Aşı ve Aile Hekimliği Polikliniği (1 hafta).
//   Sıra kişiye göre otomatik seçilir: bir poliklinikte aynı gün en fazla POL_SINIR kişi.
//   Yönetici bir kişinin sırasını elle de sabitleyebilir; sabit sıralar önce yerleşir, otomatikler başlangıç tarihine göre dizilir.
// Veri depoda değil, sunucuda durur: egitim/arsiv/.oryantasyon.json. Sunumlar: egitim/arsiv/Oryantasyon/.
if (!defined('PT_TEST_MOD')) {
    require __DIR__ . '/ortak.php';
    giris_sart();
    sahu_engel();
    arsiv_hazirla();
}

require_once __DIR__ . '/puantaj-motor.php';
require_once __DIR__ . '/oryantasyon-motor.php';
if (!defined('PT_TEST_MOD') && !is_dir(tam_yol(OR_KLASOR))) @mkdir(tam_yol(OR_KLASOR), 0755, true);

if (defined('PT_TEST_MOD')) return;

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
    } elseif (in_array($is, ['sira', 'sil', 'oto_haric', 'oto_geri'], true) && strpos((string)($_POST['id'] ?? ''), 'p-') === 0) {
        // Puantajdan otomatik gelen kişi: çıkar / geri al / sıra sabitle (kayıt puantajdadır, burada yalnızca tercih saklanır)
        $id = (string)$_POST['id'];
        $d['haric'] = array_values(array_diff((array)($d['haric'] ?? []), [$id]));
        if ($is === 'sil' || $is === 'oto_haric') { $d['haric'][] = $id; $mesaj = 'Otomatik kayıt oryantasyondan çıkarıldı (aşağıdan geri alınabilir).'; }
        elseif ($is === 'oto_geri') $mesaj = 'Oryantasyon listesine geri alındı.';
        elseif (isset($_POST['sira'])) { $s = $_POST['sira']; $d['oto_ayar'][$id]['sira'] = in_array($s, SIRALAR, true) ? $s : 'oto'; $mesaj = 'Sıra kaydedildi.'; }
        if (!or_yaz($d)) $mesaj = 'Kaydedilemedi.';
    } elseif ($is === 'sira' || $is === 'sil') {
        $id = $_POST['id'] ?? '';
        foreach ($d['kisiler'] as $i => $k) if ($k['id'] === $id) {
            if ($is === 'sil') { unset($d['kisiler'][$i]); $d['kisiler'] = array_values($d['kisiler']); $mesaj = "{$k['ad']} programdan çıkarıldı."; }
            else {
                if (isset($_POST['sira'])) {
                    $s = $_POST['sira'];
                    $d['kisiler'][$i]['sira'] = in_array($s, SIRALAR, true) ? $s : 'oto';
                }
                if (isset($_POST['resmi'])) {
                    $resmi = $_POST['resmi'];
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $resmi) && strtotime($resmi)) $d['kisiler'][$i]['resmi'] = $resmi;
                }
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
$bugun = date('Y-m-d');
$pd = pt_oku();
$plan = planla(or_birlesik($d, $pd, $bugun));
$otoAdaylar = or_oto_adaylar($d, $pd, $bugun);
$haftalar = haftalik_ozet($plan, $bugun);

if (isset($_GET['excel'])) {
    $xlsx = or_excel_uret($plan, $haftalar, $bugun);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="oryantasyon-' . $bugun . '.xlsx"');
    header('Content-Length: ' . strlen($xlsx));
    header('Cache-Control: no-store');
    echo $xlsx;
    exit;
}

$yon = rol() === 'yonetici';
$sec = function ($secili) {
    $h = '<option value="oto"' . ($secili === 'oto' ? ' selected' : '') . '>Otomatik</option>';
    foreach (SIRALAR as $s) $h .= '<option value="' . $s . '"' . ($secili === $s ? ' selected' : '') . '>' . e(implode(' → ', array_map(function ($k) { return BLOK[$k]['ad']; }, str_split($s)))) . '</option>';
    return $h;
};

$kisaBlok = ['E' => 'Evde Sağlık', 'O' => 'Obezite', 'A' => 'Aşı ve AH'];
$siraMenu = function ($id, $secili) use ($kisaBlok) {
    $secenekler = ['oto' => 'Otomatik (otomatik yerleştir)'];
    foreach (SIRALAR as $s) {
        $secenekler[$s] = implode(' → ', array_map(function ($k) use ($kisaBlok) { return $kisaBlok[$k]; }, str_split($s)));
    }
    $butonlar = '';
    foreach ($secenekler as $val => $et) {
        $aktif = $secili === $val;
        $butonlar .= '<button type="submit" name="sira" value="' . e($val) . '"' . ($aktif ? ' class="secili"' : '') . '>'
            . ($aktif ? '✓ ' : '') . e($et) . '</button>';
    }
    return '<details class="or-menu"><summary class="chip">Çalışacağı yer ▾</summary>'
        . '<form method="post" class="or-menu-ic"><input type="hidden" name="t" value="' . csrf() . '">'
        . '<input type="hidden" name="id" value="' . e($id) . '"><input type="hidden" name="is" value="sira">'
        . $butonlar . '</form></details>';
};

// Kişi bazlı program satırları
$suren = ''; $biten = ''; $uyari = [];
foreach ($plan as $k) {
    $bl = bloklar($k['bas'], $k['hesap']);
    $son = is_sonu(end($bl)[2]);
    $hucre = '';
    foreach (hafta_hafta($k['bas'], $k['hesap']) as $i => [$kod, $b, $s]) {
        $su = $b <= $bugun && $bugun <= $s;
        $metin = '<span class="ak-et">' . ($i + 1) . '. hafta</span>' . e(BLOK[$kod]['ad']) . '<br><small class="muted">' . e(t($b)) . ' – ' . e(t(is_sonu($s))) . '</small>';
        $hucre .= '<td>' . ($su ? "<b>$metin</b>" : $metin) . '</td>';
    }
    if ($k['asim']) $uyari[] = $k['ad'];
    $resmi_t = $k['resmi'] ?? $k['bas'];
    $oto = !empty($k['oto']);
    $resmiHucre = $oto
        ? '<td>' . e(t($resmi_t)) . '<br><small class="muted">puantajdan</small></td>'
        : ($yon
        ? '<td><div>' . e(t($resmi_t)) . '</div><form method="post" class="or-tarih-form"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="id" value="' . e($k['id']) . '"><input type="hidden" name="is" value="sira"><input type="date" name="resmi" value="' . e($resmi_t) . '" aria-label="Resmi başlangıç tarihini değiştir" onchange="this.form.submit()"></form></td>'
        : '<td>' . e(t($resmi_t)) . '</td>');
    $islem = $yon
        ? '<td class="or-islem">' . $siraMenu($k['id'], $k['sira']) . '</td>'
          . '<td class="or-sil"><form method="post"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="id" value="' . e($k['id']) . '"><button class="chip sil" name="is" value="sil" onclick="return confirm(\'' . e(addslashes($k['ad'])) . ' programdan çıkarılsın mı?' . ($oto ? ' (Puantaj kaydı silinmez; geri alınabilir.)' : '') . '\')">' . ($oto ? 'Çıkar' : 'Sil') . '</button></form></td>'
        : '';
    $satir = '<tr' . ($son < $bugun ? ' class="done"' : '') . '><td><b>' . e($k['ad']) . '</b>' . ($oto ? ' <span class="ak-et" title="Puantajdaki başlangıç tarihinden otomatik eklendi">otomatik</span>' : '') . ($k['asim'] ? ' <small class="or-uyari">(poliklinik sınırı aşılıyor)</small>' : '') . '</td>' . $resmiHucre . $hucre . $islem . '</tr>';
    if ($son < $bugun) $biten = $satir . $biten; else $suren .= $satir;
}
$bas = '<thead><tr><th>Ad</th><th>Resmi başlangıç</th><th>1. hafta</th><th>2. hafta</th><th>3. hafta</th><th>4. hafta</th>' . ($yon ? '<th>Sıra</th><th></th>' : '') . '</tr></thead>';
$tablo = $suren !== '' ? '<div class="tablewrap or-progwrap"><table class="asi">' . $bas . '<tbody>' . $suren . '</tbody></table></div>' : '<p class="empty">Şu an oryantasyonda kimse yok.</p>';
$eski = $biten !== '' ? '<details class="kat"><summary><b>Tamamlananlar</b></summary><div class="tablewrap or-progwrap"><table class="asi">' . $bas . '<tbody>' . $biten . '</tbody></table></div></details>' : '';

// Haftalık özet satırları (hangi hafta kimler nerede)
$hSatirOlustur = function ($h) {
    $cls = $h['durum'] === 'simdi' ? ' class="siradaki"' : ($h['durum'] === 'gecmis' ? ' class="gecmis"' : '');
    $etiket = $h['durum'] === 'simdi' ? ' <span class="or-etiket">Bu hafta</span>' : '';
    $tds = '<td class="ak-t"><b>' . e($h['aralik']) . '</b>' . $etiket . '</td>';
    foreach (['E', 'O', 'A'] as $kod) {
        $liste = $h['birimler'][$kod];
        $sinirAsimi = BLOK[$kod]['sinir'] > 0 && count($liste) > BLOK[$kod]['sinir'];
        $ic = $liste ? e(implode(', ', $liste)) . ($sinirAsimi ? ' <small class="or-uyari">(sınır aşımı)</small>' : '') : '<span class="muted">—</span>';
        $tds .= '<td data-k="' . e(BLOK[$kod]['ad']) . '"' . (!$liste ? ' class="bos"' : '') . '>' . $ic . '</td>';
    }
    return '<tr' . $cls . '>' . $tds . '</tr>';
};
$hAktif = ''; $hGecmis = ''; $hGecmisSayi = 0;
foreach ($haftalar as $h) {
    if ($h['durum'] === 'gecmis') { $hGecmis = $hSatirOlustur($h) . $hGecmis; $hGecmisSayi++; }
    else $hAktif .= $hSatirOlustur($h);
}
$hBas = '<thead><tr><th>Hafta</th><th>' . e(BLOK['E']['ad']) . '</th><th>' . e(BLOK['O']['ad']) . '</th><th>' . e(BLOK['A']['ad']) . '</th></tr></thead>';
$haftaTablo = $hAktif !== ''
    ? '<div class="tablewrap"><table class="asi ak or-hafta">' . $hBas . '<tbody>' . $hAktif . '</tbody></table></div>'
    : '<p class="empty">Önümüzdeki haftalar için planlanmış oryantasyon yok.</p>';
$haftaGecmis = $hGecmis !== ''
    ? '<details class="kat"><summary><b>Geçmiş haftalar</b><span class="c">' . $hGecmisSayi . ' hafta</span></summary><div class="tablewrap"><table class="asi ak or-hafta">' . $hBas . '<tbody>' . $hGecmis . '</tbody></table></div></details>'
    : '';
// Yönetici paneli: puantajdan otomatik eklenenler ve çıkarılanlar
$otoPanel = '';
if ($yon && $otoAdaylar) {
    $satir = ''; $haricSatir = '';
    foreach ($otoAdaylar as $o) {
        $bit = gun_ekle($o['bas'], OR_GUN - 1);
        $durum = $o['haric'] ? 'Çıkarıldı' : ($bugun < $o['bas'] ? 'Planlandı' : ($bugun <= $bit ? 'Oryantasyonda' : 'Tamamlandı'));
        $form = '<form method="post" style="display:inline"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="id" value="' . e($o['id']) . '">'
            . '<button class="chip' . ($o['haric'] ? '' : ' sil') . '" name="is" value="' . ($o['haric'] ? 'oto_geri' : 'oto_haric') . '">' . ($o['haric'] ? 'Geri al' : 'Çıkar') . '</button></form>';
        $r = '<tr><td><b>' . e($o['ad']) . '</b></td><td>' . e(t($o['bas'])) . '</td><td>' . e(t($bit)) . '</td><td>' . e($durum) . '</td><td>' . $form . '</td></tr>';
        if ($o['haric']) $haricSatir .= $r; else $satir .= $r;
    }
    $otoPanel = '<details class="kat"' . ($satir !== '' ? ' open' : '') . '><summary><b>Puantajdan otomatik eklenenler</b><span class="c">' . count($otoAdaylar) . ' kişi</span></summary>'
        . '<p class="muted"><small>Puantaj kaydında başlangıç tarihi olan aktif asistanlar, başlangıçtan itibaren ilk 4 hafta oryantasyonda sayılır; süre bitince kendiliğinden tamamlananlara geçer. Çıkardığınız kişi puantajdan silinmez.</small></p>'
        . '<div class="tablewrap"><table class="asi"><thead><tr><th>Ad</th><th>Başlangıç</th><th>4. hafta sonu</th><th>Durum</th><th></th></tr></thead><tbody>' . $satir . $haricSatir . '</tbody></table></div></details>';
}
// Asistanın kendi haftası
$benKutu = '';
$benK = pt_oturum_kisisi($pd);
$benIsim = $benK['ad'] ?? trim((string)($_SESSION['isim'] ?? ''));
if ($benIsim !== '') {
    $b = or_benim($plan, $bugun, $benIsim, $benK['id'] ?? '');
    if ($b && $b['durum'] === 'simdi') $benKutu = '<p class="callout" role="status"><b>Oryantasyondasınız: ' . $b['hafta'] . '. hafta</b> · ' . e($b['ad']) . ' · ' . e($b['aralik']) . '<br><small>Oryantasyonunuz ' . e(t($b['bitis'])) . ' tarihinde sona erer.</small></p>';
    elseif ($b && $b['durum'] === 'gelecek') $benKutu = '<p class="callout" role="status"><b>Oryantasyonunuz ' . e(t($b['bas'])) . ' tarihinde başlıyor.</b></p>';
}
$excelBtn = $plan ? '<a class="chip" href="?excel=1">Excel indir (.xlsx)</a>' : '';

// Sunumlar (üstte, Kısaca işleyiş ile aynı kutuda)
[, $dosyalar] = listele(OR_KLASOR);
$sun = '';
foreach ($dosyalar as $f) {
    $r = OR_KLASOR . "/$f";
    $sun .= '<tr><td><a href="dosyalar.php?d=' . rawurlencode($r) . '">' . e(preg_replace('/\.[^.]+$/', '', $f)) . '</a></td><td class="mono">' . e(strtoupper(uzanti($f))) . ' · ' . boyut(filesize(tam_yol($r))) . '</td><td><a href="dosyalar.php?d=' . rawurlencode($r) . '&amp;indir=1">indir</a>' . ($yon ? ' <form method="post" style="display:inline"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="f" value="' . e($f) . '"><button class="chip" name="is" value="dosya_sil" onclick="return confirm(\'' . e(addslashes($f)) . ' silinsin mi? Çöp kutusundan geri alınabilir.\')">sil</button></form>' : '') . '</td></tr>';
}
$sun = $sun !== '' ? '<div class="tablewrap"><table class="asi dosya"><tbody>' . $sun . '</tbody></table></div>' : '<p class="empty">Henüz sunum eklenmedi.</p>';
$sunSayi = count($dosyalar);
$ustOzet = 'Ders, mesai, birimler, izin' . ($sunSayi ? ' · ' . $sunSayi . ' sunum' : '');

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
    ' . metin('oryantasyon.ust', 'Kliniğe yeni başlayan asistanların 4 haftalık uyum eğitimi: 2 hafta Evde Sağlık ve GETAT, 1 hafta Obezite Polikliniği, 1 hafta Aşı ve Aile Hekimliği Polikliniği. Sıra kişiye göre değişir; bir poliklinikte aynı hafta en fazla 2 kişi olur.', 'satir', 'Üst açıklama', 'lede') . '
  </div>' . $kutu . $benKutu . $uy . '
  <details class="kat kural" open>
    <summary><b>Kısaca işleyiş ve sunumlar</b><span class="c">' . e($ustOzet) . '</span></summary>
    <div class="or-ust">
      <div class="kural-ic">
        <h3>Kısaca işleyiş</h3>
        ' . metin('oryantasyon.isleyis', '
        <p><span class="ak-et">Ders</span> Salı 08.30, yemekhane yanındaki salon. Katılım zorunludur, yoklama alınır.</p>
        <p><span class="ak-et">Mesai</span> 08.00–08.30 başlar, 16.00\'da biter; bazı birimler 08.00\'de başlar. Öğle arası 12.00–13.00.</p>
        <p><span class="ak-et">Birimler</span> Evde Sağlık, YAŞAM ve GETAT: Kaşüstü, acilin karşısındaki konteynerler. Aşı, Aile Hekimliği ve Sigara Bırakma poliklinikleri: hastane zemin kat. Obezite Merkezi: Numune.</p>
        <p><span class="ak-et">Rotasyon</span> Uyum eğitiminden sonra çalışmaya Evde Sağlık\'ta başlanır; asistanlığın ilk 4 ayı burada geçer ve bu sürede rotasyon yazılmaz. Sonrasında rotasyonlar kıdem sırasına göre planlanır.</p>
        <p><span class="ak-et">İzin</span> Yıllık izin akademik takvim dışında (15 Haziran–15 Eylül), tek seferde ve en fazla 15 gün kullanılır.</p>
        ', 'blok', 'Kısaca işleyiş') . '
      </div>
      <div class="or-sunum">
        <h3>Oryantasyon sunumları</h3>
        ' . $sun . '
      </div>
    </div>
  </details>
  <div class="or-baslik"><h2>Haftalık özet</h2>' . $excelBtn . '</div>' . $haftaTablo . $haftaGecmis . '
  <h2>Kişi bazlı program</h2>' . $tablo . $eski . $otoPanel . '
  <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a> <a class="chip" href="calisma.php">Çalışma listesi</a>' . ($excelBtn ? ' ' . $excelBtn : '') . '</p>
  ' . $form . '
  <script>document.addEventListener("click",function(e){document.querySelectorAll("details.or-menu[open]").forEach(function(d){if(!d.contains(e.target))d.open=false;});});</script>');
