<?php
// Bireysel hesap ve yetki yönetimi (Admin ve Başasistan erişir).
// Admin: Başasistan, Hoca, Puantaj Sorumlusu ve Asistan hesaplarını açar, yetki değiştirir, şifre sıfırlar, siler.
// Başasistan: Asistan ve Puantaj Sorumlusu hesaplarını açar, şifre sıfırlar, siler.
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
require_once __DIR__ . '/liste-motor.php';
giris_sart();
if (!hesap_yonetim_yetkisi()) { http_response_code(403); exit('Bu sayfa yalnızca admin ve başasistan hesabına açıktır.'); }

$admin = ana_yonetici();
$izinliYetkiler = $admin
    ? ['asistan' => 'Asistan', 'puantaj' => 'Puantaj Sorumlusu', 'basasistan' => 'Başasistan', 'hoca' => 'Hoca (Öğretim Üyesi)']
    : ['asistan' => 'Asistan', 'puantaj' => 'Puantaj Sorumlusu'];

// Puantaj dosyasındaki asistan kayıtlarını okuyup kullanıcı adı eşleştirmesini güncel tutmak için yardımcı
function hp_puantaj_oku() {
    if (!is_file(PUANTAJ_CFG)) return null;
    $h = @fopen(PUANTAJ_CFG, 'r');
    if (!$h) return null;
    flock($h, LOCK_SH);
    $s = (string)stream_get_contents($h);
    flock($h, LOCK_UN); fclose($h);
    $i = strpos($s, "\n");
    return $i === false ? null : (json_decode(substr($s, $i + 1), true) ?: null);
}
function hp_puantaj_bagla($kullanici, $isim) {
    if ($isim === '' || !is_file(PUANTAJ_CFG)) return;
    $h = @fopen(PUANTAJ_CFG, 'c+');
    if (!$h) return;
    flock($h, LOCK_EX);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $d = $i === false ? [] : (json_decode(substr($s, $i + 1), true) ?: []);
    $hedef = kat_katla($isim);
    $degisti = false;
    foreach ($d['asistanlar'] ?? [] as &$a) {
        if (kat_katla($a['ad'] ?? '') === $hedef && ($a['kullanici'] ?? '') !== $kullanici) {
            $a['kullanici'] = $kullanici;
            $degisti = true;
        }
    }
    unset($a);
    if ($degisti) {
        rewind($h); ftruncate($h, 0);
        fwrite($h, "<?php exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($h); @chmod(PUANTAJ_CFG, 0600);
    }
    flock($h, LOCK_UN); fclose($h);
}

function hp_don($mesaj, $ek = '') {
    $_SESSION['hp_mesaj'] = $mesaj;
    header('Location: hesaplar.php' . $ek);
    exit;
}

function hp_sabit_cakisma($k) {
    foreach ([YONETICI_CFG, ASISTAN_CFG] as $f) {
        $h = hesap_oku($f);
        if ($h && !empty($h['kullanici']) && strcasecmp($h['kullanici'], $k) === 0) return true;
    }
    return false;
}

// Çakışmasız kullanıcı adı önerisi için mevcut isimleri ve kullanıcı adlarını derler.
function hp_mevcut_baglam($pd = null) {
    $isimler = [];
    $kullanicilar = [];
    foreach ([YONETICI_CFG, ASISTAN_CFG] as $f) {
        $h = hesap_oku($f);
        if ($h && !empty($h['kullanici'])) {
            $kullanicilar[strtolower((string)$h['kullanici'])] = '';
        }
    }
    foreach (tum_ek_hesaplar() as $ad => $m) {
        $kullanicilar[strtolower($ad)] = $m['isim'];
        if ($m['isim'] !== '') $isimler[] = $m['isim'];
    }
    if ($pd === null) $pd = hp_puantaj_oku();
    foreach ($pd['asistanlar'] ?? [] as $a) {
        if (($a['durum'] ?? 'aktif') === 'aktif' && !empty($a['ad'])) {
            $isimler[] = $a['ad'];
        }
    }
    return [$isimler, $kullanicilar];
}

// Bir asistan satırının zaten ana admin hesabına ait olup olmadığını tespit eder (ör. Çağdaş Aydın -> cagdas).
function hp_admin_kisi_mi($adSoyad, $adminKul) {
    if ($adminKul === '' || $adSoyad === '') return false;
    $w = kullanici_kelimeler($adSoyad);
    if (!$w) return false;
    $birlesik = implode('', $w);
    return $w[0] === $adminKul || ($w[0] . ($w[1] ?? '')) === $adminKul || $birlesik === $adminKul;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $is = $_POST['is'] ?? '';

    if ($is === 'ekle') {
        $isim = trim(preg_replace('/\s+/u', ' ', (string)($_POST['isim'] ?? '')));
        $k = trim((string)($_POST['k'] ?? ''));
        if ($k === '' && $isim !== '') {
            [$mevIsim, $mevKul] = hp_mevcut_baglam();
            $oner = kullanici_adlari_oner([$isim], $mevIsim, $mevKul);
            $k = $oner[0] ?? '';
        }
        $s = (string)($_POST['s'] ?? '');
        $yetki = (string)($_POST['yetki'] ?? 'asistan');
        if (!isset($izinliYetkiler[$yetki])) hp_don('Bu yetki türünde hesap açma izniniz yok.');
        if (!preg_match('/^[\p{L}\p{N}._-]{2,40}$/u', $k)) hp_don('Kullanıcı adı 2–40 karakter olmalı ve boşluk içermemeli.');
        if (strlen($s) < 4 || strlen($s) > 72) hp_don('Başlangıç şifresi en az 4 karakter olmalı.');
        if (hp_sabit_cakisma($k)) hp_don('Bu kullanıcı adı ana yönetici veya ortak asistan hesabında kullanılıyor.');
        $mevcut = kullanici_bul($k);
        if ($mevcut && $mevcut['ek'] && !$admin && in_array($mevcut['yetki'], ['basasistan', 'hoca'], true)) {
            hp_don('Başasistan ve hoca hesaplarını yalnızca admin düzenleyebilir.');
        }
        $kayitAd = $mevcut ? $mevcut['ad'] : $k;
        $ok = ek_hesap_kaydet($kayitAd, password_hash($s, PASSWORD_DEFAULT), $yetki, $isim !== '' ? $isim : ($mevcut['isim'] ?? ''), true);
        if ($ok && $isim !== '') hp_puantaj_bagla($kayitAd, $isim);
        $etiket = YETKI_ADLARI[$yetki] ?? $yetki;
        hp_don($ok
            ? ($mevcut ? "Hesap güncellendi: $kayitAd ($etiket) — İlk girişte yeni şifresini belirleyecek." : "Hesap açıldı: $kayitAd ($etiket) — Başlangıç şifresi kalıcıdır, ilk girişte kendi şifresini belirleyecek.")
            : 'Hesap kaydedilemedi.');
    }

    if ($is === 'guncelle') {
        $k = trim((string)($_POST['k'] ?? ''));
        $mevcut = kullanici_bul($k);
        if (!$mevcut || !$mevcut['ek']) hp_don('Hesap bulunamadı.');
        if (!$admin && in_array($mevcut['yetki'], ['basasistan', 'hoca'], true)) {
            hp_don('Başasistan ve hoca hesaplarını yalnızca admin düzenleyebilir.');
        }
        $yetki = isset($_POST['yetki']) ? (string)$_POST['yetki'] : $mevcut['yetki'];
        if (!isset($izinliYetkiler[$yetki])) $yetki = $mevcut['yetki'];
        $isim = isset($_POST['isim']) ? trim(preg_replace('/\s+/u', ' ', (string)$_POST['isim'])) : $mevcut['isim'];
        $yeniSifre = trim((string)($_POST['s'] ?? ''));
        $zorla = !empty($_POST['zorla']);
        $hash = $mevcut['hash'];
        $ilk = $mevcut['ilk'];
        if ($yeniSifre !== '') {
            if (strlen($yeniSifre) < 4 || strlen($yeniSifre) > 72) hp_don('Yeni başlangıç şifresi en az 4 karakter olmalı.');
            $hash = password_hash($yeniSifre, PASSWORD_DEFAULT);
            $ilk = true;
        } elseif ($zorla) {
            $ilk = true;
        }
        $ok = ek_hesap_kaydet($mevcut['ad'], $hash, $yetki, $isim, $ilk);
        if ($ok && $isim !== '') hp_puantaj_bagla($mevcut['ad'], $isim);
        hp_don($ok ? "{$mevcut['ad']} hesabı güncellendi." : 'Güncellenemedi.');
    }

    if ($is === 'sil') {
        $k = trim((string)($_POST['k'] ?? ''));
        $mevcut = kullanici_bul($k);
        if (!$mevcut || !$mevcut['ek']) hp_don('Hesap bulunamadı.');
        if (strcasecmp($mevcut['ad'], (string)($_SESSION['kullanici'] ?? '')) === 0) hp_don('Kendi açık hesabınızı silemezsiniz.');
        if (!$admin && in_array($mevcut['yetki'], ['basasistan', 'hoca'], true)) {
            hp_don('Başasistan ve hoca hesaplarını yalnızca admin silebilir.');
        }
        hp_don(ek_hesap_sil($mevcut['ad']) ? "Hesap silindi: {$mevcut['ad']}" : 'Hesap silinemedi.');
    }

    // Yeni asistan ekle: 1) önizleme (tekli form ya da Excel'den yapıştırılan satırlar), 2) onay → hesap + puantaj kaydı
    if ($is === 'asi_onizle') {
        if (!is_file(PUANTAJ_CFG)) hp_don('Puantaj kayıt dosyası bulunamadı; önce Puantaj ve rotasyon sayfasını kurun.');
        if (($_POST['kaynak'] ?? '') === 'tekli') {
            $ham = [['no' => 1, 'ad' => (string)($_POST['ad'] ?? ''), 'tarih' => (string)($_POST['bas'] ?? ''), 'tc' => (string)($_POST['tc'] ?? ''),
                     'tel' => (string)($_POST['tel'] ?? ''), 'birim' => (string)($_POST['birim'] ?? '')]];
        } else {
            $ham = li_yapistir_coz((string)($_POST['yapistir'] ?? ''));
        }
        if (!$ham) hp_don('Eklenecek satır bulunamadı.');
        if (count($ham) > 200) hp_don('Bir seferde en çok 200 satır eklenebilir.');
        $_SESSION['asi_onizle'] = $ham;
        unset($_SESSION['asi_sonuc'], $_SESSION['asi_sonuc_goruldu']);
        header('Location: hesaplar.php#asi-ekle'); exit;
    }
    if ($is === 'asi_iptal') { unset($_SESSION['asi_onizle']); hp_don('Ekleme iptal edildi.'); }
    if ($is === 'asi_onayla') {
        $ham = (array)($_SESSION['asi_onizle'] ?? []);
        unset($_SESSION['asi_onizle']);
        if (!$ham) hp_don('Onaylanacak önizleme bulunamadı.');
        $pdMevcut = hp_puantaj_oku();
        if ($pdMevcut === null) hp_don('Puantaj kayıt dosyası okunamadı.');
        $dog = array_values(array_filter(li_dogrula($ham, array_replace(pt_bos_veri(), $pdMevcut)), fn($r) => $r['ok']));
        $atlanan = count($ham) - count($dog);
        [$mevIsim, $mevKul] = hp_mevcut_baglam($pdMevcut);
        $oner = kullanici_adlari_oner(array_column($dog, 'ad'), $mevIsim, $mevKul);
        $sonuc = []; $hatali = [];
        foreach ($dog as $i => $r) {
            $k = $oner[$i] ?? '';
            if ($k === '' || hp_sabit_cakisma($k) || kullanici_bul($k)) { $hatali[] = $r['ad'] . ' (kullanıcı adı üretilemedi)'; continue; }
            $sifre = li_gecici_sifre();
            if (!ek_hesap_kaydet($k, password_hash($sifre, PASSWORD_DEFAULT), 'asistan', $r['ad'], true)) { $hatali[] = $r['ad'] . ' (hesap kaydedilemedi)'; continue; }
            $yazildi = pt_yaz(function (&$d) use ($r, $k) { return li_kayit_ekle($d, $r, $k); });
            if (!$yazildi) { ek_hesap_sil($k); $hatali[] = $r['ad'] . ' (puantaj kaydı yazılamadı, hesap geri alındı)'; continue; }
            $sonuc[] = [$r['ad'], $k, $sifre, pt_tarih_tr($r['baslangic'])];
            $mevKul[strtolower($k)] = $r['ad']; $mevIsim[] = $r['ad'];
        }
        if ($sonuc) li_log('asistan ekledi', count($sonuc));
        $_SESSION['asi_sonuc'] = $sonuc; unset($_SESSION['asi_sonuc_goruldu']);
        $ozet = count($sonuc) . ' asistan eklendi.' . ($atlanan ? " $atlanan satır geçersiz/yinelenen olduğu için eklenmedi." : '') . ($hatali ? ' Eklenemeyenler: ' . implode(', ', $hatali) . '.' : '');
        hp_don($ozet, '#asi-ekle');
    }

    if ($is === 'toplu_secili') {
        $s = (string)($_POST['s'] ?? '');
        if (strlen($s) < 4 || strlen($s) > 72) hp_don('Başlangıç şifresi en az 4 karakter olmalı.');
        $secilen = (array)($_POST['sec'] ?? []);
        if (!$secilen) hp_don('Hesap açılacak en az bir kişi seçin.');

        $adlar = (array)($_POST['ad'] ?? []);
        $kullar = (array)($_POST['kul'] ?? []);
        $roller = (array)($_POST['rol'] ?? []);

        $acilan = [];
        $uyarilar = [];
        $ortakHash = password_hash($s, PASSWORD_DEFAULT);

        foreach ($secilen as $idx) {
            $isim = trim(preg_replace('/\s+/u', ' ', (string)($adlar[$idx] ?? '')));
            $k = trim((string)($kullar[$idx] ?? ''));
            $yetki = (string)($roller[$idx] ?? 'asistan');
            if ($isim === '' || !isset($izinliYetkiler[$yetki])) continue;
            if (!preg_match('/^[\p{L}\p{N}._-]{2,40}$/u', $k)) {
                $uyarilar[] = "$isim (geçersiz kullanıcı adı: $k)";
                continue;
            }
            if (hp_sabit_cakisma($k) || kullanici_bul($k)) {
                $uyarilar[] = "$isim ($k kullanıcı adı zaten mevcut)";
                continue;
            }
            if (ek_hesap_kaydet($k, $ortakHash, $yetki, ad_bas($isim), true)) {
                hp_puantaj_bagla($k, $isim);
                $etiket = YETKI_ADLARI[$yetki] ?? $yetki;
                $acilan[] = ad_bas($isim) . ' → ' . $k . " ($etiket)";
            } else {
                $uyarilar[] = "$isim (kaydedilemedi)";
            }
        }
        if ($acilan) $_SESSION['hp_toplu_sonuc'] = $acilan;
        $ozet = count($acilan) . ' yeni hesap açıldı. Başlangıç şifresi kalıcıdır; herkes ilk girişte kendi yeni şifresini belirleyecek.';
        if ($uyarilar) $ozet .= ' Atlananlar: ' . implode(', ', $uyarilar) . '.';
        hp_don($ozet);
    }

    if ($is === 'toplu') {
        $s = (string)($_POST['s'] ?? '');
        $yetki = (string)($_POST['yetki'] ?? 'asistan');
        if (!isset($izinliYetkiler[$yetki])) hp_don('Bu yetki türünde hesap açma izniniz yok.');
        if (strlen($s) < 4 || strlen($s) > 72) hp_don('Başlangıç şifresi en az 4 karakter olmalı.');

        $isimler = [];
        foreach (preg_split('/\r?\n/', (string)($_POST['liste'] ?? '')) as $sat) {
            $sat = trim(preg_replace('/\s+/u', ' ', $sat));
            if ($sat !== '') $isimler[] = $sat;
        }
        if (!$isimler) hp_don('Hesap açılacak yeni kişi bulunamadı.');

        $mevcutlar = tum_ek_hesaplar();
        $isimHarita = [];
        foreach ($mevcutlar as $ad => $m) {
            if ($m['isim'] !== '') $isimHarita[kat_katla($m['isim'])] = $ad;
        }
        [$mevIsim, $mevKul] = hp_mevcut_baglam();
        $adayListe = [];
        $atlanan = 0;
        foreach ($isimler as $i => $isim) {
            $anahtar = kat_katla($isim);
            if ($anahtar === '  ') continue;
            if (isset($isimHarita[$anahtar])) { $atlanan++; continue; }
            $adayListe[$i] = $isim;
        }
        $onerilen = kullanici_adlari_oner($adayListe, $mevIsim, $mevKul);

        $acilan = [];
        $ortakHash = password_hash($s, PASSWORD_DEFAULT);
        foreach ($adayListe as $i => $isim) {
            $k = $onerilen[$i] ?? '';
            if ($k === '' || hp_sabit_cakisma($k) || kullanici_bul($k)) { $atlanan++; continue; }
            if (ek_hesap_kaydet($k, $ortakHash, $yetki, ad_bas($isim), true)) {
                $isimHarita[kat_katla($isim)] = $k;
                hp_puantaj_bagla($k, $isim);
                $acilan[] = ad_bas($isim) . ' → ' . $k;
            }
        }
        if ($acilan) $_SESSION['hp_toplu_sonuc'] = $acilan;
        hp_don(count($acilan) . ' yeni hesap açıldı' . ($atlanan ? " ($atlanan kişinin zaten hesabı vardı, atlandı)" : '') . '. Başlangıç şifresi kalıcıdır; herkes ilk girişte kendi yeni şifresini belirleyecek.');
    }

    hp_don('Bilinmeyen işlem.');
}

if (isset($_GET['asi_indir'])) {
    $sn = (array)($_SESSION['asi_sonuc'] ?? []);
    unset($_SESSION['asi_sonuc']);
    if (!$sn) { http_response_code(404); exit('İndirilecek hesap listesi yok (yalnızca bir kez gösterilir).'); }
    $ikili = li_xlsx($sn, ['Ad Soyad', 'Kullanıcı adı', 'Geçici şifre', 'Başlangıç tarihi']);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode('Yeni asistan hesapları ' . date('Y-m-d') . '.xlsx'));
    header('Content-Length: ' . strlen($ikili));
    header('Cache-Control: private, no-store');
    echo $ikili; exit;
}

