<?php
// Eğitim bölümü ortak işlevleri: oturum, roller, güvenli yol, sayfa çerçevesi.
// Hesaplar yalnızca sunucuda durur (depoda yok):
//   .htsifre.php       → eski ortak asistan hesabı; 2026-12'de kaldırıldı, kod artık okumaz (giriş, oturum ve kurulumda yok sayılır)
//   .htasistanlar.php  → bireysel asistan ve puantaj sorumlusu hesapları
//   .htyonetici.php    → ana yönetici hesabı (site sahibi / admin)
//   .htyoneticiler.php → başasistan ve hoca (öğretim üyesi) hesapları
//   .htpuantaj.php     → puantaj, rotasyon, Eğitim ASM verileri ve asistan profil formu bilgileri (telefon dahil) + değişiklik kaydı
// Bireysel hesaplar ilk girişte (ve şifre sıfırlanınca) sifre.php'den kendi şifresini belirlemek zorundadır.
//   .htmetinler.php → admin'in sayfa üzerinden düzenlediği yazılar (metin() ve metin.php; aşağıda "Düzenlenebilir yazılar")
//   .htkalici.php   → kalıcı girişler ("bu cihazda oturumu açık tut"): belirteç özeti → hesap; aşağıda "Kalıcı giriş"
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'ortak.php') { http_response_code(403); exit; }

