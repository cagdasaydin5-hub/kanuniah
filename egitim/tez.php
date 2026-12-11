<?php
// Tez takibi (Tıpta ve Diş Hekimliğinde Uzmanlık Eğitimi Yönetmeliği Md. 17/2-d, 19, 20, 21).
//   Asistan : kendi tez sayfası (konu, danışman, tarihler, dosyalar, süre uyarıları)
//   Hoca    : danışmanı olduğu asistanların listesi, geciken izlemler, yaklaşan teslimler, izlem girişi, dosya ve not
//   Admin   : tüm asistanlar; danışmanları değiştirebilir
// Başasistan ve puantaj sorumlusu asistan gibi yalnız kendi tezini görür; ortak hesap göremez. Mantık tez-motor.php'dedir.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
require __DIR__ . '/tez-motor.php';
giris_sart();

function tez_sayfa($govde, $baslik = 'Tez takibi') {
    sayfa($baslik, '<style>
.tz{display:grid;gap:22px;max-width:900px}
.tz fieldset{border:1px solid var(--line);border-radius:var(--radius);padding:14px 16px;margin:0;display:grid;gap:10px;background:var(--surface)}
.tz legend{font-weight:700;padding:0 6px}
.tz label{display:grid;gap:4px}
.tz input[type=date],.tz input[type=text],.tz select,.tz textarea,.tz input[type=file]{font:inherit;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink);max-width:100%;box-sizing:border-box}
.tz textarea{width:100%;min-height:70px}
.tz .iki{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}
.tz .sec{display:inline-flex;align-items:center;gap:6px;margin-right:16px}
.tz-btn{font:inherit;font-weight:700;padding:10px 18px;border:0;border-radius:8px;background:var(--pine);color:#fff;cursor:pointer;justify-self:start}
.tz-uyari{margin:0;padding:9px 12px;border-radius:8px;background:#fbe9e7;color:#8a1c10;font-weight:600}
.tz-uyari.sari{background:#fff4d6;color:#6b4e00}
.tz .muted{color:var(--muted);font-size:13.5px}
.tz-rozet{display:inline-block;padding:1px 8px;border-radius:999px;font-size:12.5px;font-weight:700;border:1px solid var(--line)}
.tz-rozet.gecti{background:#fbe9e7;color:#8a1c10;border-color:#8a1c10}
.tz-rozet.yaklasiyor{background:#fff4d6;color:#6b4e00;border-color:#b58900}
.tz-rozet.tamam{color:var(--pine);border-color:var(--pine)}
.tz-kural{border:1px dashed var(--line);border-radius:8px;padding:10px 12px}
form.tz-satir{display:inline;margin:0}
form.tz-satir button{font:inherit;font-size:13px;border:0;background:none;color:var(--muted);cursor:pointer;text-decoration:underline;padding:0}
</style>' . $govde, $baslik);
}
function tez_geri($bag = './', $ad = '‹ Eğitim') { return '<p><a class="chip" href="' . e($bag) . '">' . $ad . '</a></p>'; }
function tez_basi($alt, $baslik, $lede = '') {
    return '<div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › ' . $alt . '</div><h1>' . e($baslik) . '</h1>' . ($lede !== '' ? '<p class="lede">' . $lede . '</p>' : '') . '</div>';
}
function tez_mesaj_ver($m, $ok = true) { $_SESSION['tez_mesaj'] = [$m, $ok]; }
function tez_mesaj_al() {
    if (empty($_SESSION['tez_mesaj'])) return '';
    [$m, $ok] = $_SESSION['tez_mesaj']; unset($_SESSION['tez_mesaj']);
    return $ok ? '<p class="callout" role="status">' . e($m) . '</p>' : '<p class="giris-hata" role="alert">' . e($m) . '</p>';
}
function tez_rozet($durum) {
    $ad = ['tamam' => 'Tamam', 'gecti' => 'Gecikti', 'yaklasiyor' => 'Yaklaşıyor', 'bekliyor' => 'Bekliyor', 'yok' => 'Hesaplanamıyor'][$durum] ?? $durum;
    return '<span class="tz-rozet ' . e($durum) . '">' . e($ad) . '</span>';
}
function tez_hoca_adi($kul, $hocalar) { return $hocalar[$kul] ?? $kul; }

$pd = pt_oku();
$kim = tz_kim($pd);
if (!$kim) {
    tez_sayfa(tez_basi('Tez takibi', 'Tez takibi') . '<p class="callout">Tez bilgileri yalnızca ilgili asistan, danışmanı olan hoca ve admin tarafından görülebilir.'
        . (ortak_asistan() ? ' Ortak asistan hesabıyla giriş yaptınız; <a href="./?cikis=1">çıkış yapıp</a> kendi hesabınızla girin.' : '')
        . (asistan_sayilir() ? ' Hesabınız puantaj listesindeki kaydınızla eşleşmemiş; başasistan veya puantaj sorumlusuna bildirin.' : '') . '</p>' . tez_geri());
}

$asistanlar = [];
foreach ($pd['asistanlar'] as $a) $asistanlar[(string)$a['id']] = $a;
$hocalar = tz_hoca_hesaplari();
$bugun = date('Y-m-d');

$aid = $kim['rol'] === 'asistan' ? $kim['asistan_id'] : (string)($_GET['a'] ?? '');

// ============================ LİSTE (hoca / admin) ============================
if ($aid === '') {
    $d = tz_oku();
    $satirlar = [];
    foreach ($asistanlar as $id => $a) {
        if (($a['durum'] ?? 'aktif') !== 'aktif') continue;
        $t = tz_tez($d, $id);
        if (!tz_erisim($kim, $t, $id)) continue;
        $h = tz_hesapla($a['baslangic'] ?? '', $t, $bugun);
        $satirlar[] = ['id' => $id, 'a' => $a, 't' => $t, 'h' => $h, 's' => tz_ozet_seviye($h)];
    }
    $agirlik = ['gecti' => 0, 'yaklasiyor' => 1, '' => 2];
    usort($satirlar, function ($x, $y) use ($agirlik) { return [$agirlik[$x['s']], $x['a']['ad']] <=> [$agirlik[$y['s']], $y['a']['ad']]; });

    $geciken = $yaklasan = '';
    foreach ($satirlar as $s) {
        $iz = $s['h']['adimlar']['izlem'] ?? null; $te = $s['h']['adimlar']['teslim'] ?? null;
        $bag = '<a href="tez.php?a=' . rawurlencode($s['id']) . '">' . e($s['a']['ad']) . '</a>';
        if ($iz && $iz['durum'] === 'gecti') $geciken .= '<li>' . $bag . ': ' . e($iz['metin']) . ' (son: ' . e(tz_tr($iz['tarih'])) . ')</li>';
        if ($te && in_array($te['durum'], ['yaklasiyor', 'gecti'], true) && empty($te['gecmis_teslim'])) $yaklasan .= '<li>' . $bag . ': ' . e($te['metin']) . ' (son: ' . e(tz_tr($te['tarih'])) . ')</li>';
    }
    $ozet = ($geciken !== '' ? '<p class="tz-uyari"><b>Geciken izlemler</b></p><ul>' . $geciken . '</ul>' : '')
          . ($yaklasan !== '' ? '<p class="tz-uyari sari"><b>Yaklaşan / geçen teslimler</b></p><ul>' . $yaklasan . '</ul>' : '');

    $t = '';
    foreach ($satirlar as $s) {
        $dan = [];
        foreach ($s['t']['danismanlar'] as $k) $dan[] = tez_hoca_adi($k, $hocalar);
        $rozet = $s['s'] === '' ? '' : tez_rozet($s['s']);
        $t .= '<tr class="' . ($s['s'] === 'gecti' ? 'late' : ($s['s'] === 'yaklasiyor' ? 'soon' : '')) . '"><td><a href="tez.php?a=' . rawurlencode($s['id']) . '"><b>' . e($s['a']['ad']) . '</b></a></td>'
            . '<td>' . e($s['t']['konu'] !== '' ? $s['t']['konu'] : '—') . '</td>'
            . ($kim['rol'] === 'admin' ? '<td>' . e($dan ? implode(', ', $dan) : '—') . '</td>' : '')
            . '<td class="mono">' . e(tz_tr($s['a']['baslangic'] ?? '') ?: '—') . '</td>'
            . '<td class="mono">' . e(tz_tr($s['h']['egitim_bitis']) ?: '—') . '</td>'
            . '<td class="mono">' . e(tz_tr($s['h']['sonraki_izlem']) ?: '—') . '</td>'
            . '<td class="st">' . ($rozet ?: '—') . '</td></tr>';
    }
    if ($t === '') $t = '<tr><td colspan="' . ($kim['rol'] === 'admin' ? 7 : 6) . '">' . ($kim['rol'] === 'admin' ? 'Aktif asistan bulunamadı.' : 'Henüz danışmanı olduğunuz bir asistan yok. Asistanlar tez sayfalarından sizi danışman olarak seçtiğinde burada görünür.') . '</td></tr>';

    tez_sayfa(tez_basi('Tez takibi', $kim['rol'] === 'admin' ? 'Tez takibi · tüm asistanlar' : 'Tez danışmanlığı', 'Danışmanı olduğunuz asistanların tez süreleri, geciken izlemler ve yaklaşan teslimler.')
        . tez_mesaj_al() . $ozet
        . '<div class="tablewrap"><table class="asi"><thead><tr><th>Asistan</th><th>Tez konusu</th>' . ($kim['rol'] === 'admin' ? '<th>Danışman</th>' : '')
        . '<th>Başlangıç</th><th>Eğitim bitişi</th><th>Sonraki izlem</th><th>Durum</th></tr></thead><tbody>' . $t . '</tbody></table></div>'
        . '<p class="muted"><small>Süreler puantajdaki başlangıç tarihinden ve ' . TZ_EGITIM_AY . ' aylık uzmanlık süresinden hesaplanır. Yönetmelik özeti: Md. 17/2-d, 19.</small></p>'
        . tez_geri());
}

// ============================ DETAY ============================
$asistan = $asistanlar[$aid] ?? null;
if (!$asistan) { http_response_code(404); tez_sayfa(tez_basi('Tez takibi', 'Tez takibi') . '<p class="callout">Asistan kaydı bulunamadı.</p>' . tez_geri('tez.php', '‹ Tez takibi')); }
$d0 = tz_oku();
if (!tz_erisim($kim, tz_tez($d0, $aid), $aid)) { http_response_code(403); tez_sayfa(tez_basi('Tez takibi', 'Tez takibi') . '<p class="callout">Bu tez sayfasını görme yetkiniz yok.</p>' . tez_geri('tez.php', '‹ Tez takibi')); }
$bag = 'tez.php' . ($kim['rol'] === 'asistan' ? '' : '?a=' . rawurlencode($aid));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // post_max_size aşılırsa PHP $_POST'u boşaltır; bunu oturum hatasından ayır
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { tez_mesaj_ver('Gönderilen veri çok büyük; dosya sınırı ' . boyut(TZ_DOSYA_MAX) . '.', false); header('Location: ' . $bag); exit; }
    csrf_dogrula();
    $is = (string)($_POST['is'] ?? '');
    $hata = '';
    $ok = 'Kaydedildi.';
    $hata = tz_yaz(function (&$d) use ($is, $aid, $kim, &$ok) {
        $t = tz_tez($d, $aid);
        if (!tz_erisim($kim, $t, $aid)) return 'Bu tez sayfasını değiştirme yetkiniz yok.';
        $h = '';
        switch ($is) {
            case 'kaydet':
                [$temiz, $h] = tz_alanlari_dogrula($_POST);
                if ($h === '') $h = tz_alanlari_uygula($t, $temiz, $kim);
                break;
            case 'danisman':
                $h = tz_danisman_kaydet($t, (array)($_POST['danisman'] ?? []), $kim);
                break;
            case 'izlem_ekle':
                $h = tz_izlem_ekle($t, $kim, $_POST['tarih'] ?? '', $_POST['not'] ?? '');
                $ok = 'İzlem kaydedildi.';
                break;
            case 'izlem_sil': $h = tz_izlem_sil($t, $kim, (string)($_POST['id'] ?? '')); $ok = 'İzlem silindi.'; break;
            case 'not_ekle': $h = tz_not_ekle($t, $kim, $_POST['metin'] ?? ''); $ok = 'Not eklendi.'; break;
            case 'not_sil': $h = tz_not_sil($t, $kim, (string)($_POST['id'] ?? '')); $ok = 'Not silindi.'; break;
            case 'dosya_yukle':
                $f = $_FILES['dosya'] ?? null;
                if (is_array($f) && ($f['error'] ?? 4) === UPLOAD_ERR_OK && !is_uploaded_file((string)$f['tmp_name'])) { $h = 'Dosya yüklenemedi.'; break; }
                $h = tz_dosya_ekle($t, $kim, (string)($_POST['tur'] ?? ''), $f, 'move_uploaded_file');
                $ok = 'Dosya yüklendi.';
                break;
            case 'dosya_sil': $h = tz_dosya_sil($t, $kim, (string)($_POST['id'] ?? '')); $ok = 'Dosya silindi.'; break;
            default: $h = 'Bilinmeyen işlem.';
        }
        if ($h === '') $d['tezler'][$aid] = $t;
        return $h;
    });
    tez_mesaj_ver($hata !== '' && $hata !== null ? $hata : $ok, $hata === '' || $hata === null);
    header('Location: ' . $bag);
    exit;
}

$d = tz_oku();
$t = tz_tez($d, $aid);
$h = tz_hesapla($asistan['baslangic'] ?? '', $t, $bugun);
$tok = '<input type="hidden" name="t" value="' . csrf() . '">';
$danKimler = [];
foreach ($t['danismanlar'] as $k) $danKimler[] = tez_hoca_adi($k, $hocalar);
$hocaMi = $kim['rol'] === 'hoca' || $kim['rol'] === 'admin';

// Uyarılar
$uy = '';
foreach ($h['uyarilar'] as $u) $uy .= '<p class="tz-uyari' . ($u['durum'] === 'yaklasiyor' ? ' sari' : '') . '">' . e($u['metin']) . '</p>';

// Süre tablosu
$adimAd = ['konu' => ['Konu ve danışman', 'Md. 19/2'], 'izlem' => ['Danışman izlemi (3 ayda bir)', 'Md. 17/2-d'], 'teslim' => ['Teslim', 'Md. 19/4'],
           'juri' => ['Jüri incelemesi (teslimden 1 ay)', 'Md. 19/4-5'], 'duzeltme' => ['Düzeltme (6 ay ek süre)', 'Md. 19/6']];
$sure = '';
foreach ($adimAd as $k => [$ad, $md]) {
    if (!isset($h['adimlar'][$k])) continue;
    $a = $h['adimlar'][$k];
    $sure .= '<tr class="' . ($a['durum'] === 'gecti' ? 'late' : ($a['durum'] === 'yaklasiyor' ? 'soon' : ($a['durum'] === 'tamam' ? 'done' : ''))) . '"><td><b>' . e($ad) . '</b><br><small class="muted">' . e($md) . '</small></td>'
        . '<td class="mono">' . e(tz_tr($a['tarih']) ?: '—') . '</td><td class="st">' . tez_rozet($a['durum']) . '</td><td>' . e($a['metin']) . '</td></tr>';
}
if ($t['sonuc'] === 'ret') $sure .= '<tr><td><b>Ret</b><br><small class="muted">Md. 19/7</small></td><td></td><td class="st">' . tez_rozet('gecti') . '</td><td>Tez reddedildi. Tekrar reddedilme ve altı ay içinde teslim edilmemesi durumundaki sonuçlar için resmî metne ve eğitim sorumlusuna bakın.</td></tr>';

// Tez bilgileri formu
$ti = function ($k, $ad) use ($t) { return '<label>' . e($ad) . '<input type="date" name="' . $k . '" value="' . e($t[$k]) . '"></label>'; };
$sonSec = '';
foreach (TZ_SONUCLAR as $k => $ad) $sonSec .= '<option value="' . e($k) . '"' . ($t['sonuc'] === $k ? ' selected' : '') . '>' . e($ad) . '</option>';
$sonucAlani = tz_sonuc_yetkisi($kim)
    ? '<label>Sonuç<select name="sonuc">' . $sonSec . '</select></label>' . $ti('sonuc_tarihi', 'Sonuç tarihi')
    : '<div><b>Sonuç:</b> ' . e(TZ_SONUCLAR[$t['sonuc']] ?? '') . ($t['sonuc_tarihi'] !== '' ? ' · ' . e(tz_tr($t['sonuc_tarihi'])) : '') . '<br><small class="muted">Sonucu yalnızca danışman ve admin girer.</small></div>';
$bilgi = '<form class="tz" method="post" action="' . e($bag) . '">' . $tok . '<input type="hidden" name="is" value="kaydet">
  <fieldset><legend>Tez bilgileri</legend>
    <label>Tez konusu<input type="text" name="konu" value="' . e($t['konu']) . '" maxlength="300"></label>
    <div class="iki">' . $ti('atanma', 'Konu / danışman atanma tarihi') . $ti('plan_teslim', 'Planlanan teslim tarihi') . $ti('teslim', 'Teslim tarihi') . '</div>
  </fieldset>
  <fieldset><legend>Etik kurul</legend>
    <div class="iki">' . $ti('etik_basvuru', 'Başvuru tarihi') . $ti('etik_onay', 'Onay tarihi') . '<label>Karar no<input type="text" name="etik_karar_no" value="' . e($t['etik_karar_no']) . '" maxlength="60"></label></div>
  </fieldset>
  <fieldset><legend>Jüri ve sonuç</legend>
    <label>Jüri (asıl ve yedek üyeler)<textarea name="juri" maxlength="1000">' . e($t['juri']) . '</textarea></label>
    <div class="iki">' . $ti('savunma', 'Savunma tarihi') . $sonucAlani . '</div>
    <div class="iki">' . $ti('duzeltme_son', 'Düzeltme son tarihi') . $ti('duzeltme_teslim', 'Düzeltilmiş tezin teslim tarihi') . '</div>
    <small class="muted">Düzeltme son tarihi boş bırakılırsa sonuç tarihinden 6 ay sonrası kullanılır.</small>
  </fieldset>
  <button class="tz-btn" type="submit">Kaydet</button>
</form>';

// Danışman seçimi
$secForm = '';
$danDegisir = $kim['rol'] === 'admin' || ($kim['rol'] === 'asistan' && !$t['danismanlar']);
if ($danDegisir) {
    $cb = '';
    foreach ($hocalar as $k => $ad) $cb .= '<label class="sec"><input type="checkbox" name="danisman[]" value="' . e($k) . '"' . (in_array($k, $t['danismanlar'], true) ? ' checked' : '') . '> ' . e($ad) . '</label>';
    $secForm = $hocalar
        ? '<form class="tz" method="post" action="' . e($bag) . '">' . $tok . '<input type="hidden" name="is" value="danisman"><div>' . $cb . '</div>'
          . '<button class="tz-btn" type="submit">Danışmanı kaydet</button></form>'
        : '<p class="muted">Henüz tanımlı hoca hesabı yok; admin Hesaplar sayfasından açtığında burada seçilebilir.</p>';
}
$danBolum = '<div class="tz"><fieldset><legend>Danışman' . (count($t['danismanlar']) > 1 ? 'lar' : '') . '</legend>'
    . '<p>' . ($danKimler ? e(implode(', ', $danKimler)) : '<span class="muted">Henüz seçilmedi.</span>') . '</p>'
    . ($danDegisir ? '<small class="muted">En çok ' . TZ_MAX_DANISMAN . ' danışman seçilebilir; hocalar hesaplarındaki adla görünür.' . ($kim['rol'] === 'asistan' ? ' İlk seçimden sonra değişikliği yalnızca admin yapar.' : '') . '</small>' . $secForm
        : '<small class="muted">Danışman değişikliğini yalnızca admin yapabilir (Md. 19/3).</small>')
    . '</fieldset></div>';

// İzlemler
$iz = '';
foreach (array_reverse($t['izlemler']) as $x) {
    $sil = ($kim['rol'] === 'admin' || strcasecmp((string)$x['kim'], $kim['kullanici']) === 0)
        ? '<form class="tz-satir" method="post" action="' . e($bag) . '" onsubmit="return confirm(\'Bu izlem silinsin mi?\')">' . $tok . '<input type="hidden" name="is" value="izlem_sil"><input type="hidden" name="id" value="' . e($x['id']) . '"><button type="submit">sil</button></form>' : '';
    $iz .= '<tr><td class="mono">' . e(tz_tr($x['tarih'])) . '</td><td>' . e($x['not'] !== '' ? $x['not'] : '—') . '</td><td>' . e(tez_hoca_adi($x['kim'], $hocalar)) . '</td><td>' . $sil . '</td></tr>';
}
if ($iz === '') $iz = '<tr><td colspan="4">Henüz izlem girilmedi.</td></tr>';
$izForm = $hocaMi && ($kim['rol'] === 'admin' || tz_danisman_mi($t, $kim['kullanici']))
    ? '<form class="tz" method="post" action="' . e($bag) . '">' . $tok . '<input type="hidden" name="is" value="izlem_ekle"><fieldset><legend>İzlem ekle</legend>'
      . '<div class="iki"><label>İzlem tarihi<input type="date" name="tarih" value="' . e($bugun) . '" max="' . e($bugun) . '" required></label></div>'
      . '<label>Kısa not<textarea name="not" maxlength="1000"></textarea></label><button class="tz-btn" type="submit">İzlemi kaydet</button></fieldset></form>'
    : '<p class="muted">İzlemleri danışmanınız girer.</p>';

// Notlar
$nt = '';
foreach (array_reverse($t['notlar']) as $x) {
    $sil = ($kim['rol'] === 'admin' || strcasecmp((string)$x['kim'], $kim['kullanici']) === 0)
        ? '<form class="tz-satir" method="post" action="' . e($bag) . '" onsubmit="return confirm(\'Bu not silinsin mi?\')">' . $tok . '<input type="hidden" name="is" value="not_sil"><input type="hidden" name="id" value="' . e($x['id']) . '"><button type="submit">sil</button></form>' : '';
    $nt .= '<tr><td class="mono">' . e(date('d.m.Y H:i', (int)$x['z'])) . '</td><td>' . nl2br(e($x['metin'])) . '</td><td>' . e(tez_hoca_adi($x['kim'], $hocalar)) . '</td><td>' . $sil . '</td></tr>';
}
if ($nt === '') $nt = '<tr><td colspan="4">Henüz not yok.</td></tr>';

// Dosyalar
$ds = '';
foreach (array_reverse($t['dosyalar']) as $x) {
    $sil = ($kim['rol'] === 'admin' || strcasecmp((string)$x['kim'], $kim['kullanici']) === 0)
        ? '<form class="tz-satir" method="post" action="' . e($bag) . '" onsubmit="return confirm(\'Bu dosya silinsin mi?\')">' . $tok . '<input type="hidden" name="is" value="dosya_sil"><input type="hidden" name="id" value="' . e($x['id']) . '"><button type="submit">sil</button></form>' : '';
    $ds .= '<tr><td><a href="tez-indir.php?a=' . rawurlencode($aid) . '&amp;f=' . e($x['id']) . '">' . e($x['ad']) . '</a></td><td>' . e(TZ_DOSYA_TURLERI[$x['tur']] ?? $x['tur']) . '</td>'
        . '<td class="mono">' . e(boyut((int)$x['boyut'])) . '</td><td>' . e(tez_hoca_adi($x['kim'], $hocalar)) . ' · ' . e(date('d.m.Y', (int)$x['z'])) . '</td><td>' . $sil . '</td></tr>';
}
if ($ds === '') $ds = '<tr><td colspan="5">Henüz dosya yok.</td></tr>';
$turSec = ''; foreach (TZ_DOSYA_TURLERI as $k => $ad) $turSec .= '<option value="' . e($k) . '">' . e($ad) . '</option>';
$yukle = '<form class="tz" method="post" enctype="multipart/form-data" action="' . e($bag) . '">' . $tok . '<input type="hidden" name="is" value="dosya_yukle"><fieldset><legend>Dosya yükle</legend>
  <p class="tz-uyari"><b>Hasta verisi içeren dosyaları yalnızca anonimleştirilmiş olarak yükleyin.</b> Ad, TC kimlik no, protokol/dosya no, doğum tarihi gibi kimlik belirleyen bilgiler çıkarılmış olmalıdır.</p>
  <div class="iki"><label>Dosya türü<select name="tur">' . $turSec . '</select></label><label>Dosya<input type="file" name="dosya" required></label></div>
  <small class="muted">En çok ' . e(boyut(TZ_DOSYA_MAX)) . ' · izinli türler: ' . e(implode(', ', array_keys(TZ_UZANTILAR))) . ' · tez başına en çok ' . TZ_DOSYA_ADET . ' dosya. Dosyalara yalnızca siz, danışmanınız ve admin erişir.</small>
  <button class="tz-btn" type="submit">Yükle</button></fieldset></form>';

$notForm = '<form class="tz" method="post" action="' . e($bag) . '">' . $tok . '<input type="hidden" name="is" value="not_ekle"><fieldset><legend>Not yaz</legend>
  <label>Not<textarea name="metin" maxlength="2000" required></textarea></label><button class="tz-btn" type="submit">Notu ekle</button></fieldset></form>';

// Kurum kuralları (yer tutucu)
$kural = '';
foreach (TZ_KURAL_BASLIKLARI as $k => $ad) {
    $m = trim(TZ_KURAL_METINLERI[$k] ?? '');
    $kural .= '<div class="tz-kural"><b>' . e($ad) . '</b><br>' . ($m !== '' ? nl2br(e($m)) : '<span class="muted">Trabzon Üniversitesi kurallarından eklenecek. Bu konu yönetmelikte yer almaz.</span>') . '</div>';
}

// Değişiklik kaydı
$lg = '';
foreach (array_slice(array_reverse($t['log']), 0, 25) as $x) {
    $lg .= '<tr><td class="mono">' . e(date('d.m.Y H:i', (int)$x['z'])) . '</td><td>' . e(tez_hoca_adi($x['kim'], $hocalar)) . '</td><td>' . e($x['alan']) . '</td><td>' . e($x['eski']) . ' → ' . e($x['yeni']) . '</td></tr>';
}

$baslik = $kim['rol'] === 'asistan' ? 'Tezim' : 'Tez · ' . $asistan['ad'];
$ust = tez_basi($kim['rol'] === 'asistan' ? 'Tezim' : '<a href="tez.php">Tez takibi</a> › ' . e($asistan['ad']), $baslik,
    'Başlangıç: <b>' . e(tz_tr($h['baslangic']) ?: 'puantajda yok') . '</b>' . ($h['egitim_bitis'] ? ' · Eğitim bitişi: <b>' . e(tz_tr($h['egitim_bitis'])) . '</b> · Son teslim: <b>' . e(tz_tr($h['son_teslim'])) . '</b>' : ''));

tez_sayfa($ust . tez_mesaj_al() . $uy
    . '<h2>Süreler</h2><div class="tablewrap"><table class="asi"><thead><tr><th>Adım</th><th>Tarih</th><th>Durum</th><th>Açıklama</th></tr></thead><tbody>' . $sure . '</tbody></table></div>'
    . '<p class="muted"><small>Süreler puantajdaki başlangıç tarihinden ve ' . TZ_EGITIM_AY . ' aylık uzmanlık süresinden hesaplanır; yönetmelik özetidir, hukuki yorum değildir.</small></p>'
    . '<h2>Tez bilgileri</h2>' . $bilgi . $danBolum
    . '<h2>Danışman izlemleri</h2><div class="tablewrap"><table class="asi"><thead><tr><th>Tarih</th><th>Not</th><th>Giren</th><th></th></tr></thead><tbody>' . $iz . '</tbody></table></div>' . $izForm
    . '<h2>Notlar</h2><div class="tablewrap"><table class="asi"><thead><tr><th>Zaman</th><th>Not</th><th>Yazan</th><th></th></tr></thead><tbody>' . $nt . '</tbody></table></div>' . $notForm
    . '<h2>Dosyalar</h2><div class="tablewrap"><table class="asi"><thead><tr><th>Dosya</th><th>Tür</th><th>Boyut</th><th>Yükleyen</th><th></th></tr></thead><tbody>' . $ds . '</tbody></table></div>' . $yukle
    . '<h2>Kurum kuralları</h2><div class="tz" style="max-width:900px">' . $kural . '</div>'
    . ($lg !== '' ? '<details><summary>Değişiklik kaydı (son 25)</summary><div class="tablewrap"><table class="asi"><thead><tr><th>Zaman</th><th>Kim</th><th>Alan</th><th>Değişiklik</th></tr></thead><tbody>' . $lg . '</tbody></table></div></details>' : '')
    . ($kim['rol'] === 'asistan' ? tez_geri() : tez_geri('tez.php', '‹ Tez takibi')), $baslik);