$t = csrf();
$mesaj = $_SESSION['hp_mesaj'] ?? ''; unset($_SESSION['hp_mesaj']);
$topluSonuc = $_SESSION['hp_toplu_sonuc'] ?? []; unset($_SESSION['hp_toplu_sonuc']);
$kutu = $mesaj !== '' ? '<p class="callout" role="status">' . e($mesaj) . '</p>' : '';
if ($topluSonuc) {
    $kutu .= '<div class="callout"><b>Yeni açılan hesaplar:</b><pre class="mono" style="margin:8px 0 0;white-space:pre-wrap;font-size:13px">' . e(implode("\n", $topluSonuc)) . '</pre></div>';
}

// ---- Yeni asistan ekle bölümü ----
$asiOnizle = (array)($_SESSION['asi_onizle'] ?? []);
$asiSonuc = (array)($_SESSION['asi_sonuc'] ?? []);
$birimSec = '<option value="">— birim (isteğe bağlı) —</option>';
foreach (PT_ASM_BIRIMLER as $b) $birimSec .= '<option value="' . e($b) . '">' . e($b) . '</option>';
$asiKutu = '';
if ($asiSonuc && !empty($_SESSION['asi_sonuc_goruldu'])) {
    // Şifreler bir kez gösterildi; yalnızca indirme bağlantısı kalır
    $asiKutu .= '<p class="callout">Açılan hesapların geçici şifreleri bir kez gösterildi. Dosya olarak almak için: <a class="chip" href="hesaplar.php?asi_indir=1">Excel (.xlsx) indir</a> (indirince liste silinir).</p>';
} elseif ($asiSonuc) {
    $sat = '';
    foreach ($asiSonuc as $r) $sat .= '<tr><td>' . e($r[0]) . '</td><td class="mono"><b>' . e($r[1]) . '</b></td><td class="mono"><b>' . e($r[2]) . '</b></td><td>' . e($r[3]) . '</td></tr>';
    $asiKutu .= '<div class="callout"><b>Açılan hesaplar ve geçici şifreler</b> — şifreler yalnızca bu sayfada ve bir kez indirilebilen dosyada görünür; kişilere iletin, ilk girişte kendi şifrelerini belirleyeceklerdir.'
        . '<div class="tablewrap"><table class="asi"><thead><tr><th>Ad Soyad</th><th>Kullanıcı adı</th><th>Geçici şifre</th><th>Başlangıç</th></tr></thead><tbody>' . $sat . '</tbody></table></div>'
        . '<p><a class="chip" href="hesaplar.php?asi_indir=1">Excel (.xlsx) indir (listeyi kapatır)</a></p></div>';
    $_SESSION['asi_sonuc_goruldu'] = true;   // indirme için saklanır; indirilince ya da yeni ekleme başlayınca silinir
}
if ($asiOnizle) {
    $dog = li_dogrula($asiOnizle, array_replace(pt_bos_veri(), hp_puantaj_oku() ?? []));
    $iyi = 0; $sat = '';
    foreach ($dog as $r) {
        if ($r['ok']) $iyi++;
        $sat .= '<tr' . ($r['ok'] ? '' : ' style="background:rgba(160,30,30,.08)"') . '><td>' . $r['no'] . '</td><td>' . e($r['ad']) . '</td><td>' . e($r['baslangic'] !== '' ? pt_tarih_tr($r['baslangic']) : '—') . '</td>'
            . '<td class="mono">' . e($r['tc'] !== '' ? $r['tc'] : '—') . '</td><td class="mono">' . e($r['tel'] !== '' ? pt_telefon_goster($r['tel']) : '—') . '</td>'
            . '<td>' . ($r['ok'] ? '<span class="pt-rozet tamam">Eklenecek</span>' : '<span class="pt-rozet uyari">Eklenmeyecek</span> ' . e(implode('; ', $r['hata']))) . '</td></tr>';
    }
    $asiKutu .= '<div class="callout"><b>Önizleme:</b> ' . count($dog) . ' satırdan ' . $iyi . ' tanesi eklenecek; kırmızı satırlar eklenmez.'
        . '<div class="tablewrap"><table class="asi"><thead><tr><th>Satır</th><th>Ad Soyad</th><th>Başlangıç</th><th>T.C.</th><th>Telefon</th><th>Durum</th></tr></thead><tbody>' . $sat . '</tbody></table></div>'
        . '<form method="post" style="display:flex;gap:8px;margin-top:8px"><input type="hidden" name="t" value="' . $t . '">'
        . ($iyi ? '<button class="chip" type="submit" name="is" value="asi_onayla">' . $iyi . ' asistanı ekle ve hesap aç</button>' : '')
        . '<button class="chip" type="submit" name="is" value="asi_iptal">Vazgeç</button></form></div>';
}
$asiEkle = '<details class="kat" id="asi-ekle"' . (($asiOnizle || $asiSonuc) ? ' open' : '') . ' style="margin:0 0 12px"><summary><b>Yeni asistan ekle</b><span class="c">Hesap + puantaj kaydı (TC, telefon, başlangıç)</span></summary>'
    . '<div style="border-top:1px solid var(--line);padding:10px 0">' . $asiKutu
    . '<form method="post" style="border:0;padding:0;margin:0 0 12px"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="is" value="asi_onizle"><input type="hidden" name="kaynak" value="tekli">'
    . '<b>Tek tek</b> <input name="ad" placeholder="Ad Soyad" required autocomplete="off"> '
    . '<input name="bas" type="text" placeholder="Başlangıç GG.AA.YYYY" required inputmode="numeric" autocomplete="off" style="width:150px"> '
    . '<input name="tc" placeholder="T.C. kimlik no" required inputmode="numeric" maxlength="11" autocomplete="off" style="width:130px"> '
    . '<input name="tel" placeholder="Telefon 5xx xxx xx xx" required inputmode="tel" autocomplete="off" style="width:150px"> '
    . '<select name="birim" aria-label="Birim">' . $birimSec . '</select> <button class="chip" type="submit">Önizle</button></form>'
    . '<form method="post" style="border:0;padding:0;margin:0"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="is" value="asi_onizle"><input type="hidden" name="kaynak" value="yapistir">'
    . '<b>Excel\'den yapıştır</b><br><textarea name="yapistir" rows="6" placeholder="Ad SOYAD ⇥ başlangıç (GG.AA.YYYY) ⇥ T.C. ⇥ telefon (5xx…) ⇥ kurum — her satıra bir kişi" style="width:100%;font:inherit;padding:8px;border:1px solid var(--line);border-radius:8px;background:var(--bg)" required></textarea>'
    . '<button class="chip" type="submit">Önizle</button> <small>Sütun sırası: Ad SOYAD, başlangıç tarihi, T.C., telefon, kurum/ünvan (kurum yok sayılır; sondaki boş sütunlar da). Hiçbir şey onaylanmadan eklenmez.</small></form>'
    . '</div></details>';