date_default_timezone_set('Europe/Istanbul');
// basename/pathinfo yerel ayara bağlıdır; "C" yerelinde Ç, İ, Ü gibi baş harfleri yutar. UTF-8 yereli seç.
setlocale(LC_CTYPE, 'C.UTF-8', 'C.utf8', 'en_US.UTF-8', 'tr_TR.UTF-8');
function son_ad($yol) { $yol = rtrim((string)$yol, '/'); $i = strrpos($yol, '/'); return $i === false ? $yol : substr($yol, $i + 1); }
session_set_cookie_params(['path' => '/egitim/', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

const ASISTAN_CFG = __DIR__ . '/.htsifre.php';
const YONETICI_CFG = __DIR__ . '/.htyonetici.php';
const EK_ASISTAN_CFG = __DIR__ . '/.htasistanlar.php';
const EK_YONETICI_CFG = __DIR__ . '/.htyoneticiler.php';
const PUANTAJ_CFG = __DIR__ . '/.htpuantaj.php';
const KALICI_CFG = __DIR__ . '/.htkalici.php';
if (!defined('METIN_CFG')) define('METIN_CFG', __DIR__ . '/.htmetinler.php');   // testler geçici dosya verir

const YETKI_ADLARI = [
    'admin'      => 'Admin (Ana Yönetici)',
    'basasistan' => 'Başasistan',
    'hoca'       => 'Hoca (Öğretim Üyesi)',
    'puantaj'    => 'Puantaj Sorumlusu',
    'asistan'    => 'Asistan',
    'sahu'       => 'SAHU Hekimi',
    'ortak'      => 'Ortak Asistan Hesabı',
];
const KALICI_CEREZ = 'kah_kalici';
const KALICI_GUN = 400;      // tarayıcıların çerez için tanıdığı en uzun süre; her kullanımda yeniden başlar
const ARSIV = __DIR__ . '/arsiv';
const COP = ARSIV . '/.cop';
const IZINLI = ['pdf','doc','docx','ppt','pptx','pps','ppsx','xls','xlsx','odt','odp','ods','rtf','txt','csv',
                'jpg','jpeg','png','gif','webp','mp4','m4v','webm','mp3','m4a','zip'];
const TARAYICIDA = ['pdf','jpg','jpeg','png','gif','webp','mp4','m4v','webm','mp3','m4a','txt'];

// ---- Kalıcı giriş ----
// PHP oturumu tarayıcı kapanınca ya da ~24 dk kullanılmayınca biter. Girişte cihaza rastgele bir belirteç çerezi
// verilir; sunucuda yalnızca özeti (sha256) ve hangi hesaba ait olduğu durur. Oturum bitmişse belirteçle yeniden
// açılır. Kayıt, hesabın o andaki şifre özetinin izini taşır: şifre değişince ya da hesap silinince iz tutmaz,
// o hesabın bütün kalıcı girişleri düşer. Çıkış yalnızca o cihazın belirtecini siler.
function kalici_dosya($yaz, $f) {
    $h = @fopen(KALICI_CFG, $yaz ? 'c+' : 'r');
    if (!$h) return $f([]);
    flock($h, $yaz ? LOCK_EX : LOCK_SH);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $d = $i === false ? [] : (json_decode(substr($s, $i + 1), true) ?: []);
    $once = $d;
    $sonuc = $f($d);
    if ($yaz && $d !== $once) {
        rewind($h); ftruncate($h, 0);
        fwrite($h, "<?php exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($h); @chmod(KALICI_CFG, 0600);
    }
    flock($h, LOCK_UN); fclose($h);
    return $sonuc;
}
function kalici_cerez($deger) {
    setcookie(KALICI_CEREZ, $deger, ['expires' => $deger === '' ? 1 : time() + KALICI_GUN * 86400, 'path' => '/egitim/',
        'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
    if ($deger === '') unset($_COOKIE[KALICI_CEREZ]); else $_COOKIE[KALICI_CEREZ] = $deger;
}
function kalici_gelen() {
    $c = $_COOKIE[KALICI_CEREZ] ?? '';
    return (is_string($c) && preg_match('/^[a-f0-9]{64}$/', $c)) ? $c : null;
}
// Ek hesap kaydını tek biçime çevirir. Eski düz şifre özeti kayıtları henüz yeni şifre belirlemediği için ilk=true sayılır;
// .htyoneticiler.php içindeki eski kayıt veya kullanıcı adı "sercan" ile başlayan eski kayıt doğrudan 'basasistan' yetkisi alır.
function ek_kayit_norm($deger, $varsayilan_yetki = 'asistan', $hesap_adi = '') {
    if (is_string($deger)) {
        $sercan = stripos((string)$hesap_adi, 'sercan') === 0;
        $yetki = $sercan ? 'basasistan' : $varsayilan_yetki;
        $isim = $sercan ? 'Sercan Şentürk' : '';
        return ['hash' => $deger, 'yetki' => $yetki, 'isim' => $isim, 'ilk' => true, 'tel' => '', 'birim' => ''];
    }
    if (!is_array($deger)) return ['hash' => '', 'yetki' => $varsayilan_yetki, 'isim' => '', 'ilk' => true, 'tel' => '', 'birim' => ''];
    $yetki = (string)($deger['yetki'] ?? $varsayilan_yetki);
    if (!in_array($yetki, ['basasistan', 'hoca', 'puantaj', 'asistan', 'sahu'], true)) $yetki = $varsayilan_yetki;
    return [
        'hash'  => (string)($deger['hash'] ?? ''),
        'yetki' => $yetki,
        'isim'  => trim((string)($deger['isim'] ?? '')),
        'ilk'   => array_key_exists('ilk', $deger) ? !empty($deger['ilk']) : true,
        'tel'   => preg_match('/^05\d{9}$/', (string)($deger['tel'] ?? '')) ? $deger['tel'] : '',
        'birim' => mb_substr(trim((string)($deger['birim'] ?? '')), 0, 60),   // SAHU'nun kendi yazdığı çalıştığı ASM
    ];
}

// Kullanıcı adına göre tüm hesap dosyalarında (büyük/küçük harf duyarsız) arama yapar.
function kullanici_bul($aranan) {
    $aranan = trim((string)$aranan);
    if ($aranan === '') return null;
    foreach ([
        ['dosya' => YONETICI_CFG, 'rol' => 'yonetici', 'yetki' => 'admin', 'ana' => true],
        // Ortak asistan hesabı (ASISTAN_CFG) bilerek yok: herkes kendi adına açılmış hesapla girer.
    ] as $t) {
        $c = hesap_oku($t['dosya']);
        if ($c && !empty($c['kullanici']) && strcasecmp($c['kullanici'], $aranan) === 0) {
            return [
                'dosya' => $t['dosya'], 'ad' => (string)$c['kullanici'], 'ek' => false, 'ana' => $t['ana'],
                'rol' => $t['rol'], 'yetki' => $t['yetki'], 'isim' => '', 'ilk' => false, 'hash' => (string)$c['hash'],
            ];
        }
    }
    foreach ([
        ['dosya' => EK_YONETICI_CFG, 'varsayilan' => 'basasistan'],
        ['dosya' => EK_ASISTAN_CFG,  'varsayilan' => 'asistan'],
    ] as $t) {
        foreach (ek_hesaplar($t['dosya']) as $ad => $ham) {
            if (strcasecmp((string)$ad, $aranan) !== 0) continue;
            $n = ek_kayit_norm($ham, $t['varsayilan'], (string)$ad);
            if ($n['hash'] === '') continue;
            $yon = in_array($n['yetki'], ['basasistan', 'hoca'], true);
            return [
                'dosya' => $t['dosya'], 'ad' => (string)$ad, 'ek' => true, 'ana' => false,
                'rol' => $yon ? 'yonetici' : 'asistan', 'yetki' => $n['yetki'],
                'isim' => $n['isim'], 'ilk' => $n['ilk'], 'hash' => $n['hash'], 'tel' => $n['tel'], 'birim' => $n['birim'],
            ];
        }
    }
    return null;
}

// Tüm bireysel ek hesapları (başasistan, hoca, puantaj, asistan) birleşik liste olarak döndürür.
function tum_ek_hesaplar() {
    $liste = [];
    foreach ([
        ['dosya' => EK_YONETICI_CFG, 'varsayilan' => 'basasistan'],
        ['dosya' => EK_ASISTAN_CFG,  'varsayilan' => 'asistan'],
    ] as $t) {
        foreach (ek_hesaplar($t['dosya']) as $ad => $ham) {
            $n = ek_kayit_norm($ham, $t['varsayilan'], (string)$ad);
            if ($n['hash'] === '') continue;
            $liste[(string)$ad] = $n + ['ad' => (string)$ad, 'dosya' => $t['dosya']];
        }
    }
    ksort($liste, SORT_NATURAL | SORT_FLAG_CASE);
    return $liste;
}

// Bireysel ek hesabı yetkisine uygun dosyaya kaydeder; diğer dosyada eski kaydı varsa temizler.
// $tel: 05xxxxxxxxx; null verilirse hesabın mevcut telefonu korunur (şifre/yetki güncellemeleri numarayı silmez).
function ek_hesap_kaydet($ad, $hash, $yetki, $isim = '', $ilk = true, $tel = null, $birim = null) {
    $tel = $tel ?? (kullanici_bul($ad)['tel'] ?? '');
    $birim = $birim ?? (kullanici_bul($ad)['birim'] ?? '');
    if (!in_array($yetki, ['basasistan', 'hoca', 'puantaj', 'asistan', 'sahu'], true)) $yetki = 'asistan';
    $hedef = in_array($yetki, ['basasistan', 'hoca'], true) ? EK_YONETICI_CFG : EK_ASISTAN_CFG;
    $diger = $hedef === EK_YONETICI_CFG ? EK_ASISTAN_CFG : EK_YONETICI_CFG;

    $dDiger = ek_hesaplar($diger);
    $degistiDiger = false;
    foreach (array_keys($dDiger) as $k) {
        if (strcasecmp((string)$k, $ad) === 0) { unset($dDiger[$k]); $degistiDiger = true; }
    }
    if ($degistiDiger && !ek_hesaplar_yaz($dDiger, $diger)) return false;

    $dHedef = ek_hesaplar($hedef);
    foreach (array_keys($dHedef) as $k) {
        if (strcasecmp((string)$k, $ad) === 0 && (string)$k !== $ad) unset($dHedef[$k]);
    }
    $dHedef[$ad] = [
        'hash'  => $hash,
        'yetki' => $yetki,
        'isim'  => trim((string)$isim),
        'ilk'   => (bool)$ilk,
    ];
    if ($tel !== '') $dHedef[$ad]['tel'] = $tel;
    if ($birim !== '') $dHedef[$ad]['birim'] = $birim;
    return ek_hesaplar_yaz($dHedef, $hedef);
}

function ek_hesap_sil($ad) {
    $silindi = false;
    foreach ([EK_YONETICI_CFG, EK_ASISTAN_CFG] as $dosya) {
        $d = ek_hesaplar($dosya);
        foreach (array_keys($d) as $k) {
            if (strcasecmp((string)$k, $ad) === 0) {
                unset($d[$k]);
                if (!ek_hesaplar_yaz($d, $dosya)) return false;
                $silindi = true;
            }
        }
    }
    return $silindi;
}

function oturum_yaz($hesap) {
    $_SESSION['ok'] = 1;
    $_SESSION['rol'] = $hesap['rol'];
    $_SESSION['yetki'] = $hesap['yetki'];
    $_SESSION['ana'] = !empty($hesap['ana']);
    $_SESSION['kullanici'] = $hesap['ad'];
    $_SESSION['isim'] = $hesap['isim'] ?? '';
    $_SESSION['ek'] = !empty($hesap['ek']);
    $_SESSION['ilk'] = !empty($hesap['ilk']);
}

// Hesap kaydı: geriye dönük uyumluluk için korunur; kullanıcı adına göre güncel kaydı döndürür.
function hesap_kaydi($yon, $ek, $ad) {
    return kullanici_bul($ad);
}
// Bu cihazın belirtecini siler (çıkış).
function kalici_sil() {
    if ($c = kalici_gelen()) kalici_dosya(true, function (&$d) use ($c) { unset($d[hash('sha256', $c)]); });
    if (isset($_COOKIE[KALICI_CEREZ])) kalici_cerez('');
}
// Açık oturumun hesabı için bu cihaza yeni belirteç verir; cihazın eski belirteci silinir.
function kalici_ver() {
    $hesap = oturum_hesabi();
    if (!$hesap) return;
    $eski = kalici_gelen();
    $yeni = bin2hex(random_bytes(32));
    $kayit = ['yon' => $hesap['rol'] === 'yonetici', 'ek' => $hesap['ek'], 'ad' => $hesap['ad'], 'iz' => hash('sha256', $hesap['hash']), 't' => time(), 's' => time()];
    kalici_dosya(true, function (&$d) use ($eski, $yeni, $kayit) {
        if ($eski) unset($d[hash('sha256', $eski)]);
        $sinir = time() - KALICI_GUN * 86400;
        foreach ($d as $k => $x) if (($x['s'] ?? 0) < $sinir) unset($d[$k]);
        $d[hash('sha256', $yeni)] = $kayit;
    });
    kalici_cerez($yeni);
}
// Şifre değişiminden sonra: bu cihaz kalıcı giriş kullanıyorsa belirteci yeni şifreye göre yenilenir (cihaz açık kalır).
function kalici_yenile() { if (kalici_gelen()) kalici_ver(); }
// Oturum yoksa ve cihaz geçerli bir belirteç taşıyorsa oturumu yeniden açar.
function kalici_dene() {
    if (!empty($_SESSION['ok']) || !isset($_COOKIE[KALICI_CEREZ])) return;
    $c = kalici_gelen();
    $ozet = $c ? hash('sha256', $c) : '';
    $x = $c ? kalici_dosya(false, function ($d) use ($ozet) { return $d[$ozet] ?? null; }) : null;
    $hesap = (is_array($x) && ($x['s'] ?? 0) >= time() - KALICI_GUN * 86400)
        ? kullanici_bul((string)($x['ad'] ?? '')) : null;
    if (!$hesap || !hash_equals((string)($x['iz'] ?? ''), hash('sha256', $hesap['hash']))) { kalici_sil(); return; }
    session_regenerate_id(true);
    oturum_yaz($hesap);
    if ($x['s'] < time() - 86400) {     // son kullanım ve çerez süresi günde en çok bir kez yenilenir
        kalici_dosya(true, function (&$d) use ($ozet) { if (isset($d[$ozet])) $d[$ozet]['s'] = time(); });
        kalici_cerez($c);
    }
}
// Açık oturum varsa yetki / ilk-şifre değişikliklerini ve silinen hesapları anında yansıtır.
function oturum_tazele() {
    if (empty($_SESSION['ok'])) return;
    $ad = $_SESSION['kullanici'] ?? '';
    // Eski ortak asistan oturumları (kişiye özgü olmayan, admin olmayan) kapanır; aynı adla açılmış bir kişisel hesaba da dönüşmez.
    if (empty($_SESSION['ek']) && hesap_yetki() !== 'admin') { oturum_kapat(); return; }
    if (!is_string($ad) || $ad === '') return;
    $h = kullanici_bul($ad);
    if (!$h) { oturum_kapat(); return; }
    oturum_yaz($h);
}
kalici_dene();
oturum_tazele();
// Çıkış: oturum ve bu cihazın kalıcı girişi kapanır.
function oturum_kapat() { kalici_sil(); $_SESSION = []; session_destroy(); }

function rol() {
    if (empty($_SESSION['ok'])) return null;
    return ($_SESSION['rol'] ?? 'asistan') === 'yonetici' ? 'yonetici' : 'asistan';
}

function hesap_yetki() {
    if (empty($_SESSION['ok'])) return null;
    if (!empty($_SESSION['yetki'])) return (string)$_SESSION['yetki'];
    if (($_SESSION['rol'] ?? '') === 'yonetici') return (!array_key_exists('ana', $_SESSION) || !empty($_SESSION['ana'])) ? 'admin' : 'basasistan';
    return empty($_SESSION['ek']) ? 'ortak' : 'asistan';
}

// Ana yönetici (Admin): .htyonetici.php hesabıyla girilmiş oturum.
function ana_yonetici() { return hesap_yetki() === 'admin'; }

// Başasistan veya Admin: hesap açma (asistan/puantaj) ve klinik yönetimi yapabilir.
function hesap_yonetim_yetkisi() { return in_array(hesap_yetki(), ['admin', 'basasistan'], true); }

// Puantaj, rotasyon ve Eğitim ASM düzenleme / onay / belge indirme yetkisi: Admin, Başasistan ve Puantaj sorumlusu.
function puantaj_yetkisi() { return in_array(hesap_yetki(), ['admin', 'basasistan', 'puantaj'], true); }

// Puantaj ve rotasyon tam listesini görüntüleme yetkisi (Hocalar da görebilir).
// Asistan listesi (ad, TC, telefon, başlangıç, birim) ve Excel indirme: admin, başasistan, puantaj sorumlusu, hoca.
function asistan_listesi_yetkisi() { return in_array(hesap_yetki(), ['admin', 'basasistan', 'puantaj', 'hoca'], true); }
// Asistan profil sayfası: admin, başasistan ve hoca herkesinkini; bireysel asistan hesabı yalnızca kendisininkini görür.
function asistan_profil_herkes() { return in_array(hesap_yetki(), ['admin', 'basasistan', 'hoca'], true); }
// Bireysel asistan hesabı da listeyi görür, ama T.C. sütunu ve Excel çıktısı olmadan (yalnız ad, telefon, başlangıç, birim).
function asistan_listesi_gorur() { return asistan_listesi_yetkisi() || asistan_sayilir(); }
function puantaj_gor_yetkisi() { return in_array(hesap_yetki(), ['admin', 'basasistan', 'puantaj', 'hoca'], true); }

// Oturum, herkesin ortak kullandığı asistan hesabıyla (.htsifre.php) mı açılmış?
function ortak_asistan() { return hesap_yetki() === 'ortak'; }
// Asistan gibi işlem gören bireysel hesap: Asistan, Başasistan ve Puantaj Sorumlusu (kendi adına açılmış ek hesap).
// Profilim, Tezim, ilk giriş profil formu ve puantaj kaydı eşleşmesi bu kümeye açıktır. Admin, hoca ve ortak hesap dışındadır.
function yetki_asistan_sayilir($yetki) { return in_array($yetki, ['asistan', 'basasistan', 'puantaj'], true); }
// SAHU hekimi: yalnızca akademik takvim, kütüphane, sunum ve şifre; puantaj, çalışma listesi, oryantasyon, tez, liste ve profil kapalı.
function sahu_hesabi() { return hesap_yetki() === 'sahu'; }
// SAHU çalıştığı yeri henüz yazmadıysa ve "şimdi değil" demediyse ana sayfadan sahu-birim.php'ye yönlendirilir.
function sahu_birim_gerekli() {
    return sahu_hesabi() && !sifre_degismeli() && empty($_SESSION['birim_gec']) && (kullanici_bul((string)($_SESSION['kullanici'] ?? ''))['birim'] ?? '') === '';
}
function sahu_engel() { if (sahu_hesabi()) { dur(403, 'Bu sayfa SAHU hesabına açık değildir.'); } }
function asistan_sayilir() { return !empty($_SESSION['ek']) && yetki_asistan_sayilir(hesap_yetki()); }

// Bireysel hesap ilk girişinde (ya da şifresi sıfırlandığında) yeni şifre belirlemek zorunda mı?
function sifre_degismeli() { return !empty($_SESSION['ok']) && !empty($_SESSION['ek']) && !empty($_SESSION['ilk']); }

// Oturumu açan hesabın kaydı.
function oturum_hesabi() {
    $ad = $_SESSION['kullanici'] ?? null;
    if (!rol() || !is_string($ad) || $ad === '') return null;
    return kullanici_bul($ad);
}

// Ad Soyad içindeki kelimeleri Türkçe karakterleri sadeleştirerek küçük harf ASCII dizisine çevirir.
function kullanici_kelimeler($isim) {
    $s = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], trim((string)$isim)), 'UTF-8');
    $s = strtr($s, ['ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u', "\u{307}" => '']);
    return preg_split('/[^a-z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

// İlk adı tekil olanlar için "ad" ("baris"), ilk adı çakışanlar için iki isim ya da ad+soyad ("elifgokce", "elifay", "elifban") üretir.
function kullanici_adi_uret($isim, $cakisanIlkAdlar = []) {
    $w = kullanici_kelimeler($isim);
    if (!$w) return '';
    if (!empty($cakisanIlkAdlar[$w[0]]) && count($w) >= 2) {
        return substr($w[0] . $w[1], 0, 40);
    }
    return substr($w[0], 0, 40);
}

// İsim listesi için mevcut isimler ve mevcut kullanıcı adlarıyla çakışmayacak kullanıcı adlarını önerir ([indeks => kullanici_adi]).
function kullanici_adlari_oner($isimListesi, $mevcutIsimler = [], $mevcutKullanicilar = []) {
    $tumKisi = [];
    foreach ($mevcutIsimler as $ad) {
        $k = trim(kat_katla($ad));
        $w = kullanici_kelimeler($ad);
        if ($k !== '' && $w) $tumKisi[$k] = $w;
    }
    foreach ($isimListesi as $ad) {
        $k = trim(kat_katla($ad));
        $w = kullanici_kelimeler($ad);
        if ($k !== '' && $w && !isset($tumKisi[$k])) $tumKisi[$k] = $w;
    }
    $ilkSayi = [];
    foreach ($tumKisi as $w) {
        $ilkSayi[$w[0]] = ($ilkSayi[$w[0]] ?? 0) + 1;
    }

    $alinmis = [];
    foreach ($mevcutKullanicilar as $k => $v) {
        if (is_int($k)) $alinmis[strtolower((string)$v)] = '';
        else $alinmis[strtolower((string)$k)] = trim(kat_katla((string)$v));
    }

    $onerilen = [];
    foreach ($isimListesi as $idx => $isim) {
        $w = kullanici_kelimeler($isim);
        if (!$w) continue;
        $adKey = trim(kat_katla($isim));
        $ilk = substr($w[0], 0, 40);
        $ilkCakisiyor = ($ilkSayi[$w[0]] ?? 0) > 1
            || (isset($alinmis[$ilk]) && $alinmis[$ilk] !== $adKey)
            || strlen($ilk) < 2;

        if ($ilkCakisiyor && count($w) >= 2) {
            $aday = substr($w[0] . $w[1], 0, 40);
            if ((isset($alinmis[$aday]) || strlen($aday) < 2) && count($w) >= 3) {
                $aday3 = substr($w[0] . $w[1] . $w[2], 0, 40);
                if (!isset($alinmis[$aday3])) $aday = $aday3;
            }
        } else {
            $aday = $ilk;
        }

        if (strlen($aday) < 2) {
            $aday = substr(implode('', $w), 0, 40);
            if (strlen($aday) < 2) continue;
        }
        if (isset($alinmis[$aday])) {
            $baz = substr($aday, 0, 36);
            for ($n = 2; isset($alinmis[$baz . $n]); $n++);
            $aday = $baz . $n;
        }
        $alinmis[$aday] = $adKey;
        $onerilen[$idx] = $aday;
    }
    return $onerilen;
}

// Bireysel asistan hesabı şifresini belirledikten sonra profil formunu (profil.php) doldurmak zorunda mı?
// Profili boş olan mevcut asistanlar da bir sonraki girişte yönlendirilir. Doldurunca ya da "Şimdilik geç" denince
// oturum boyunca bir daha sorulmaz (geçilirse bir sonraki girişte yine sorulur). Hesabı puantaj listesiyle eşleşmeyen
// ve ismi olmayan hesaplar için form açılmaz.
function profil_gerekli() {
    if (empty($_SESSION['ok']) || empty($_SESSION['ek']) || !asistan_sayilir() || sifre_degismeli()) return false;
    if (!empty($_SESSION['profil_tamam']) || !empty($_SESSION['profil_gec'])) return false;
    require_once __DIR__ . '/puantaj-motor.php';
    $ben = pt_oturum_kisisi(pt_oku());
    if (!$ben) return trim((string)($_SESSION['isim'] ?? '')) !== '';
    if (pt_profil_dolu($ben)) { $_SESSION['profil_tamam'] = true; return false; }
    return true;
}

// Girişsiz açılan bir Eğitim sayfası (ör. WhatsApp'tan gelen hazır doldurulmuş "Sunum ekle" bağlantısı) girişten sonra açılır.
// Yalnızca bu klasördeki bir .php sayfası, yalnızca GET, 30 dakika içinde; göreli adres olduğundan başka siteye yönlendirmez.
function giris_donus_kaydet() {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
    $s = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!preg_match('/^[a-z0-9-]+\.php$/', $s) || $s === 'index.php') return;
    $q = (string)($_SERVER['QUERY_STRING'] ?? '');
    if (strlen($q) > 1500 || preg_match('/[\r\n]/', $q)) $q = '';
    $_SESSION['donus'] = ['u' => $s . ($q !== '' ? '?' . $q : ''), 't' => time()];
}
function giris_donus_al() {
    $d = $_SESSION['donus'] ?? null;
    unset($_SESSION['donus']);
    if (!is_array($d) || (time() - (int)($d['t'] ?? 0)) > 1800) return '';
    $u = (string)($d['u'] ?? '');
    return preg_match('/^[a-z0-9-]+\.php(\?[^\r\n]*)?$/', $u) && strpos($u, 'index.php') !== 0 ? $u : '';
}

function giris_sart($yonetici = false, $sifre_sayfasi = false, $profil_sayfasi = false) {
    $r = rol();
    if (!$r) { giris_donus_kaydet(); header('Location: ./'); exit; }
    if (!$sifre_sayfasi && sifre_degismeli()) { header('Location: sifre.php'); exit; }
    if (!$sifre_sayfasi && !$profil_sayfasi && profil_gerekli()) { header('Location: profil.php'); exit; }
    if (!$sifre_sayfasi && !$profil_sayfasi && ay_sorusu_gerekli()) { header('Location: ay-soru.php'); exit; }
    if ($yonetici && $r !== 'yonetici') { dur(403, 'Bu sayfa yalnızca yönetici hesabına açıktır.'); }
}

// Her ayın ilk girişinde "Bu ay neredesiniz?" sorusu (ay-soru.php). Yalnızca asistan sayılan bireysel hesaplara sorulur
// (admin, hoca, ortak hesap ve başasistan/puantaj sorumlusunun kişisel hesabı olmayanlar hariç). Bitişi kesin ve ay sonundan
// sonra olan rotasyondakilere sorulmaz. "Şimdilik geç" yalnızca o oturum için geçerlidir; cevaplayınca o ay bir daha sorulmaz.
function ay_sorusu_gerekli() {
    if (empty($_SESSION['ok']) || empty($_SESSION['ek']) || !asistan_sayilir() || sifre_degismeli()) return false;
    $ay = date('Y-m');
    if (($_SESSION['ay_tamam'] ?? '') === $ay || !empty($_SESSION['ay_gec'])) return false;
    require_once __DIR__ . '/puantaj-motor.php';
    $d = pt_oku();
    $ben = pt_oturum_kisisi($d);
    if (!$ben || ($ben['durum'] ?? 'aktif') === 'ayrildi') return false;
    if (!pt_ay_sorusu_gerekli($d, $ben)) { $_SESSION['ay_tamam'] = $ay; return false; }
    return true;
}

function arsiv_hazirla() {
    foreach ([ARSIV, COP] as $d) if (!is_dir($d)) @mkdir($d, 0755, true);
    $h = ARSIV . '/.htaccess';
    if (!is_file($h)) @file_put_contents($h, "Require all denied\n");
}

function csrf() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_dogrula() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['t'] ?? '')) { dur(400, 'Oturum süresi doldu; sayfayı yenileyin.'); }
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Yetki/hata durumunda telefonda da okunan küçük bir sayfa basar (ana ekran uygulamasında geri dönüş düğmesiyle) ve çıkar.
function dur($kod, $mesaj) {
    http_response_code($kod);
    if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); }
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . e($mesaj) . '</title><link rel="stylesheet" href="/assets/site.css"></head>'
        . '<body><main class="wrap" style="padding-block:40px"><p class="callout" role="alert">' . e($mesaj) . '</p>'
        . '<p><a class="chip" href="javascript:history.back()">‹ Geri</a> <a class="chip" href="/egitim/">Eğitim ana sayfası</a></p></main></body></html>';
    exit;
}

