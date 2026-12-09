<?php
// Asistan profil formu: asistanlık başlangıcı, tamamlanan rotasyonlar, şu anki yer.
// Yalnızca bireysel "asistan" yetkili hesaplar içindir; girilenler onaysız doğrudan puantaj kaydına işlenir
// (puantaj sorumlusu / başasistan / admin puantaj sayfasında görüp düzeltir). Mantık: puantaj-motor.php (pt_profil_*).
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
giris_sart(false, false, true);
if (!asistan_profilli_hesap()) { header('Location: ./'); exit; }

$kul = (string)($_SESSION['kullanici'] ?? '');
$isim = trim((string)($_SESSION['isim'] ?? ''));
$bugun = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (($_POST['is'] ?? '') === 'atla') {
        $_SESSION['profil_atla'] = 1;     // yalnızca bu oturum; profil boşsa bir sonraki girişte yine sorulur
        header('Location: ./');
        exit;
    }
}

$d = pt_oku();
[$ix] = pt_profil_kisi_bul($d, $kul, $isim);     // $d bu sayfada yalnızca okunur; kaydı pt_yaz yapar
$kisi = $ix === null ? null : $d['asistanlar'][$ix];
$mesaj = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $g = ['ad' => (string)($_POST['ad'] ?? ''), 'baslangic' => (string)($_POST['baslangic'] ?? ''), 'rot' => [],
          'nerede' => (string)($_POST['nerede'] ?? ''), 'nerede_rot' => (string)($_POST['nerede_rot'] ?? ''), 'nerede_asm' => (string)($_POST['nerede_asm'] ?? '')];
    foreach (PT_ROTASYONLAR as $kod => $_) {
        $r = $_POST['r'][$kod] ?? [];
        $g['rot'][$kod] = ['tam' => !empty($r['tam']), 'bas' => (string)($r['bas'] ?? ''), 'bit' => (string)($r['bit'] ?? '')];
    }
    $zaman = time();
    if (!is_writable(PUANTAJ_CFG) && (is_file(PUANTAJ_CFG) || !is_writable(dirname(PUANTAJ_CFG)))) {
        $mesaj = 'Kayıt dosyasına şu an yazılamıyor. Yöneticiye bildirin.';
    } else {
        [$ok, $mesaj] = pt_yaz(function (&$dd) use ($kul, $isim, $g, $zaman) { return pt_profil_kaydet($dd, $kul, $isim, $g, $zaman); });
        if ($ok && !pt_profil_dolu_mu(pt_oku(), $kul)) { $ok = false; $mesaj = 'Profil kaydedilemedi (kayıt dosyası yazılamadı ya da bozuk). Yöneticiye bildirin.'; }
        if ($ok) {
            $_SESSION['profil_ok'] = 1;
            $_SESSION['ana_mesaj'] = $mesaj;
            header('Location: ./');
            exit;
        }
    }
    $f = $g;     // hata: form girilen değerlerle yeniden gösterilir
} else {
    // Mevcut kayıttan doldur
    $p = $kisi['profil'] ?? [];
    $f = ['ad' => '', 'baslangic' => $kisi['baslangic'] ?? '', 'rot' => [], 'nerede' => $p['nerede'] ?? 'klinik',
          'nerede_rot' => $p['nerede_rot'] ?? '', 'nerede_asm' => $p['nerede_asm'] ?? ''];
    foreach (PT_ROTASYONLAR as $kod => $_) $f['rot'][$kod] = ['tam' => false, 'bas' => '', 'bit' => ''];
    foreach ($d['rotasyonlar'] as $r) {
        if (!$kisi || $r['kisi_id'] !== $kisi['id'] || !isset($f['rot'][$r['bolum']]) || ($r['kaynak'] ?? '') !== 'profil') continue;
        $f['rot'][$r['bolum']] = ['tam' => $r['bolum'] !== ($p['nerede_rot'] ?? ''), 'bas' => $r['bas'], 'bit' => $r['plan_bitis']];
    }
}