$yetkiSecenek = function ($secili = 'asistan') use ($izinliYetkiler) {
    $h = '';
    foreach ($izinliYetkiler as $k => $et) {
        $h .= '<option value="' . e($k) . '"' . ($secili === $k ? ' selected' : '') . '>' . e($et) . '</option>';
    }
    return $h;
};

// Puantaj listesinde henüz bireysel hesabı olmayan aktif asistanları derle
$pd = hp_puantaj_oku();
[$tumIsimler, $tumKullanicilar] = hp_mevcut_baglam($pd);
$hesaplar = tum_ek_hesaplar();
$mevcutIsimAnahtar = [];
foreach ($hesaplar as $ad => $h) {
    if ($h['isim'] !== '') $mevcutIsimAnahtar[kat_katla($h['isim'])] = $ad;
}
$adminHesap = hesap_oku(YONETICI_CFG);
$adminKul = strtolower((string)($adminHesap['kullanici'] ?? ''));

$bekleyenAsistanlar = [];
foreach ($pd['asistanlar'] ?? [] as $a) {
    if (($a['durum'] ?? 'aktif') !== 'aktif') continue;
    $ad = trim((string)($a['ad'] ?? ''));
    if ($ad === '') continue;
    if (!empty($a['kullanici']) && kullanici_bul($a['kullanici'])) continue;
    if (isset($mevcutIsimAnahtar[kat_katla($ad)])) continue;
    $bekleyenAsistanlar[] = $ad;
}