// Klasör/dosya adı: harf (Türkçe dahil), rakam, boşluk ve . - _ ( ) , ; noktayla başlayamaz.
function ad_temizle($ad) {
    $ad = trim(preg_replace('/\s+/u', ' ', (string)$ad));
    if ($ad === '' || mb_strlen($ad) > 120) return null;
    if (!preg_match('/^[\p{L}\p{N} ._\-(),;]+$/u', $ad)) return null;
    if ($ad[0] === '.' || $ad === '..' || substr($ad, -1) === '.') return null;
    return $ad;
}
function uzanti($ad) { $ad = son_ad($ad); $i = strrpos($ad, '.'); return $i === false ? '' : strtolower(substr($ad, $i + 1)); }
function izinli_dosya($ad) { return in_array(uzanti($ad), IZINLI, true); }

// "a/b/c" biçimindeki göreli yolu doğrular; geçersizse null. Boş dize = arşiv kökü.
function yol_temizle($yol) {
    $yol = trim(str_replace('\\', '/', (string)$yol), '/');
    if ($yol === '') return '';
    $parca = [];
    foreach (explode('/', $yol) as $p) {
        $p = ad_temizle($p);
        if ($p === null) return null;
        $parca[] = $p;
    }
    return implode('/', $parca);
}
// Çöp kutusundaki öğe adı: tarih + özgün yolun base64 hâli (yonetim.php ve sunum-degistir.php).
function b64e($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64d($s) { return base64_decode(strtr($s, '-_', '+/')); }
function tam_yol($rel) { return ARSIV . ($rel === '' ? '' : '/' . $rel); }

// Dosyayı gövde olarak gönderir; "Range: bytes=a-b" isteğine 206 ile yalnızca o parçayı verir (video ileri/geri sarma).
// Giriş denetimi çağıran sayfada yapılmış olmalı. Oturum kilidi önce bırakılır: uzun video akışı sürerken
// aynı kullanıcının diğer sayfaları beklemez.
function dosya_gonder($p) {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    // Sunucuda çıktı tamponu ya da sıkıştırma açıksa dosya belleğe birikmesin
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) ob_end_clean();
    $boy = filesize($p);
    $bas = 0; $son = $boy - 1;
    header('Accept-Ranges: bytes');
    $r = $_SERVER['HTTP_RANGE'] ?? '';
    if ($r !== '' && $boy > 0) {
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($r), $m) || ($m[1] === '' && $m[2] === '')) {
            http_response_code(416); header("Content-Range: bytes */$boy"); return;
        }
        if ($m[1] === '') { $bas = max(0, $boy - (int)$m[2]); }
        else { $bas = (int)$m[1]; if ($m[2] !== '') $son = min($son, (int)$m[2]); }
        if ($bas > $son || $bas >= $boy) { http_response_code(416); header("Content-Range: bytes */$boy"); return; }
        http_response_code(206);
        header("Content-Range: bytes $bas-$son/$boy");
    }
    $kalan = $son - $bas + 1;
    header('Content-Length: ' . max(0, $kalan));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD' || $boy === 0) return;
    $h = fopen($p, 'rb');
    if (!$h) return;
    if ($bas > 0) fseek($h, $bas);
    while ($kalan > 0 && !feof($h) && !connection_aborted()) {
        $parca = fread($h, (int)min(1048576, $kalan));
        if ($parca === false || $parca === '') break;
        echo $parca; flush();
        $kalan -= strlen($parca);
    }
    fclose($h);
}

