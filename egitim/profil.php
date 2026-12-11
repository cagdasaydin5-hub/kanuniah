<?php
// Asistan profil formu: başlangıç tarihi, tamamlanan rotasyonlar, şu anki yer, Eğitim ASM birimi, cep telefonu, T.C. kimlik no.
// Bireysel asistan hesabı şifresini belirleyince buraya yönlenir (ortak.php → profil_gerekli); profili boş mevcut asistanlar
// bir sonraki girişte aynı formu görür. Girilenler onay beklemeden geçerlidir, puantaj kaydına (PUANTAJ_CFG) yazılır ve
// değişiklik kaydı tutulur (pt_profil_uygula). Asistan formu istediği zaman buradan yeniden düzenleyebilir.
// Telefon yalnızca puantaj yetkililerine (admin, başasistan, puantaj sorumlusu) puantaj.php › Kişiler sekmesinde görünür.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
giris_sart(false, false, true);

function profil_sayfa($govde) {
    sayfa('Profilim', '<div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › Profilim</div><h1>Profilim</h1></div>' . $govde
        . '<p><a class="chip" href="./">‹ Eğitim</a></p>');
}

if (ortak_asistan() || !asistan_sayilir()) {
    profil_sayfa('<p class="callout">Profil formu, kendi adınıza açılmış asistan hesapları içindir.'
        . (ortak_asistan() ? ' Ortak asistan hesabıyla giriş yaptınız; <a href="./?cikis=1">çıkış yapıp</a> kendi hesabınızla girin.' : '') . '</p>');
}

$zorunlu = profil_gerekli();       // henüz doldurulmamış ve geçilmemişse
$d = pt_oku();
$ben = pt_oturum_kisisi($d);
if (!$ben && trim((string)($_SESSION['isim'] ?? '')) === '') {
    profil_sayfa('<p class="callout">Hesabınız puantaj listesindeki kaydınızla eşleşmemiş. Başasistan veya puantaj sorumlusuna bildirin.</p>');
}

$hata = '';
$g = null;                        // gönderilen değerler (hata olursa forma geri doldurulur)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (($_POST['is'] ?? '') === 'gec' && $zorunlu) {
        $_SESSION['profil_gec'] = true;
        header('Location: ./');
        exit;
    }
    $g = [
        'baslangic'  => (string)($_POST['baslangic'] ?? ''),
        'tamam'      => (array)($_POST['tamam'] ?? []),
        'bas'        => (array)($_POST['bas'] ?? []),
        'bit'        => (array)($_POST['bit'] ?? []),
        'nerede'     => (string)($_POST['nerede'] ?? ''),
        'nerede_rot' => (string)($_POST['nerede_rot'] ?? ''),
        'r_bas'      => (string)($_POST['r_bas'] ?? ''),
        'r_bit'      => (string)($_POST['r_bit'] ?? ''),
        'r_belirsiz' => !empty($_POST['r_belirsiz']),
        'asm_birim'  => (string)($_POST['asm_birim'] ?? ''),
        'telefon'    => (string)($_POST['telefon'] ?? ''),
        'tc'         => (string)($_POST['tc'] ?? ''),
    ];
    $kim = (string)($_SESSION['kullanici'] ?? '');
    $ilk = $zorunlu;
    $hata = pt_yaz(function (&$dd) use ($g, $kim) {
        $b = pt_oturum_kisisi($dd);
        if (!$b) {
            $kid = pt_kisi_bul_veya_ekle($dd, trim((string)($_SESSION['isim'] ?? '')));
            if (!$kid) return 'Hesabınız puantaj listesindeki kaydınızla eşleşmedi.';
        } else {
            $kid = $b['id'];
        }
        return pt_profil_uygula($dd, $kid, $g, $kim);
    });
    if ($hata === null || $hata === '') {
        $_SESSION['profil_tamam'] = true;
        $_SESSION['ay_tamam'] = date('Y-m');
        $_SESSION['ana_mesaj'] = 'Profil bilgileriniz kaydedildi.';
        header('Location: ' . ($ilk ? './' : 'profil.php'));
        exit;
    }
    $d = pt_oku();
    $ben = pt_oturum_kisisi($d);
}