$bekleyenOnerilen = kullanici_adlari_oner($bekleyenAsistanlar, $tumIsimler, $tumKullanicilar);
$hesapsizSayi = count($bekleyenAsistanlar);

// Tekli hesap formundaki JS için çakışan ilk isimler listesi
$benzersizIsim = [];
foreach ($tumIsimler as $ti) {
    $k = trim(kat_katla($ti));
    if ($k !== '' && !isset($benzersizIsim[$k])) $benzersizIsim[$k] = $ti;
}
$ilkAdSayac = [];
foreach ($benzersizIsim as $ti) {
    $w = kullanici_kelimeler($ti);
    if ($w) $ilkAdSayac[$w[0]] = ($ilkAdSayac[$w[0]] ?? 0) + 1;
}
$cakisanIlkAdlar = [];
foreach ($ilkAdSayac as $ilk => $n) {
    if ($n > 1) $cakisanIlkAdlar[$ilk] = true;
}
foreach (array_keys($tumKullanicilar) as $tk) {
    $cakisanIlkAdlar[$tk] = true;
}

$satirlar = '';
$sayac = ['basasistan' => 0, 'hoca' => 0, 'puantaj' => 0, 'asistan' => 0];
foreach ($hesaplar as $ad => $h) {
    $y = $h['yetki'];
    $sayac[$y] = ($sayac[$y] ?? 0) + 1;
    $duzenleyebilir = $admin || !in_array($y, ['basasistan', 'hoca'], true);
    $durumEtiket = $h['ilk']
        ? '<span class="pt-rozet uyari">İlk girişte şifre değiştirecek</span>'
        : '<span class="pt-rozet tamam">Şifresini değiştirdi</span>';

    if ($duzenleyebilir) {
        $yetkiHucre = '<select name="yetki" form="hf-' . md5($ad) . '" aria-label="Yetki">' . $yetkiSecenek($y) . '</select>';
        $isimHucre = '<input name="isim" form="hf-' . md5($ad) . '" value="' . e($h['isim']) . '" placeholder="Ad Soyad" style="min-width:150px">';
        $islemHucre = '<form id="hf-' . md5($ad) . '" method="post" class="pt-satir-form">'
            . '<input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="is" value="guncelle"><input type="hidden" name="k" value="' . e($ad) . '">'
            . '<input type="text" name="s" placeholder="Yeni başlangıç şifresi" style="width:150px" autocomplete="off">'
            . (!$h['ilk'] ? '<label class="pt-kucuk-sec"><input type="checkbox" name="zorla" value="1"> Şifre yeniletsin</label>' : '')
            . '<button class="chip" type="submit">Kaydet</button></form> '
            . '<form method="post" style="display:inline"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="is" value="sil"><input type="hidden" name="k" value="' . e($ad) . '">'
            . '<button class="chip sil" onclick="return confirm(\'' . e(addslashes($ad)) . ' hesabı silinsin mi?\')">Sil</button></form>';
    } else {
        $yetkiHucre = e(YETKI_ADLARI[$y] ?? $y);
        $isimHucre = e($h['isim'] !== '' ? $h['isim'] : '—');
        $islemHucre = '<span class="muted">Yalnızca admin düzenler</span>';
    }

    $satirlar .= '<tr>'
        . '<td class="mono"><b>' . e($ad) . '</b></td>'
        . '<td>' . $isimHucre . '</td>'
        . '<td>' . $yetkiHucre . '</td>'
        . '<td>' . $durumEtiket . '</td>'
        . '<td class="pt-aksiyon">' . $islemHucre . '</td>'
        . '</tr>';
}
if ($satirlar === '') $satirlar = '<tr><td colspan="5" class="muted">Henüz açılmış bireysel hesap yok.</td></tr>';