function boyut($b) {
    if ($b < 1024) return $b . ' B';
    if ($b < 1048576) return round($b / 1024) . ' KB';
    return number_format($b / 1048576, 1, ',', '.') . ' MB';
}
function tarih($ts) {
    $ay = ['', 'Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
    $gun = ['Pazar','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi'];
    return date('j', $ts) . ' ' . $ay[(int)date('n', $ts)] . ' ' . date('Y', $ts) . ' ' . $gun[(int)date('w', $ts)];
}

// Klasör içeriği: önce klasörler, sonra dosyalar; Türkçe sıralama. Nokta ile başlayanlar gizli.
function listele($rel) {
    $d = tam_yol($rel);
    $k = []; $f = [];
    foreach (@scandir($d) ?: [] as $ad) {
        if ($ad[0] === '.') continue;
        $p = "$d/$ad";
        if (is_dir($p)) $k[] = $ad; elseif (is_file($p)) $f[] = $ad;
    }
    $sirala = class_exists('Collator') ? [new Collator('tr_TR'), 'compare'] : 'strnatcasecmp';
    usort($k, $sirala); usort($f, $sirala);
    return [$k, $f];
}

function klasor_agaci($rel = '', &$out = []) {
    $out[] = $rel;
    [$k] = listele($rel);
    foreach ($k as $ad) klasor_agaci($rel === '' ? $ad : "$rel/$ad", $out);
    return $out;
}

// Eğitim videoları: dosya adından sıra ve başlık: "1 - Sorumlu Hekim.mp4" → [1, "Sorumlu Hekim"]. Önde tarih ya da grup adı olan
// adlarda ("2026-12-19_ESH_kilavuz-2-ekipler.mp4") son sıra numarası ve ardındaki sözcükler alınır → [2, "Ekipler"].
// Tamamı küçük harf ve Türkçe karaktersiz yazılmış adlar sözcük başları büyük, bilinen sözcükler Türkçe harfle yazılır.
const VIDEO_TR = ['goruntulu' => 'görüntülü', 'kilavuz' => 'kılavuz', 'kilavuzu' => 'kılavuzu', 'egitim' => 'eğitim',
    'saglik' => 'sağlık', 'gorusme' => 'görüşme', 'ozet' => 'özet',
    'giris' => 'giriş', 'kayit' => 'kayıt', 'surec' => 'süreç', 'sureci' => 'süreci', 'gorev' => 'görev', 'gorevleri' => 'görevleri'];
function video_parca($ad) {
    $g = trim(preg_replace('/\.[^.]*$/u', '', $ad));
    // Önde tarih ("2026-12-21_", kesik "026-12-21 ") başlığa girmez
    $g = preg_replace('/^\d{2,4}[-_.]\d{1,2}[-_.]\d{1,2}[\s_\-–.]*/u', '', $g);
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

// Materyal kütüphanesi tür klasörleri (arsiv/Kütüphane/<klasör>) ve dizindeki tür adları.
const KUTUP_TURLERI = ['Seminerler' => 'Seminer', 'Makale Sunumları' => 'Makale Sunumu', 'Olgu Sunumları' => 'Olgu Sunumu',
    'ASM Sunumları' => 'ASM Sunumu', 'Hoca Sunumları' => 'Hoca Sunumu', 'Rehberler' => 'Rehber'];
function nfc($s) { return class_exists('Normalizer') ? (Normalizer::normalize((string)$s, Normalizer::FORM_C) ?: (string)$s) : (string)$s; }
function kutuphane_dizini() {
    $j = ARSIV . '/Kütüphane/.kutuphane.json';
    return is_file($j) ? (json_decode((string)file_get_contents($j), true) ?: []) : [];
}
// Dosya yönetiminde Kütüphane içindeki bir dosya yeniden adlandırılır ya da taşınırsa dizindeki kaydı da onu izler
// (yoksa kayıt "dosyası yok" diye düşer, dosya başlıksız "Yeni eklenenler"e kayardı). Yollar arşive göre: "Kütüphane/Seminerler/a.pptx".
// Başka bir tür klasörüne taşınan sunumun türü de değişir. Kütüphane dışına çıkan dosyanın kaydı dokunulmadan kalır.
function kutuphane_yol_guncelle($eski, $yeni) {
    $on = 'Kütüphane/';
    $eski = nfc($eski); $yeni = nfc($yeni);
    $j = ARSIV . '/Kütüphane/.kutuphane.json';
    if (strpos($eski, $on) !== 0 || !is_file($j)) return false;
    $p = explode('/', $yeni);
    if (count($p) !== 3 || $p[0] !== 'Kütüphane' || !isset(KUTUP_TURLERI[$p[1]])) return false;
    $kilit = fopen(ARSIV . '/Kütüphane/.kutuphane.lock', 'c');
    if ($kilit) flock($kilit, LOCK_EX);
    $dizin = kutuphane_dizini(); $degisti = false;
    foreach ($dizin as &$x) {
        if (nfc($x['path'] ?? '') !== substr($eski, strlen($on))) continue;
        $x['path'] = substr($yeni, strlen($on)); $x['type'] = KUTUP_TURLERI[$p[1]];
        $x['updated'] = date('c'); $x['updated_by'] = rol() ?? '';
        $degisti = true;
    }
    unset($x);
    if ($degisti) {
        @copy($j, ARSIV . '/Kütüphane/.kutuphane.onceki.json');
        $gec = "$j.tmp";
        $degisti = file_put_contents($gec, json_encode($dizin, JSON_UNESCAPED_UNICODE)) !== false && @rename($gec, $j);
    }
    if ($kilit) { flock($kilit, LOCK_UN); fclose($kilit); }
    return $degisti;
}

function kirinti($rel, $sayfa) {
    $h = '<a href="' . $sayfa . '">Dosyalar</a>';
    $acc = '';
    foreach ($rel === '' ? [] : explode('/', $rel) as $p) {
        $acc = $acc === '' ? $p : "$acc/$p";
        $h .= ' › <a href="' . $sayfa . '?y=' . rawurlencode($acc) . '">' . e($p) . '</a>';
    }
    return $h;
}

// Sayfaya özel betiği satır içine gömer: veriyle dolan bölümler (başlık, kartlar, tablo) sayfa ilk çizilmeden doldurulur,
// "Yükleniyor…" ve boş başlık bir an görünüp sonra kaymaz. Betik aynı oturumda, sayfanın sonunda (öğeleri hazırken) çalışır.
function betik_gom($ad) {
    $js = (string)@file_get_contents(dirname(__DIR__) . '/assets/' . $ad);
    if ($js === '' || stripos($js, '</script') !== false) return '<script src="../assets/' . $ad . '" defer></script>';
    return '<script>' . $js . '</script>';
}

function sayfa($baslik, $icerik) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $h = file_get_contents(__DIR__ . '/cerceve.html');
    echo metin_arac_ekle(str_replace(['%BASLIK%', '<!--ICERIK-->'], [e($baslik), $icerik], $h));
    exit;
}

// ---- Düzenlenebilir yazılar ----
// Sayfalardaki açıklama yazıları metin('anahtar', 'varsayılan HTML') ile basılır. Admin bir yazıyı sayfanın üzerinden
// değiştirirse yeni hâli sunucuda .htmetinler.php'ye yazılır (depoda yok; FTP yayını silmez) ve varsayılanın yerine geçer.
// "Varsayılana dön" kaydı siler. Yazılar yalnızca bu (girişli) sayfalarda basıldığı için Eğitim dışına açılmaz.
// $mod: 'satir' tek paragraf (yalnız satır içi biçim), 'blok' birden çok paragraf ve liste.
const METIN_MODLAR = ['satir', 'blok'];
const METIN_SINIR = 20000;   // bir yazının en fazla bayt sayısı

function metinler() {
    $d = is_file(METIN_CFG) ? (require METIN_CFG) : [];
    return is_array($d) ? $d : [];
}
function metinler_yaz($d) {
    ksort($d);
    $ok = file_put_contents(METIN_CFG, "<?php\nreturn " . var_export($d, true) . ";\n", LOCK_EX) !== false;
    if ($ok) { @chmod(METIN_CFG, 0600); if (function_exists('opcache_invalidate')) @opcache_invalidate(METIN_CFG, true); }
    return $ok;
}
function metin_anahtar_gecerli($k) { return is_string($k) && preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/', $k) === 1; }
function metin_duzenleyebilir() { return ana_yonetici(); }

function metin($anahtar, $varsayilan, $mod = 'blok', $etiket = '', $etiketSinif = '') {
    static $m = null;
    if ($m === null) $m = metinler();
    $ozel = isset($m[$anahtar]['html']) && is_string($m[$anahtar]['html']);
    $html = $ozel ? $m[$anahtar]['html'] : $varsayilan;
    $tag = $mod === 'satir' ? 'p' : 'div';
    $sinif = trim(($mod === 'satir' ? '' : 'mt-blok ') . $etiketSinif);
    $a = $sinif !== '' ? ' class="' . e($sinif) . '"' : '';
    if (metin_duzenleyebilir()) {
        $a .= ' data-mt="' . e($anahtar) . '" data-mt-mod="' . e($mod) . '"' . ($etiket !== '' ? ' data-mt-ad="' . e($etiket) . '"' : '') . ($ozel ? ' data-mt-ozel="1"' : '');
    }
    return "<$tag$a>$html</$tag>";
}

// Düzenleyiciden gelen HTML'i güvenli, küçük bir alt kümeye indirir (admin girer ama yine de betik/öznitelik geçmez).
function metin_temizle($html, $mod = 'blok') {
    $html = str_replace(["\r", '&nbsp;', "\xC2\xA0"], ['', ' ', ' '], (string)$html);
    $html = preg_replace('#<(script|style|template|iframe|object)\b[^>]*>.*?</\1\s*>#is', '', $html);
    $html = preg_replace('#<!--.*?-->#s', '', $html);
    $html = preg_replace('#<(/?)(div|h[1-6]|section|article|blockquote)\b[^>]*>#i', '<$1p>', $html);
    if ($mod === 'satir') {
        $html = preg_replace('#</p\s*>\s*<p\b[^>]*>#i', '<br>', $html);
        $izin = '<b><strong><i><em><u><a><br><small><span>';
    } else {
        $izin = '<p><br><b><strong><i><em><u><a><ul><ol><li><small><span>';
    }
    $html = strip_tags($html, $izin);
    $html = preg_replace_callback('#<(/?)([a-zA-Z]+)\b([^>]*)>#', function ($x) {
        $t = strtolower($x[2]);
        if ($t === 'strong') $t = 'b';
        if ($t === 'em') $t = 'i';
        if ($x[1] === '/') return $t === 'br' ? '' : "</$t>";
        if ($t === 'a' && preg_match('#\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $x[3], $h)) {
            $u = trim(html_entity_decode(($h[1] ?? '') !== '' ? $h[1] : ($h[2] ?? ''), ENT_QUOTES, 'UTF-8'));
            if (preg_match('#^(https?://|mailto:|tel:|\./|\.\./|/|\?|\#|[A-Za-z0-9_-]+\.(php|html)\b)#', $u) && strpos($u, '//') !== 0) {
                return '<a href="' . e($u) . '">';
            }
            return '<a>';
        }
        if ($t === 'span' && preg_match('#\bclass\s*=\s*"([^"]*)"#i', $x[3], $c)) {
            $k = array_values(array_intersect(preg_split('/\s+/', $c[1]), ['ak-et', 'muted']));
            if ($k) return '<span class="' . implode(' ', $k) . '">';
        }
        return "<$t>";
    }, $html);
    $html = preg_replace('#<span>(.*?)</span>#s', '$1', $html);
    $html = preg_replace('#<(b|i|u|small|a)>\s*</\1>#', '', $html);
    $html = preg_replace('#<p>(\s|<br>)*</p>#', '', $html);
    $html = preg_replace('#(<br>\s*)+$#', '', trim($html));
    $html = preg_replace('#[ \t]+#', ' ', $html);
    return trim($html);
}

// Admin oturumunda, sayfada düzenlenebilir yazı varsa düzenleme düğmesini ve betiğini ekler.
function metin_arac_ekle($h) {
    if (!metin_duzenleyebilir() || strpos($h, 'data-mt="') === false) return $h;
    $s = '<script>window.MT_T=' . json_encode(csrf()) . ';</script><script src="../assets/metin-duzenle.js" defer></script>';
    $i = strripos($h, '</body>');
    return $i === false ? $h . $s : substr($h, 0, $i) . $s . "\n" . substr($h, $i);
}

function hesap_oku($dosya) { return is_file($dosya) ? (require $dosya) : null; }
function ek_hesaplar($dosya = EK_ASISTAN_CFG) { $d = is_file($dosya) ? (require $dosya) : []; return is_array($d) ? $d : []; }
function ek_hesaplar_yaz($d, $dosya = EK_ASISTAN_CFG) {
    ksort($d);
    $ok = file_put_contents($dosya, "<?php\nreturn " . var_export($d, true) . ";\n", LOCK_EX) !== false;
    if ($ok) { @chmod($dosya, 0600); if (function_exists('opcache_invalidate')) @opcache_invalidate($dosya, true); }
    return $ok;
}
function hesap_yaz($dosya, $kullanici, $sifre) {
    $d = ['kullanici' => $kullanici, 'hash' => password_hash($sifre, PASSWORD_DEFAULT)];
    $ok = file_put_contents($dosya, "<?php\nreturn " . var_export($d, true) . ";\n", LOCK_EX) !== false;
    if ($ok) { @chmod($dosya, 0600); if (function_exists('opcache_invalidate')) @opcache_invalidate($dosya, true); }
    return $ok;
}

// Materyal kütüphanesi ana kategorileri. Kayıtta "kategori" varsa o kullanılır; yoksa konu, eski grup ve başlıktan
// anahtar kelimeyle bulunur (sıra önemli: ilk eşleşen kazanır). Eşleşmeyen "Diğer"e düşer.
const KATEGORILER = ['Aile Hekimliği ve Birinci Basamak', 'Koruyucu Hekimlik', 'İç Hastalıkları', 'Pediatri',
    'Kadın Hastalıkları ve Doğum', 'Geriatri, Evde Sağlık ve Palyatif Bakım', 'Psikiyatri', 'Nöroloji',
    'Cerrahi ve Acil', 'Deri, KBB ve Göz', 'Diğer'];
function kat_katla($s) {
    $s = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], (string)$s), 'UTF-8');
    $s = strtr($s, ['ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u', "\u{307}" => '']);
    return ' ' . trim(preg_replace('/[^a-z0-9]+/', ' ', $s)) . ' ';
}
function kategori_bul($konu, $grup = '', $baslik = '') {
    static $K = [
        'Aile Hekimliği ve Birinci Basamak' => '\b(aile hekim|birinci basamak|wonca|konsultasyon|hekim hasta|iletisim|hasta merkezli|kisi merkezli|biyopsikososyal|etik\b|tibbi hata|kanita dayali|arastirma|istatistik|literatur|makale okuma|surekli bakim|kapsamli bakim|kronik bakim modeli|sevk\b|ekip calismasi|tibbi kayit|soap|icpc|zor hasta|kotu haber)',
        'Koruyucu Hekimlik' => '\b(koruyucu|periyodik|tarama|taramalar|check ?up|izlem|izlemi|izlemleri|asi\b|asilar|asilama|bagisiklama|sigara|tutun|nikotin|obezite|kilo yonetimi|beslenme|diyet|egzersiz|fiziksel aktivite|saglikli yasam|saglik gelistirme|saglik egitimi|risk faktor|kanser tarama|mamografi|smear|kolonoskopi tarama)',
        'Geriatri, Evde Sağlık ve Palyatif Bakım' => '\b(geriatri|yasli|ileri yas|kirilganlik|frailty|polifarmasi|dusme|demans|alzheimer|evde saglik|palyatif|terminal|son donem|basi yara|dekubit|yara bakim|enteral|tup beslenme|bakim veren|agri yonetimi|kanser agri|olum\b|olume)',
        'Pediatri' => '\b(pediatri|cocuk|cocukluk|bebek|yenidogan|neonatal|adolesan|ergen|okul cagi|anne sutu|emzirme|buyume|gelisim|ates nobeti|febril|bronsiolit|krup|otitis media cocuk|infantil|konjenital|kawasaki|rasitizm)',
        'Kadın Hastalıkları ve Doğum' => '\b(gebe|gebelik|dogum|lohusa|postpartum|prenatal|antenatal|preeklampsi|kontrasepsiyon|aile planlamasi|menopoz|menstr|adet\b|amenore|dismenore|polikistik|pkos|vajinit|vajinal|serviks|meme\b|memede|infertil|kadin hastaliklari|jinekoloji|obstetri|ektopik|abortus| ziv |hpv)',
        'Psikiyatri' => '\b(psikiyatri|depresyon|anksiyete|kaygi|panik|bipolar|sizofreni|psikoz|intihar|madde kullan|madde bagim|alkol|bagimlilik|uyku bozuk|insomni|yeme bozuk|dehb|otizm|ruh sagligi|stres\b|tukenmislik|somatizasyon|somatik|obsesif|travma sonrasi|ptsd|antidepresan)',
        'Nöroloji' => '\b(noroloji|basagri|bas agrisi|migren|epilepsi|nobet|inme|serebrovaskuler|parkinson|vertigo|bas donmesi|noropati|multipl skleroz|senkop|periferik sinir|bell\b|tremor)',
        'Cerrahi ve Acil' => '\b(acil|cerrahi|travma|kirik|ortopedi|bel agrisi|boyun agrisi|diz\b|dizde|omuz|kas iskelet|spor yaralan|uroloji|prostat|bph|tas hastaligi|bobrek tasi|hemoroid|fitik|akut karin|apandisit|yanik|zehirlen|resusitasyon|kpr|anafilaksi|sok\b|yara\b|yaralar|sutur|ilk yardim|isirik|cilt kesi|preoperatif|perioperatif|hayvan isirigi)',
        'Deri, KBB ve Göz' => '\b(dermatoloji|deri\b|derisi|cilt|akne|ekzema|egzama|dermatit|psoriazis|sedef|urtiker|kasinti|nevus|mantar|uyuz|kbb|kulak|otit|sinuzit|tonsil|farenjit|burun|epistaksis|isitme|tinnitus|goz\b|gozde|gozun|kirmizi goz|konjonktivit|glokom|katarakt|retinopati|gorme)',
        'İç Hastalıkları' => '\b(dahiliye|ic hastaliklari|hipertansiyon|tansiyon|kan basinci|kardiyo|kalp|koroner|angina|miyokard|aritmi|atriyal|atrial|lipid|dislipidemi|kolesterol|ateroskleroz|diyabet|diabet|insulin|tiroid|hipotiroidi|hipertiroidi|endokrin|adrenal|hipofiz|osteoporoz|vitamin|astim|koah|pnomoni|solunum|oksuruk|tuberkuloz|verem|uyku apne|gastro|reflu|dispepsi|ulser|helikobakter|hepatit|karaciger|siroz|ibs\b|irritabl|inflamatuvar barsak|konstipasyon|diyare|ishal|bobrek|renal|nefro|kby\b|idrar yolu|iye\b|proteinuri|elektrolit|hiponatremi|anemi|demir eksikligi|hematoloji|koagul|antikoagul|varfarin|tromboz|emboli|romatoloji|artrit|gut\b|lupus|fibromiyalji|enfeksiyon|antibiyotik|ates\b|atesli|sepsis|hiv|brusella|kirim kongo|zoonoz|onkoloji|kanser|lenfoma|ilac etkilesim|akilci ilac|laboratuvar|tahlil|hemogram|ekg)',
    ];
    foreach ([$konu, $grup, $baslik] as $s) {
        $s = kat_katla($s);
        if (trim($s) === '') continue;
        foreach ($K as $kat => $re) if (preg_match('/' . $re . '/', $s)) return $kat;
    }
    return 'Diğer';
}
// Kaydın kategorisi: elle verilmişse o, yoksa tahmin.
function kayit_kategori($x) {
    if (!empty($x['kategori']) && in_array($x['kategori'], KATEGORILER, true)) return $x['kategori'];
    if (!empty($x['group']) && in_array($x['group'], KATEGORILER, true)) return $x['group'];
    return kategori_bul($x['topic'] ?? '', $x['group'] ?? '', $x['title'] ?? '');
}