$t = csrf();
$baskaKayit = [];     // puantaj sorumlusunun (ya da içe aktarmanın) girdiği rotasyonlar: burada değiştirilmez
foreach ($d['rotasyonlar'] as $r) if ($kisi && $r['kisi_id'] === $kisi['id'] && ($r['kaynak'] ?? '') !== 'profil') $baskaKayit[$r['bolum']] = $r;
$sat = '';
foreach (PT_ROTASYONLAR as $kod => $info) {
    $r = $f['rot'][$kod];
    $baska = $baskaKayit[$kod] ?? null;
    $ad = 'r[' . $kod . ']';
    if ($baska) {   // puantaj sorumlusunun girdiği kayıt: burada değiştirilmez
        $sat .= '<tr><td><b>' . e($info['ad']) . '</b> <small class="muted">(' . $info['ay'] . ' ay)</small></td>'
            . '<td colspan="3"><span class="pt-rozet tamam">Puantaj kaydında</span> ' . e(pt_tarih_tr($baska['bas'])) . ' – ' . e(pt_tarih_tr($baska['plan_bitis']))
            . ' <small class="muted">· değiştirmek için puantaj sorumlusuna bildirin</small></td></tr>';
        continue;
    }
    $sat .= '<tr><td><b>' . e($info['ad']) . '</b> <small class="muted">(' . $info['ay'] . ' ay)</small></td>'
        . '<td><label class="al"><input type="checkbox" name="' . $ad . '[tam]" value="1"' . ($r['tam'] ? ' checked' : '') . '> Tamamladım</label></td>'
        . '<td><input type="date" name="' . $ad . '[bas]" value="' . e($r['bas']) . '" max="' . $bugun . '" aria-label="' . e($info['ad']) . ' başlangıç"></td>'
        . '<td><input type="date" name="' . $ad . '[bit]" value="' . e($r['bit']) . '" aria-label="' . e($info['ad']) . ' bitiş"></td></tr>';
}
$rotSec = '<option value="">— rotasyon seçin —</option>';
foreach (PT_ROTASYONLAR as $kod => $info) $rotSec .= '<option value="' . $kod . '"' . ($f['nerede_rot'] === $kod ? ' selected' : '') . '>' . e($info['ad']) . '</option>';
$asmSec = '<option value="">— birim (isteğe bağlı) —</option>';
foreach (PT_ASM_BIRIMLER as $b) $asmSec .= '<option value="' . e($b) . '"' . ($f['nerede_asm'] === $b ? ' selected' : '') . '>' . e($b) . '</option>';
$sec = function ($v) use ($f) { return $f['nerede'] === $v ? ' checked' : ''; };
$adAlani = ($isim === '' && !$kisi)
    ? '<p><label class="al">Ad Soyad <input name="ad" value="' . e($f['ad']) . '" maxlength="80" required autocomplete="name"></label> <small class="muted">Puantaj kaydınız bu adla açılır.</small></p>'
    : '';
$ilkMi = !($kisi['profil']['zaman'] ?? 0);
$not = $ilkMi
    ? '<p class="callout">Girdiğiniz bilgiler onay beklemeden puantaj kaydınıza işlenir; puantaj sorumlusu ve başasistan sonradan kontrol edip düzeltebilir. Boş bıraktığınız rotasyonlar “yapılmadı” sayılır.</p>'
    : '<p class="callout">Son güncelleme: ' . e(date('d.m.Y H:i', (int)$kisi['profil']['zaman'])) . '. Burada yaptığınız değişiklikler yine doğrudan puantaj kaydınıza işlenir.</p>';

sayfa('Asistan profilim', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Asistan profilim</div>
    <h1>Asistan profilim</h1>
    <p class="lede">Hesap: <b>' . e($kul) . '</b>' . ($isim !== '' ? ' (' . e($isim) . ')' : '') . '</p>
  </div>' . $not
  . ($mesaj !== '' ? '<p class="giris-hata" role="alert">' . e($mesaj) . '</p>' : '') . '
  <form method="post" action="profil.php">
    <input type="hidden" name="t" value="' . $t . '">' . $adAlani . '
    <h2>Asistanlık başlangıcı</h2>
    <p><label class="al">Başlangıç tarihi <input type="date" name="baslangic" value="' . e($f['baslangic']) . '" max="' . $bugun . '" required></label></p>
    <h2>Tamamladığım rotasyonlar</h2>
    <p class="sub">Tamamladıklarınızı işaretleyip başlangıç ve bitiş tarihini girin. Şu an rotasyondaysanız onu aşağıdan seçip yalnızca başlangıcını yazın.</p>
    <div class="tablewrap"><table class="asi"><thead><tr><th>Rotasyon</th><th></th><th>Başlangıç</th><th>Bitiş</th></tr></thead><tbody>' . $sat . '</tbody></table></div>
    <h2>Şu an neredeyim?</h2>
    <p><label class="al"><input type="radio" name="nerede" value="klinik"' . $sec('klinik') . ' required> Klinikte (Aile Hekimliği)</label></p>
    <p><label class="al"><input type="radio" name="nerede" value="rotasyon"' . $sec('rotasyon') . '> Rotasyonda <select name="nerede_rot">' . $rotSec . '</select></label></p>
    <p><label class="al"><input type="radio" name="nerede" value="asm"' . $sec('asm') . '> Eğitim ASM’de <select name="nerede_asm">' . $asmSec . '</select></label></p>
    <p><button class="chip" type="submit" name="is" value="kaydet">Kaydet</button></p>
  </form>' . ($ilkMi ? '
  <form method="post" action="profil.php"><input type="hidden" name="t" value="' . $t . '"><button class="chip" name="is" value="atla" formnovalidate>Şimdilik geç</button> <small class="muted">Bir sonraki girişte yine sorulur.</small></form>' : '') . '
  <p><a class="chip" href="./">‹ Eğitim</a></p>');