$ozetParca = [];
foreach (['basasistan' => 'Başasistan', 'hoca' => 'Hoca', 'puantaj' => 'Puantaj Sorumlusu', 'asistan' => 'Asistan'] as $k => $et) {
    if (!empty($sayac[$k])) $ozetParca[] = $sayac[$k] . ' ' . $et;
}
$ozetMetin = $ozetParca ? implode(' · ', $ozetParca) : 'Henüz hesap yok';

$puantajTopluKutu = '';
if ($hesapsizSayi > 0) {
    $onizlemeSatir = '';
    foreach ($bekleyenAsistanlar as $i => $ad) {
        $onerKul = $bekleyenOnerilen[$i] ?? '';
        $adminMi = hp_admin_kisi_mi($ad, $adminKul);
        $chk = $adminMi ? '' : ' checked';
        $not = $adminMi ? ' <span class="pt-rozet">Admin hesabınız var</span>' : '';
        $onizlemeSatir .= '<tr>'
            . '<td style="text-align:center"><input type="checkbox" name="sec[]" value="' . $i . '"' . $chk . '></td>'
            . '<td><b>' . e($ad) . '</b>' . $not . '<input type="hidden" name="ad[' . $i . ']" value="' . e($ad) . '"></td>'
            . '<td><input name="kul[' . $i . ']" value="' . e($onerKul) . '" class="mono" style="min-width:155px" required pattern="[A-Za-z0-9._-]{2,40}"></td>'
            . '<td><select name="rol[' . $i . ']">' . $yetkiSecenek('asistan') . '</select></td>'
            . '</tr>';
    }
    $puantajTopluKutu = '
    <details class="kat" open style="margin:0">
      <summary><b>Puantaj listesindeki asistanlara toplu hesap aç</b><span class="c">' . $hesapsizSayi . ' kişi · önizleme ve düzenleme</span></summary>
      <form method="post" style="display:block;border:0;padding:10px 0 12px;margin:0;border-top:1px solid var(--line)">
        <input type="hidden" name="t" value="' . $t . '">
        <input type="hidden" name="is" value="toplu_secili">
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px">
          <input type="text" name="s" placeholder="Başlangıç şifresi (en az 4 karakter)" required minlength="4" autocomplete="off" style="min-width:255px">
          <button class="chip" type="submit">Seçilenlere hesap aç</button>
          <small style="flex-basis:100%">Başlangıç şifresi kalıcıdır, süresi dolmaz; herkes ilk girişinde kendi şifresini belirler. Kullanıcı adını veya yetkiyi (ör. Kübra Köse için Puantaj Sorumlusu) tablodan açmadan önce değiştirebilirsiniz.</small>
        </div>
        <div class="tablewrap">
          <table class="asi">
            <thead><tr><th style="width:42px;text-align:center">Aç</th><th>Ad Soyad</th><th>Kullanıcı adı</th><th>Yetki</th></tr></thead>
            <tbody>' . $onizlemeSatir . '</tbody>
          </table>
        </div>
      </form>
    </details>';
}