// Danışman unvanları tek biçimde: "doc.dr." → "Doç. Dr.", "Dr Öğr Üyesi" → "Dr. Öğr. Üyesi".
function unvan_ayir($s) {
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    if (!preg_match('/^((?:prof|do[çc]|dr|[öo][ğg]r|[üu]yesi|uzm|ba[şs]asistan|op)\.?\s*)+/iu', $s, $m)) return ['', $s];
    $k = str_replace(' ', '', kat_katla($m[0]));
    $harita = ['profdr' => 'Prof. Dr.', 'docdr' => 'Doç. Dr.', 'drogruyesi' => 'Dr. Öğr. Üyesi', 'drogretimuyesi' => 'Dr. Öğr. Üyesi',
               'uzmdr' => 'Uzm. Dr.', 'opdr' => 'Op. Dr.', 'dr' => 'Dr.', 'prof' => 'Prof. Dr.', 'doc' => 'Doç. Dr.', 'uzm' => 'Uzm. Dr.',
               'basasistanuzmdr' => 'Başasistan Uzm. Dr.'];
    return [$harita[$k] ?? '', trim(substr($s, strlen($m[0])))];
}
function ad_bas($s) {
    return implode(' ', array_map(function ($w) {
        $a = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $w), 'UTF-8');
        $i = mb_substr($a, 0, 1);
        return mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $i), 'UTF-8') . mb_substr($a, 1);
    }, preg_split('/\s+/u', trim(str_replace('.', ' ', (string)$s)), -1, PREG_SPLIT_NO_EMPTY)));
}
// Bilinen unvanlar: akademik programdaki unvanlar + kütüphanede unvanlı yazılmış danışmanlar (ad anahtarı → unvan)
function unvan_haritasi() {
    static $h = null;
    if ($h !== null) return $h;
    $h = [];
    $ak = is_file(ARSIV . '/.akademik.json') ? (json_decode(file_get_contents(ARSIV . '/.akademik.json'), true) ?: []) : [];
    foreach ($ak['unvan'] ?? [] as $ad => $u) { [$uu] = unvan_ayir($u . ' x'); if ($uu) $h[trim(kat_katla($ad))] = $uu; }
    $j = ARSIV . '/Kütüphane/.kutuphane.json';
    foreach ((is_file($j) ? (json_decode(file_get_contents($j), true) ?: []) : []) as $x) {
        [$u, $ad] = unvan_ayir($x['advisor'] ?? '');
        if ($u && $ad !== '' && !isset($h[trim(kat_katla($ad))])) $h[trim(kat_katla($ad))] = $u;
    }
    return $h;
}
// Kliniğin hocaları ve unvanları. Kaynak: Trabzon Üni. Tıp Fakültesi Aile Hekimliği ABD akademik kadro sayfası
// (tipfakultesi.trabzon.edu.tr/S/8691, 27 Ekim 2026 Salı); Ceyhun Yurtsever'in unvanı Çağdaş'tan. Unvan değişince burası güncellenir.
const HOCALAR = [
    'Yılmaz Sezgin' => 'Doç. Dr.', 'Ersan Gürsoy' => 'Doç. Dr.',
    'Volkan Atasoy' => 'Dr. Öğr. Üyesi', 'Mehmet Vatansever' => 'Dr. Öğr. Üyesi',
    'Burcu Aykanat Yurtsever' => 'Dr. Öğr. Üyesi', 'Muhammed Emin Göktepe' => 'Dr. Öğr. Üyesi',
    'Ceyhun Yurtsever' => 'Başasistan Uzm. Dr.',
];
// Yazılan ad bir hocaya uyuyorsa (ilk ad ya da baş harfi + soyadı aynı) hocanın tam adı döner.
function hoca_bul($ad) {
    $w = explode(' ', trim(kat_katla($ad)));
    if (count($w) < 2) return null;
    foreach (array_keys(HOCALAR) as $h) {
        $hw = explode(' ', trim(kat_katla($h)));
        if (end($w) !== end($hw)) continue;
        if ($w[0] === $hw[0] || (strlen($w[0]) === 1 && $w[0] === $hw[0][0])) return $h;
    }
    return null;
}
// "doç.dr. ceyhun YURTSEVER" → "Başasistan Uzm. Dr. Ceyhun Yurtsever": hoca listesindeyse oradaki unvan ve tam ad,
// değilse yazılan unvan düzeltilir (yazılmamışsa biliniyorsa eklenir).
function danisman_duzgun($s) {
    [$u, $ad] = unvan_ayir($s);
    $ad = ad_bas($ad);
    if ($ad === '') return '';
    if ($h = hoca_bul($ad)) return HOCALAR[$h] . ' ' . $h;
    if ($u === '') $u = unvan_haritasi()[trim(kat_katla($ad))] ?? '';
    return trim("$u $ad");
}
