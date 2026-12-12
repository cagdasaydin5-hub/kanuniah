<?php
// Aylık "Bu ay neredesiniz?" sorusu: asistanlar her ayın ilk girişinde yerlerini (klinik / rotasyon + bitiş / Eğitim ASM) bildirir.
// Bitişi kesin ve ay sonundan sonra olan rotasyondakilere sorulmaz (ortak.php › ay_sorusu_gerekli).
// Cevap puantaj rotasyon kaydına "asistan beyanı" (kaynak = beyan) olarak yazılır; Asistan listesindeki birim bunu kullanır.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
giris_sart(false, false, true);

function ay_sayfa($govde) {
    sayfa('Bu ay neredesiniz?', '<div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › Bu ay neredesiniz?</div><h1>Bu ay neredesiniz?</h1></div>' . $govde
        . '<p><a class="chip" href="./">‹ Eğitim</a></p>');
}

if (ortak_asistan() || !asistan_sayilir()) {
    ay_sayfa('<p class="callout">Bu soru, kendi adınıza açılmış asistan hesapları içindir.</p>');
}
$d = pt_oku();
$ben = pt_oturum_kisisi($d);
if (!$ben) {
    ay_sayfa('<p class="callout">Hesabınız puantaj listesindeki kaydınızla eşleşmemiş. Başasistan veya puantaj sorumlusuna bildirin.</p>');
}
$kid = $ben['id'];
$zorunlu = ay_sorusu_gerekli();
$hata = '';
$g = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (($_POST['is'] ?? '') === 'gec') {
        $_SESSION['ay_gec'] = true;      // yalnızca bu oturum için; bir sonraki girişte ay içinde yine sorulur
        header('Location: ./');
        exit;
    }
    $g = ['nerede' => (string)($_POST['nerede'] ?? ''), 'nerede_rot' => (string)($_POST['nerede_rot'] ?? ''),
          'r_bas' => (string)($_POST['r_bas'] ?? ''), 'r_bit' => (string)($_POST['r_bit'] ?? ''), 'r_belirsiz' => !empty($_POST['r_belirsiz']),
          'asm_birim' => (string)($_POST['asm_birim'] ?? '')];
    $kim = (string)($_SESSION['kullanici'] ?? '');
    $hata = pt_yaz(function (&$dd) use ($g, $kim, $kid) { return pt_ay_beyan_uygula($dd, $kid, $g, $kim); });
    if ($hata === null || $hata === '') {
        $_SESSION['ay_tamam'] = date('Y-m');
        $_SESSION['ana_mesaj'] = 'Teşekkürler, bu ayki durumunuz kaydedildi.';
        header('Location: ./');
        exit;
    }
    $d = pt_oku();
    $ben = pt_oturum_kisisi($d) ?: $ben;
}

$p = $ben['profil'] ?? [];
// Önceden kayıtlı beyan (açık/en son) forma doldurulur
$vNerede = $g['nerede'] ?? ($p['nerede'] ?? '');
$vRot = $g['nerede_rot'] ?? ($p['nerede_rot'] ?? '');
$vBas = $g['r_bas'] ?? ($p['nerede_bas'] ?? '');
$vBit = $g['r_bit'] ?? ($p['nerede_bit'] ?? '');
$vBel = $g !== null ? !empty($g['r_belirsiz']) : !empty($p['nerede_belirsiz']);
$vAsm = $g['asm_birim'] ?? ($p['asm_birim'] ?? '');
$nerede = '';
foreach (PT_PROFIL_NEREDE as $kod => $ad) {
    $nerede .= '<label class="pf-sec"><input type="radio" name="nerede" value="' . e($kod) . '"' . ($vNerede === $kod ? ' checked' : '') . ' required> ' . e($ad) . '</label>';
}
$rotSec = '<option value="">— rotasyon seçin —</option>';
foreach (PT_ROTASYONLAR as $kod => $info) $rotSec .= '<option value="' . e($kod) . '"' . ($vRot === $kod ? ' selected' : '') . '>' . e($info['ad']) . '</option>';
$asmSec = '<option value="">— seçin —</option>';
foreach (PT_ASM_BIRIMLER as $b) $asmSec .= '<option value="' . e($b) . '"' . ($vAsm === $b ? ' selected' : '') . '>' . e($b) . '</option>';
$sorun = pt_beyan_sorunlar($d, $ben);
$sorunKutu = $sorun ? '<p class="callout">Kayıtlarda dikkat edilmesi gerekenler: ' . e(implode('; ', $sorun)) . '</p>' : '';
$hataKutu = $hata ? '<p class="giris-hata" role="alert">' . e($hata) . '</p>' : '';

ay_sayfa('
<style>
.pf{display:grid;gap:18px;max-width:640px}
.pf fieldset{border:1px solid var(--line);border-radius:var(--radius);padding:14px 16px;margin:0;display:grid;gap:10px;background:var(--surface)}
.pf legend{font-weight:700;padding:0 6px}
.pf input[type=date],.pf select{font:inherit;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink);max-width:100%}
.pf .pf-sec{display:inline-flex;align-items:center;gap:6px;margin-right:16px}
.pf-btn{font:inherit;font-weight:700;padding:11px 18px;border:0;border-radius:8px;background:var(--pine);color:#fff;cursor:pointer}
.pf-gec{font:inherit;padding:11px 14px;border:1px solid var(--line);border-radius:8px;background:transparent;color:var(--ink);cursor:pointer}
</style>
<p class="callout">' . e(pt_tarih_tr(date('Y-m-d'))) . ' tarihi itibarıyla nerede olduğunuzu bildirin. Rotasyondaysanız ne zaman biteceğini yazın; bilmiyorsanız "belirsiz" işaretleyin (gelecek ay yine sorulur). Cevabınız puantaj kaydına işlenir.</p>' . $sorunKutu . $hataKutu . '
<form class="pf" method="post" action="ay-soru.php">
  <input type="hidden" name="t" value="' . csrf() . '">
  <fieldset><legend>Şu an nerede?</legend>
    <div>' . $nerede . '</div>
    <label>Rotasyondaysanız hangisi? <select name="nerede_rot">' . $rotSec . '</select></label>
    <label>Rotasyon başlangıcı <input type="date" name="r_bas" value="' . e($vBas) . '"></label>
    <label>Rotasyon bitişi <input type="date" name="r_bit" value="' . e($vBit) . '"></label>
    <label class="pf-sec"><input type="checkbox" name="r_belirsiz" value="1"' . ($vBel ? ' checked' : '') . '> Bitiş tarihi belirsiz</label>
    <label>Eğitim ASM\'deyseniz birim <select name="asm_birim">' . $asmSec . '</select></label>
  </fieldset>
  <div>
    <button class="pf-btn" type="submit" name="is" value="kaydet">Kaydet</button>
    ' . ($zorunlu ? '<button class="pf-gec" type="submit" name="is" value="gec" formnovalidate>Şimdilik geç</button>' : '') . '
  </div>
</form>');