sayfa('Hesaplar ve yetkiler', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Hesaplar ve yetkiler</div>
    <h1>Hesaplar ve yetkiler</h1>
    <p class="lede">Kişiye özel giriş hesapları. Verilen başlangıç şifreleri kalıcıdır, süresi dolmaz; her kullanıcı ilk girişinde kendi şifresini belirler. Ortak asistan hesabı bundan etkilenmez.</p>
  </div>' . $kutu . '

  <details class="kat kural">
    <summary><b>Yetki düzeyleri ne işe yarar?</b><span class="c">' . e($ozetMetin) . '</span></summary>
    <div class="kural-ic" style="border-top:1px solid var(--line);padding-top:10px">
      <p><span class="ak-et">Admin</span> Tüm sistem, dosya yönetimi, puantaj/rotasyon ve tüm hesap türlerini (başasistan ve hocalar dahil) yönetir.</p>
      <p><span class="ak-et">Başasistan</span> Eğitim dosyalarını, oryantasyonu, akademik programı, puantaj/rotasyon sistemini ve asistan/puantaj hesaplarını yönetir.</p>
      <p><span class="ak-et">Puantaj</span> Eğitim materyallerini asistan gibi kullanır; <b>Puantaj ve rotasyon</b> ekranında ise tam yönetim ve resmi belge indirme yetkisine sahiptir.</p>
      <p><span class="ak-et">Hoca</span> Eğitim dosyalarını, hoca sunumlarını ve programları yönetir; puantaj ve rotasyon özetlerini görüntüler.</p>
      <p><span class="ak-et">Asistan</span> Eğitim materyallerini kullanır, sunum yükler; puantaj ekranında kendi izin/rapor bildirimini yapar ve kendi rotasyon ilerlemesini görür.</p>
    </div>
  </details>

  ' . $asiEkle . '
  <div class="yonetim-ust">
    <form method="post">
      <input type="hidden" name="t" value="' . $t . '">
      <input type="hidden" name="is" value="ekle">
      <b>Tek hesap ekle</b>
      <input name="isim" id="hp-isim" placeholder="Ad Soyad (ör. Kübra Köse)" autocomplete="off">
      <input name="k" id="hp-kul" placeholder="Kullanıcı adı (boşsa otomatik)" autocomplete="off">
      <select name="yetki" aria-label="Yetki">' . $yetkiSecenek('asistan') . '</select>
      <input type="text" name="s" placeholder="Başlangıç şifresi (en az 4 karakter)" required minlength="4" autocomplete="off" style="min-width:235px">
      <button class="chip" type="submit">Hesap aç</button>
      <small>Tek ada sahip kişilerde otomatik <code>ad</code> (ör. <code>baris</code>), aynı adda başka biri varsa iki isim veya ad+soyad (ör. <code>elifgokce</code>, <code>elifay</code>, <code>elifban</code>) önerilir. Başlangıç şifresi kalıcıdır, süresi dolmaz; kişi ilk girişte kendi şifresini belirler.</small>
    </form>' . $puantajTopluKutu . '
    <details class="kat" style="margin:0">
      <summary><b>İsim listesi yapıştırarak toplu hesap aç</b><span class="c">Asistanlar veya hocalar için</span></summary>
      <form method="post" style="border:0;padding:10px 0 12px;margin:0;border-top:1px solid var(--line)">
        <input type="hidden" name="t" value="' . $t . '">
        <input type="hidden" name="is" value="toplu">
        <input type="hidden" name="kaynak" value="metin">
        <textarea name="liste" rows="5" placeholder="Her satıra bir Ad Soyad yazın veya yapıştırın" style="width:100%;font:inherit;padding:8px;border:1px solid var(--line);border-radius:8px;background:var(--bg)" required></textarea>
        <select name="yetki" aria-label="Yetki">' . $yetkiSecenek('asistan') . '</select>
        <input type="text" name="s" placeholder="Başlangıç şifresi (en az 4 karakter)" required minlength="4" autocomplete="off" style="min-width:255px">
        <button class="chip" type="submit">Toplu hesap aç</button>
        <small>Kullanıcı adları otomatik olarak çakışmasız üretilir (<code>ad</code>, çakışma varsa <code>ikincilad</code>/<code>adsoyad</code>). Başlangıç şifresi kalıcıdır; herkes ilk girişinde kendi şifresini belirler.</small>
      </form>
    </details>
  </div>

  <h2>Kayıtlı bireysel hesaplar (' . count($hesaplar) . ')</h2>
  <div class="tablewrap">
    <table class="asi dosya">
      <thead><tr><th>Kullanıcı adı</th><th>Ad Soyad</th><th>Yetki</th><th>Şifre durumu</th><th>İşlem</th></tr></thead>
      <tbody>' . $satirlar . '</tbody>
    </table>
  </div>
  <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a> <a class="chip" href="puantaj.php">Puantaj ve rotasyon</a>' . (rol() === 'yonetici' ? ' <a class="chip" href="yonetim.php">Dosya yönetimi</a>' : '') . '</p>
  <script>
  (function(){
    var isim=document.getElementById("hp-isim"), kul=document.getElementById("hp-kul"), elle=false;
    var cakisan=' . json_encode($cakisanIlkAdlar) . ';
    if(!isim||!kul)return;
    kul.addEventListener("input",function(){elle=kul.value.trim()!=="";});
    isim.addEventListener("input",function(){
      if(elle)return;
      var s=isim.value.replace(/İ/g,"i").replace(/I/g,"ı").toLowerCase();
      var m={"ı":"i","ş":"s","ğ":"g","ü":"u","ö":"o","ç":"c","â":"a","î":"i","û":"u"};
      var w=s.replace(/[ışğüöçâîû]/g,function(c){return m[c]||c;}).replace(/[^a-z0-9]+/g," ").trim().split(/\s+/).filter(Boolean);
      if(!w.length){kul.value="";return;}
      var u=(cakisan[w[0]]&&w.length>=2)?(w[0]+w[1]):w[0];
      kul.value=u.slice(0,40);
    });
  })();
  </script>');