// Forma gösterilecek değerler: hata sonrası gönderilenler, yoksa kayıtlı olanlar
$kid = $ben['id'] ?? '';
$p = $ben['profil'] ?? [];
$rd = $kid !== '' ? pt_profil_rotasyon_durumu($d, $kid) : pt_profil_rotasyon_durumu(['rotasyonlar' => []], '');
$kilitBas = $ben && trim((string)($ben['baslangic'] ?? '')) !== '' && ($ben['baslangic_kaynak'] ?? '') !== 'profil';
$vBas = $g['baslangic'] ?? ($ben['baslangic'] ?? '');
$vNerede = $g['nerede'] ?? ($p['nerede'] ?? '');
$vNRot = $g['nerede_rot'] ?? ($p['nerede_rot'] ?? '');
$vRBas = $g['r_bas'] ?? ($p['nerede_bas'] ?? '');
$vRBit = $g['r_bit'] ?? ($p['nerede_bit'] ?? '');
$vRBel = $g !== null ? !empty($g['r_belirsiz']) : !empty($p['nerede_belirsiz']);
$vAsm = $g['asm_birim'] ?? ($p['asm_birim'] ?? '');
$vTc = $g['tc'] ?? (string)($ben['tc'] ?? '');
$vTel = $g['telefon'] ?? (isset($p['telefon']) ? pt_telefon_goster($p['telefon']) : '');

$rot = '';
foreach (PT_ROTASYONLAR as $kod => $info) {
    $k = $rd[$kod]['kilitli'];
    if ($k) {
        $tar = [];
        foreach ($k as $r) $tar[] = pt_tarih_tr($r['bas']) . ' – ' . pt_tarih_tr($r['plan_bitis']);
        $rot .= '<tr><td><span class="pt-rozet tamam">✓</span></td><td><b>' . e($info['ad']) . '</b></td>'
            . '<td colspan="2" class="muted">Puantaj kaydında: ' . e(implode(', ', $tar)) . ' <small>(değişiklik için puantaj sorumlusuna bildirin)</small></td></tr>';
        continue;
    }
    $pr = $rd[$kod]['profil'];
    $isaret = $g !== null ? !empty($g['tamam'][$kod]) : (bool)$pr;
    $b = $g !== null ? (string)($g['bas'][$kod] ?? '') : ($pr['bas'] ?? '');
    $s = $g !== null ? (string)($g['bit'][$kod] ?? '') : ($pr['plan_bitis'] ?? '');
    $rot .= '<tr><td><input type="checkbox" name="tamam[' . e($kod) . ']" value="1" id="t-' . e($kod) . '"' . ($isaret ? ' checked' : '') . ' aria-label="' . e($info['ad']) . ' tamamlandı"></td>'
        . '<td><label for="t-' . e($kod) . '"><b>' . e($info['ad']) . '</b> <small class="muted">(' . $info['ay'] . ' ay)</small></label></td>'
        . '<td><input type="date" name="bas[' . e($kod) . ']" value="' . e($b) . '" aria-label="' . e($info['ad']) . ' başlangıç"></td>'
        . '<td><input type="date" name="bit[' . e($kod) . ']" value="' . e($s) . '" aria-label="' . e($info['ad']) . ' bitiş"></td></tr>';
}

$nerede = '';
foreach (PT_PROFIL_NEREDE as $kod => $ad) {
    $nerede .= '<label class="pf-sec"><input type="radio" name="nerede" value="' . e($kod) . '"' . ($vNerede === $kod ? ' checked' : '') . ' required> ' . e($ad) . '</label>';
}
$rotSec = '<option value="">— rotasyon seçin —</option>';
foreach (PT_ROTASYONLAR as $kod => $info) $rotSec .= '<option value="' . e($kod) . '"' . ($vNRot === $kod ? ' selected' : '') . '>' . e($info['ad']) . '</option>';
$asmSec = '<option value="">— seçin —</option>';
foreach (PT_ASM_BIRIMLER as $b) $asmSec .= '<option value="' . e($b) . '"' . ($vAsm === $b ? ' selected' : '') . '>' . e($b) . '</option>';

$ust = $zorunlu
    ? '<p class="callout">Hoş geldiniz! Devam etmeden önce lütfen bu tek sayfalık formu doldurun. Bilgileriniz puantaj ve rotasyon kaydına işlenir; sonradan <b>Profilim</b> sayfasından düzenleyebilirsiniz.</p>'
    : '<p class="callout">Buradaki değişiklikler puantaj ve rotasyon kaydına doğrudan işlenir ve değişiklik kaydı tutulur.</p>';
$hataKutu = $hata ? '<p class="giris-hata" role="alert">' . e($hata) . '</p>' : '';
$guncel = !empty($p['tarih']) ? '<p class="muted"><small>Son güncelleme: ' . e(date('d.m.Y H:i', (int)$p['tarih'])) . '</small></p>' : '';

