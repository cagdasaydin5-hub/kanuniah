<?php
// Bireysel hesap ve yetki yönetimi (Admin ve Başasistan erişir).
// Admin: Başasistan, Hoca, Puantaj Sorumlusu ve Asistan hesaplarını açar, yetki değiştirir, şifre sıfırlar, siler.
// Başasistan: Asistan ve Puantaj Sorumlusu hesaplarını açar, şifre sıfırlar, siler.
require __DIR__ . '/ortak.php';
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

function hp_bos_kullanici($baz, $mevcutHarita) {
    if ($baz === '') return '';
    $aday = $baz;
    for ($n = 2; isset($mevcutHarita[strtolower($aday)]) || hp_sabit_cakisma($aday); $n++) {
        $aday = substr($baz, 0, 36) . $n;
    }
    return $aday;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $is = $_POST['is'] ?? '';

    if ($is === 'ekle') {
        $isim = trim(preg_replace('/\s+/u', ' ', (string)($_POST['isim'] ?? '')));
        $k = trim((string)($_POST['k'] ?? ''));
        if ($k === '' && $isim !== '') $k = kullanici_adi_uret($isim);
        $s = (string)($_POST['s'] ?? '');
        $yetki = (string)($_POST['yetki'] ?? 'asistan');
        if (!isset($izinliYetkiler[$yetki])) hp_don('Bu yetki türünde hesap açma izniniz yok.');
        if (!preg_match('/^[\p{L}\p{N}._-]{2,40}$/u', $k)) hp_don('Kullanıcı adı 2–40 karakter olmalı ve boşluk içermemeli.');
        if (strlen($s) < 4 || strlen($s) > 72) hp_don('Geçici başlangıç şifresi en az 4 karakter olmalı.');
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
            ? ($mevcut ? "Hesap güncellendi ve ilk girişte şifre değiştirme açıldı: $kayitAd ($etiket)" : "Hesap açıldı: $kayitAd ($etiket) — İlk girişte kendi şifresini belirleyecek.")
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
            if (strlen($yeniSifre) < 4 || strlen($yeniSifre) > 72) hp_don('Yeni geçici şifre en az 4 karakter olmalı.');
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

    if ($is === 'toplu') {
        $s = (string)($_POST['s'] ?? '');
        $yetki = (string)($_POST['yetki'] ?? 'asistan');
        if (!isset($izinliYetkiler[$yetki])) hp_don('Bu yetki türünde hesap açma izniniz yok.');
        if (strlen($s) < 4 || strlen($s) > 72) hp_don('Geçici başlangıç şifresi en az 4 karakter olmalı.');
        $kaynak = $_POST['kaynak'] ?? 'metin';
        $isimler = [];
        if ($kaynak === 'puantaj') {
            $pd = hp_puantaj_oku();
            foreach ($pd['asistanlar'] ?? [] as $a) {
                if (($a['durum'] ?? 'aktif') !== 'aktif') continue;
                if (!empty($a['kullanici']) && kullanici_bul($a['kullanici'])) continue;
                $isimler[] = trim((string)($a['ad'] ?? ''));
            }
        } else {
            foreach (preg_split('/\r?\n/', (string)($_POST['liste'] ?? '')) as $sat) {
                $sat = trim(preg_replace('/\s+/u', ' ', $sat));
                if ($sat !== '') $isimler[] = $sat;
            }
        }
        if (!$isimler) hp_don('Hesap açılacak yeni kişi bulunamadı.');
        $mevcutlar = tum_ek_hesaplar();
        $harita = [];
        $isimHarita = [];
        foreach ($mevcutlar as $ad => $m) {
            $harita[strtolower($ad)] = true;
            if ($m['isim'] !== '') $isimHarita[kat_katla($m['isim'])] = $ad;
        }
        $acilan = [];
        $atlanan = 0;
        $ortakHash = password_hash($s, PASSWORD_DEFAULT);
        foreach ($isimler as $isim) {
            $anahtar = kat_katla($isim);
            if ($anahtar === '  ') continue;
            if (isset($isimHarita[$anahtar])) { $atlanan++; continue; }
            $baz = kullanici_adi_uret($isim);
            if (strlen($baz) < 2) continue;
            $k = hp_bos_kullanici($baz, $harita);
            if (ek_hesap_kaydet($k, $ortakHash, $yetki, ad_bas($isim), true)) {
                $harita[strtolower($k)] = true;
                $isimHarita[$anahtar] = $k;
                hp_puantaj_bagla($k, $isim);
                $acilan[] = ad_bas($isim) . ' → ' . $k;
            }
        }
        $_SESSION['hp_toplu_sonuc'] = $acilan;
        hp_don(count($acilan) . ' yeni hesap açıldı' . ($atlanan ? " ($atlanan kişinin zaten hesabı vardı, atlandı)" : '') . '. İlk girişte herkes kendi şifresini belirleyecek.');
    }

    hp_don('Bilinmeyen işlem.');
}

$t = csrf();
$mesaj = $_SESSION['hp_mesaj'] ?? ''; unset($_SESSION['hp_mesaj']);
$topluSonuc = $_SESSION['hp_toplu_sonuc'] ?? []; unset($_SESSION['hp_toplu_sonuc']);
$kutu = $mesaj !== '' ? '<p class="callout" role="status">' . e($mesaj) . '</p>' : '';
if ($topluSonuc) {
    $kutu .= '<div class="callout"><b>Yeni açılan kullanıcı adları:</b><pre class="mono" style="margin:8px 0 0;white-space:pre-wrap;font-size:13px">' . e(implode("\n", $topluSonuc)) . '</pre></div>';
}

$yetkiSecenek = function ($secili = 'asistan') use ($izinliYetkiler) {
    $h = '';
    foreach ($izinliYetkiler as $k => $et) {
        $h .= '<option value="' . e($k) . '"' . ($secili === $k ? ' selected' : '') . '>' . e($et) . '</option>';
    }
    return $h;
};

// Puantaj listesinde henüz hesabı olmayan aktif asistan sayısı
$pd = hp_puantaj_oku();
$hesapsizSayi = 0;
foreach ($pd['asistanlar'] ?? [] as $a) {
    if (($a['durum'] ?? 'aktif') === 'aktif' && (empty($a['kullanici']) || !kullanici_bul($a['kullanici']))) $hesapsizSayi++;
}

$hesaplar = tum_ek_hesaplar();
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
            . '<input type="text" name="s" placeholder="Yeni geçici şifre" style="width:135px" autocomplete="off">'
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

$puantajTopluKutu = $hesapsizSayi > 0 ? '
    <form method="post">
      <input type="hidden" name="t" value="' . $t . '">
      <input type="hidden" name="is" value="toplu">
      <input type="hidden" name="kaynak" value="puantaj">
      <input type="hidden" name="yetki" value="asistan">
      <b>Puantaj listesindeki asistanlara toplu hesap aç (' . $hesapsizSayi . ' kişi)</b>
      <input type="text" name="s" placeholder="Ortak geçici şifre (ör. kanuni2026)" required minlength="4" autocomplete="off" style="min-width:230px">
      <button class="chip" type="submit">Hepsine hesap aç</button>
      <small>Puantaj listesinde kayıtlı olup henüz hesabı olmayan aktif asistanlara otomatik <code>ad.soyad</code> kullanıcı adıyla hesap açar. Herkes ilk girişinde kendi yeni şifresini belirler.</small>
    </form>' : '';

sayfa('Hesaplar ve yetkiler', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Hesaplar ve yetkiler</div>
    <h1>Hesaplar ve yetkiler</h1>
    <p class="lede">Kişiye özel giriş hesapları. Yeni açılan veya şifresi sıfırlanan her hesap, ilk girişinde yeni şifre belirlemek zorundadır. Ortak asistan hesabı bundan etkilenmez.</p>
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

  <div class="yonetim-ust">
    <form method="post">
      <input type="hidden" name="t" value="' . $t . '">
      <input type="hidden" name="is" value="ekle">
      <b>Tek hesap ekle</b>
      <input name="isim" id="hp-isim" placeholder="Ad Soyad (ör. Kübra Köse)" autocomplete="off">
      <input name="k" id="hp-kul" placeholder="Kullanıcı adı (boşsa otomatik)" autocomplete="off">
      <select name="yetki" aria-label="Yetki">' . $yetkiSecenek('asistan') . '</select>
      <input type="text" name="s" placeholder="Geçici şifre (en az 4 kr.)" required minlength="4" autocomplete="off">
      <button class="chip" type="submit">Hesap aç</button>
      <small>Ad Soyad yazarsanız kullanıcı adı (<code>ad.soyad</code>) otomatik üretilir ve puantaj listesindeki kaydıyla eşleşir. Kişi ilk girişinde en az 8 karakterli yeni şifre belirler.</small>
    </form>' . $puantajTopluKutu . '
    <details class="kat" style="margin:0">
      <summary><b>İsim listesi yapıştırarak toplu hesap aç</b><span class="c">Asistanlar veya hocalar için</span></summary>
      <form method="post" style="border:0;padding:10px 0 12px;margin:0;border-top:1px solid var(--line)">
        <input type="hidden" name="t" value="' . $t . '">
        <input type="hidden" name="is" value="toplu">
        <input type="hidden" name="kaynak" value="metin">
        <textarea name="liste" rows="5" placeholder="Her satıra bir Ad Soyad yazın veya yapıştırın" style="width:100%;font:inherit;padding:8px;border:1px solid var(--line);border-radius:8px;background:var(--bg)" required></textarea>
        <select name="yetki" aria-label="Yetki">' . $yetkiSecenek('asistan') . '</select>
        <input type="text" name="s" placeholder="Ortak geçici şifre (ör. kanuni2026)" required minlength="4" autocomplete="off" style="min-width:230px">
        <button class="chip" type="submit">Toplu hesap aç</button>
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
    if(!isim||!kul)return;
    kul.addEventListener("input",function(){elle=kul.value.trim()!=="";});
    isim.addEventListener("input",function(){
      if(elle)return;
      var s=isim.value.replace(/İ/g,"i").replace(/I/g,"ı").toLowerCase();
      var m={"ı":"i","ş":"s","ğ":"g","ü":"u","ö":"o","ç":"c","â":"a","î":"i","û":"u"};
      s=s.replace(/[ışğüöçâîû]/g,function(c){return m[c]||c;}).replace(/[^a-z0-9]+/g,".").replace(/^\.+|\.+$/g,"");
      kul.value=s.slice(0,40);
    });
  })();
  </script>');