profil_sayfa('
<style>
.pf{display:grid;gap:22px;max-width:760px}
.pf fieldset{border:1px solid var(--line);border-radius:var(--radius);padding:14px 16px;margin:0;display:grid;gap:10px;background:var(--surface)}
.pf legend{font-weight:700;padding:0 6px}
.pf input[type=date],.pf input[type=tel],.pf input[type=text],.pf select{font:inherit;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink);max-width:100%}
.pf table{width:100%;border-collapse:collapse}
.pf td,.pf th{padding:6px 8px;text-align:left;vertical-align:middle;border-bottom:1px solid var(--line)}
.pf .pf-sec{display:inline-flex;align-items:center;gap:6px;margin-right:16px}
.pf .tablewrap{overflow-x:auto}
.pf-btn{font:inherit;font-weight:700;padding:11px 18px;border:0;border-radius:8px;background:var(--pine);color:#fff;cursor:pointer}
.pf-gec{font:inherit;padding:11px 14px;border:1px solid var(--line);border-radius:8px;background:transparent;color:var(--ink);cursor:pointer}
</style>
' . $ust . $hataKutu . '
<form class="pf" method="post" action="profil.php">
  <input type="hidden" name="t" value="' . csrf() . '">
  <fieldset><legend>Başlangıç tarihi</legend>
    <label>Asistanlığa başlama tarihi ' . ($kilitBas ? '<small class="muted">(puantaj kaydında kayıtlı; değişiklik için puantaj sorumlusuna bildirin)</small>' : '') . '<br>
      <input type="date" name="baslangic" value="' . e($vBas) . '"' . ($kilitBas ? ' readonly' : ' required') . '></label>
  </fieldset>

  <fieldset><legend>Tamamladığınız rotasyonlar</legend>
    <small class="muted">Tamamladıklarınızı işaretleyip tarih aralığını girin. Henüz yapmadıklarınızı boş bırakın.</small>
    <div class="tablewrap"><table><thead><tr><th></th><th>Rotasyon</th><th>Başlangıç</th><th>Bitiş</th></tr></thead><tbody>' . $rot . '</tbody></table></div>
  </fieldset>

  <fieldset><legend>Şu an nerede?</legend>
    <div>' . $nerede . '</div>
    <label>Rotasyondaysanız hangisi? <select name="nerede_rot">' . $rotSec . '</select></label>
    <label>Rotasyon başlangıcı <input type="date" name="r_bas" value="' . e($vRBas) . '"></label>
    <label>Rotasyon bitişi <input type="date" name="r_bit" value="' . e($vRBit) . '"></label>
    <label class="pf-sec"><input type="checkbox" name="r_belirsiz" value="1"' . ($vRBel ? ' checked' : '') . '> Bitiş tarihi belirsiz</label>
    <small class="muted">Rotasyondaysanız başlangıç ve (biliyorsanız) bitiş tarihini yazın; bilmiyorsanız "belirsiz" işaretleyin. Belirsiz olanlara her ay başında tekrar sorulur.</small>
  </fieldset>

  <fieldset><legend>Eğitim ASM birimi</legend>
    <label>Rotasyonunu yapacağınız ya da yaptığınız ASM <select name="asm_birim">' . $asmSec . '</select></label>
    <small class="muted">Şu an Eğitim ASM\'deyseniz zorunludur; değilse yapacağınız ya da yaptığınız birimi seçebilirsiniz.</small>
  </fieldset>

  <fieldset><legend>T.C. kimlik no</legend>
    <label>T.C. kimlik numaranız <input type="text" name="tc" value="' . e($vTc) . '" inputmode="numeric" pattern="[0-9]{11}" minlength="11" maxlength="11" autocomplete="off" required></label>
    <small class="muted">11 hane. Yalnızca admin, başasistan, puantaj sorumlusu ve hocalar görebilir; Asistan listesinde kullanılır.</small>
  </fieldset>

  <fieldset><legend>Cep telefonu</legend>
    <label>Cep telefonu <input type="tel" name="telefon" value="' . e($vTel) . '" placeholder="05XX XXX XX XX" inputmode="tel" autocomplete="tel" maxlength="20" required></label>
    <small class="muted">Telefon numaranız yalnızca admin, başasistan ve puantaj sorumlusu tarafından görülebilir.</small>
  </fieldset>
  ' . $guncel . '
  <div>
    <button class="pf-btn" type="submit" name="is" value="kaydet">' . ($zorunlu ? 'Kaydet ve devam et' : 'Kaydet') . '</button>
    ' . ($zorunlu ? '<button class="pf-gec" type="submit" name="is" value="gec" formnovalidate>Şimdilik geç</button>' : '') . '
  </div>
</form>');
