<?php
// Anket bölümü ortak işlevleri: oturum, üye kaydı, doğrulama e-postası, sayfa çerçevesi.
// Türkiye'deki aile hekimliği asistanlarına açıktır; anket açmak da doldurmak da hesap ister.
// Veri yalnızca sunucuda durur (depoda yok):
//   .htuyeler.php → üyeler (ad, e-posta, şifre özeti, kurum, il, asistanlık başlangıcı, doğrulama durumu)
// Kanuni EAH Eğitim hesapları (egitim/ hesap dosyaları) kayıt olmadan aynı kullanıcı adı ve şifreyle girer;
// ilk girişte burada onlar için bir üye kaydı açılır. Ortak asistan hesabı giremez (kişiye özgü değil).
// IP adresi kaydedilmez.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'ortak.php') { http_response_code(403); exit; }

// Sunucu PHP 7 olabilir: PHP 8'in metin işlevleri yoksa burada tanımlanır (yoksa girişte HTTP 500 çıkar).
if (!function_exists('str_contains')) { function str_contains($h, $n) { return $n === '' || strpos((string)$h, (string)$n) !== false; } }
if (!function_exists('str_starts_with')) { function str_starts_with($h, $n) { return strncmp((string)$h, (string)$n, strlen((string)$n)) === 0; } }
if (!function_exists('str_ends_with')) { function str_ends_with($h, $n) { $n = (string)$n; return $n === '' || substr((string)$h, -strlen($n)) === $n; } }

date_default_timezone_set('Europe/Istanbul');
if (!defined('ANKET_VERI')) define('ANKET_VERI', __DIR__);
if (!defined('ANKET_EGITIM')) define('ANKET_EGITIM', dirname(__DIR__) . '/egitim');
define('UYE_DOSYA', ANKET_VERI . '/.htuyeler.php');

const ANKET_SITE = 'https://kanuniah.tr';
const ANKET_GONDEREN = 'bildirim@kanuniah.tr';
// Anket onay sırasını yöneten Kanuni EAH Eğitim kullanıcı adları (küçük harfle); ana yönetici hesabı zaten yöneticidir.
const ANKET_YONETICI_HESAPLARI = ['kanuniadmin'];
const SIFRE_ENAZ = 8;
const SIFRE_ENCOK = 72;          // bcrypt 72 bayttan sonrasını yok sayar
const GIRIS_DENEME = 5;          // bu kadar yanlış şifreden sonra hesap kısa süre kilitlenir
const GIRIS_KILIT_DK = 15;
const DOGRULAMA_SAAT = 48;       // e-posta doğrulama bağlantısının geçerliliği
const SIFIRLA_SAAT = 2;          // şifre yenileme bağlantısının geçerliliği
const POSTA_ARALIK_SN = 120;     // aynı hesaba iki e-posta arasında en az bu kadar süre

const KURUM_TURLERI = ['Üniversite hastanesi', 'Eğitim ve araştırma hastanesi', 'Şehir hastanesi',
                       'Aile sağlığı merkezi (SAHU)', 'Diğer'];
const ILLER = ['Adana', 'Adıyaman', 'Afyonkarahisar', 'Ağrı', 'Aksaray', 'Amasya', 'Ankara', 'Antalya', 'Ardahan', 'Artvin',
    'Aydın', 'Balıkesir', 'Bartın', 'Batman', 'Bayburt', 'Bilecik', 'Bingöl', 'Bitlis', 'Bolu', 'Burdur', 'Bursa',
    'Çanakkale', 'Çankırı', 'Çorum', 'Denizli', 'Diyarbakır', 'Düzce', 'Edirne', 'Elazığ', 'Erzincan', 'Erzurum',
    'Eskişehir', 'Gaziantep', 'Giresun', 'Gümüşhane', 'Hakkâri', 'Hatay', 'Iğdır', 'Isparta', 'İstanbul', 'İzmir',
    'Kahramanmaraş', 'Karabük', 'Karaman', 'Kars', 'Kastamonu', 'Kayseri', 'Kilis', 'Kırıkkale', 'Kırklareli',
    'Kırşehir', 'Kocaeli', 'Konya', 'Kütahya', 'Malatya', 'Manisa', 'Mardin', 'Mersin', 'Muğla', 'Muş', 'Nevşehir',
    'Niğde', 'Ordu', 'Osmaniye', 'Rize', 'Sakarya', 'Samsun', 'Şanlıurfa', 'Siirt', 'Sinop', 'Sivas', 'Şırnak',
    'Tekirdağ', 'Tokat', 'Trabzon', 'Tunceli', 'Uşak', 'Van', 'Yalova', 'Yozgat', 'Zonguldak'];

if (PHP_SAPI !== 'cli') {
    session_name('kah_anket');
    session_set_cookie_params(['path' => '/anket/', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
    session_start();
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
} elseif (!isset($_SESSION)) {
    $_SESSION = [];
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kucuk($s) { return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], (string)$s), 'UTF-8'); }

// ---- Üye dosyası ----
// Biçim: ilk satır PHP çıkış satırı (dosya çağrılırsa boş döner), ikinci satırdan sonrası JSON {"uyeler": {id: kayıt}}. Okuma/yazma kilitlidir.
function uye_dosya($yaz, callable $f) {
    $h = @fopen(UYE_DOSYA, $yaz ? 'c+' : 'r');
    if (!$h) { $d = ['uyeler' => []]; return $f($d); }
    flock($h, $yaz ? LOCK_EX : LOCK_SH);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $d = $i === false ? [] : json_decode(substr($s, $i + 1), true);
    // Dosya doluyken çözülemiyorsa (yarım yazılmış ya da bozuk) yazma kipinde dokunma: üzerine boş veri yazılırsa her şey silinir.
    if (!is_array($d) && trim($s) !== '') { if ($yaz) { flock($h, LOCK_UN); fclose($h); return false; } $d = []; }
    if (!is_array($d)) $d = [];
    if (!isset($d['uyeler']) || !is_array($d['uyeler'])) $d['uyeler'] = [];
    $once = $d;
    $sonuc = $f($d);
    if ($yaz && $d !== $once) {
        rewind($h); ftruncate($h, 0);
        fwrite($h, "<?php exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($h); @chmod(UYE_DOSYA, 0600);
    }
    flock($h, LOCK_UN); fclose($h);
    return $sonuc;
}
function uye_al($id) {
    return uye_dosya(false, function ($d) use ($id) { return $d['uyeler'][$id] ?? null; });
}
function uye_eposta_ile($eposta) {
    $eposta = kucuk(trim((string)$eposta));
    if ($eposta === '') return null;
    return uye_dosya(false, function ($d) use ($eposta) {
        foreach ($d['uyeler'] as $u) if (($u['eposta'] ?? '') === $eposta) return $u;
        return null;
    });
}
// Kayıttaki alanları günceller ($degis: alan => değer; null değer alanı siler). Güncel kaydı döndürür.
function uye_guncelle($id, array $degis) {
    return uye_dosya(true, function (&$d) use ($id, $degis) {
        if (!isset($d['uyeler'][$id])) return null;
        foreach ($degis as $k => $v) { if ($v === null) unset($d['uyeler'][$id][$k]); else $d['uyeler'][$id][$k] = $v; }
        return $d['uyeler'][$id];
    });
}
// Yeni üye ekler; aynı e-posta varsa false döner.
function uye_ekle(array $u) {
    return uye_dosya(true, function (&$d) use ($u) {
        if (($u['eposta'] ?? '') !== '') foreach ($d['uyeler'] as $x) if (($x['eposta'] ?? '') === $u['eposta']) return false;
        if (empty($u['id'])) do { $u['id'] = bin2hex(random_bytes(6)); } while (isset($d['uyeler'][$u['id']]));
        $d['uyeler'][$u['id']] = $u;
        return $u;
    });
}

// ---- Kayıt formu denetimi ----
function kurumsal_eposta($eposta) {
    $alan = strtolower((string)substr(strrchr((string)$eposta, '@') ?: '', 1));
    return $alan === 'saglik.gov.tr' || str_ends_with($alan, '.saglik.gov.tr') || str_ends_with($alan, '.edu.tr');
}
function bu_ay() { return date('Y-m'); }
// Asistanlık başlangıcından (YYYY-AA) bugüne kaçıncı yılda olduğu; 1'den başlar.
function asistanlik_yili($baslangic, $simdi = null) {
    if (!preg_match('/^(\d{4})-(\d{2})$/', (string)$baslangic, $a)) return null;
    if (!preg_match('/^(\d{4})-(\d{2})$/', $simdi ?? bu_ay(), $b)) return null;
    $ay = ((int)$b[1] - (int)$a[1]) * 12 + ((int)$b[2] - (int)$a[2]);
    return $ay < 0 ? null : intdiv($ay, 12) + 1;
}
function baslangic_gecerli($s) {
    if (!preg_match('/^(\d{4})-(\d{2})$/', (string)$s, $m)) return false;
    $ay = (int)$m[2];
    return $ay >= 1 && $ay <= 12 && (int)$m[1] >= 2010 && $s <= bu_ay();
}
// Profil alanları (kayıt ve profil sayfası ortak). [hatalar, temiz]
function profil_denetle(array $g, $baslangic_sart = true) {
    $h = []; $t = [];
    $t['kurum'] = trim(preg_replace('/\s+/u', ' ', (string)($g['kurum'] ?? '')));
    if (mb_strlen($t['kurum']) < 3 || mb_strlen($t['kurum']) > 120) $h['kurum'] = 'Çalıştığınız kurumu yazın.';
    $t['kurum_turu'] = (string)($g['kurum_turu'] ?? '');
    if (!in_array($t['kurum_turu'], KURUM_TURLERI, true)) $h['kurum_turu'] = 'Kurum türünü seçin.';
    $t['il'] = (string)($g['il'] ?? '');
    if (!in_array($t['il'], ILLER, true)) $h['il'] = 'İli seçin.';
    $t['baslangic'] = trim((string)($g['baslangic'] ?? ''));
    if ($t['baslangic'] === '' && !$baslangic_sart) unset($t['baslangic']);
    elseif (!baslangic_gecerli($t['baslangic'])) $h['baslangic'] = 'Asistanlığa başladığınız ayı seçin.';
    return [$h, $t];
}
function sifre_denetle($sifre, $tekrar, $eposta = '') {
    $sifre = (string)$sifre;
    if (strlen($sifre) < SIFRE_ENAZ || strlen($sifre) > SIFRE_ENCOK) return 'Şifre ' . SIFRE_ENAZ . '–' . SIFRE_ENCOK . ' karakter olmalı.';
    if ($sifre !== (string)$tekrar) return 'Şifreler aynı değil.';
    if ($eposta !== '' && kucuk($sifre) === kucuk($eposta)) return 'Şifre e-posta adresinizle aynı olamaz.';
    return null;
}
// Kayıt formu. [hatalar (alan => mesaj), temiz alanlar]
function kayit_denetle(array $g) {
    [$h, $t] = profil_denetle($g);
    $t['ad'] = trim(preg_replace('/\s+/u', ' ', (string)($g['ad'] ?? '')));
    if (mb_strlen($t['ad']) < 5 || mb_strlen($t['ad']) > 80 || count(explode(' ', $t['ad'])) < 2) $h['ad'] = 'Adınızı ve soyadınızı yazın.';
    $t['eposta'] = kucuk(trim((string)($g['eposta'] ?? '')));
    if (strlen($t['eposta']) > 120 || !filter_var($t['eposta'], FILTER_VALIDATE_EMAIL)) $h['eposta'] = 'Geçerli bir e-posta adresi yazın.';
    if ($s = sifre_denetle($g['sifre'] ?? '', $g['sifre2'] ?? '', $t['eposta'])) $h['sifre'] = $s;
    if (empty($g['beyan'])) $h['beyan'] = 'Aile hekimliği asistanı olduğunuzu onaylayın.';
    if (empty($g['aydinlatma'])) $h['aydinlatma'] = 'Aydınlatma metnini okuduğunuzu onaylayın.';
    return [$h, $t];
}

// ---- Belirteçler (e-posta doğrulama, şifre yenileme) ----
// Belirtecin kendisi yalnızca e-postadaki bağlantıda durur; dosyada özeti tutulur.
function belirtec_ver($id, $tur, $saat) {
    $k = bin2hex(random_bytes(32));
    uye_guncelle($id, [$tur . '_ozet' => hash('sha256', $k), $tur . '_son' => time() + $saat * 3600]);
    return $k;
}
function belirtec_dogru($u, $tur, $k) {
    if (!$u || !is_string($k) || !preg_match('/^[a-f0-9]{64}$/', $k)) return false;
    return ($u[$tur . '_son'] ?? 0) >= time() && hash_equals((string)($u[$tur . '_ozet'] ?? ''), hash('sha256', $k));
}

// ---- E-posta ----
function anket_posta($kime, $konu, $metin) {
    if (defined('ANKET_POSTA_TEST')) { $GLOBALS['anket_giden'][] = [$kime, $konu, $metin]; return true; }
    $basliklar = "From: kanuniah.tr <" . ANKET_GONDEREN . ">\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    return @mail($kime, '=?UTF-8?B?' . base64_encode($konu) . '?=', $metin, $basliklar, '-f' . ANKET_GONDEREN);
}
// Aynı hesaba sık e-posta gitmesin. Gönderilebilirse zamanı kaydeder ve true döner.
function posta_sirasi($u) {
    if (($u['posta_t'] ?? 0) > time() - POSTA_ARALIK_SN) return false;
    uye_guncelle($u['id'], ['posta_t' => time()]);
    return true;
}
function dogrulama_gonder($u) {
    if (!posta_sirasi($u)) return null;
    $k = belirtec_ver($u['id'], 'dogrula', DOGRULAMA_SAAT);
    $link = ANKET_SITE . '/anket/dogrula.php?u=' . rawurlencode($u['id']) . '&k=' . $k;
    return anket_posta($u['eposta'], 'kanuniah.tr anket hesabınızı doğrulayın',
        "Merhaba {$u['ad']},\n\nAnket hesabınızı açmak için bağlantıya tıklayın:\n$link\n\n"
        . "Bağlantı " . DOGRULAMA_SAAT . " saat geçerlidir. Bu kaydı siz yapmadıysanız e-postayı dikkate almayın.\n\nkanuniah.tr");
}
function sifirlama_gonder($u) {
    if (!posta_sirasi($u)) return null;
    $k = belirtec_ver($u['id'], 'sifirla', SIFIRLA_SAAT);
    $link = ANKET_SITE . '/anket/sifre.php?u=' . rawurlencode($u['id']) . '&k=' . $k;
    return anket_posta($u['eposta'], 'kanuniah.tr anket şifrenizi yenileyin',
        "Merhaba {$u['ad']},\n\nYeni şifre belirlemek için bağlantıya tıklayın:\n$link\n\n"
        . "Bağlantı " . SIFIRLA_SAAT . " saat geçerlidir. Bu isteği siz yapmadıysanız e-postayı dikkate almayın; şifreniz değişmez.\n\nkanuniah.tr");
}

// ---- Giriş ----
// E-postayla kayıtlı üye. Döner: ['tamam', üye] | ['hatali'] | ['kilitli', dakika] | ['dogrulanmadi', üye]
function uye_giris($eposta, $sifre) {
    $u = uye_eposta_ile($eposta);
    if (!$u || ($u['kaynak'] ?? '') !== 'kayit') return ['hatali'];
    if (($u['kilit'] ?? 0) > time()) return ['kilitli', (int)ceil(($u['kilit'] - time()) / 60)];
    if (!password_verify((string)$sifre, (string)($u['hash'] ?? ''))) {
        $hata = (int)($u['hata'] ?? 0) + 1;
        uye_guncelle($u['id'], $hata >= GIRIS_DENEME ? ['hata' => 0, 'kilit' => time() + GIRIS_KILIT_DK * 60] : ['hata' => $hata]);
        return ['hatali'];
    }
    $u = uye_guncelle($u['id'], ['hata' => null, 'kilit' => null]);
    if (empty($u['dogrulandi'])) return ['dogrulanmadi', $u];
    return ['tamam', $u];
}

// Kanuni EAH Eğitim hesabı: egitim/ortak.php'deki kullanici_bul ile aynı dosyaları yalnızca okur (oturumuna dokunmaz).
// Döner: ['ad', 'isim', 'yetki', 'hash'] ya da null. Ortak asistan hesabı (.htsifre.php) bilerek dışarıda.
function kanuni_hesap($aranan) {
    $aranan = trim((string)$aranan);
    if ($aranan === '') return null;
    $oku = function ($f) { return is_file($f) ? (require $f) : null; };
    $y = $oku(ANKET_EGITIM . '/.htyonetici.php');
    if (is_array($y) && !empty($y['kullanici']) && strcasecmp($y['kullanici'], $aranan) === 0)
        return ['ad' => (string)$y['kullanici'], 'isim' => '', 'yetki' => 'admin', 'hash' => (string)($y['hash'] ?? '')];
    foreach (['.htyoneticiler.php' => 'basasistan', '.htasistanlar.php' => 'asistan'] as $dosya => $vars) {
        $d = $oku(ANKET_EGITIM . '/' . $dosya);
        if (!is_array($d)) continue;
        foreach ($d as $ad => $x) {
            if (strcasecmp((string)$ad, $aranan) !== 0) continue;
            $hash = is_array($x) ? (string)($x['hash'] ?? '') : (string)$x;
            if ($hash === '') return null;
            return ['ad' => (string)$ad, 'isim' => is_array($x) ? trim((string)($x['isim'] ?? '')) : '',
                    'yetki' => is_array($x) ? (string)($x['yetki'] ?? $vars) : $vars, 'hash' => $hash];
        }
    }
    return null;
}
function kanuni_uye_id($ad) { return 'k-' . substr(hash('sha256', kucuk($ad)), 0, 12); }
// Kanuni hesabıyla giriş: şifre doğruysa üye kaydını bulur ya da açar.
function kanuni_giris($ad, $sifre) {
    $k = kanuni_hesap($ad);
    if (!$k || !password_verify((string)$sifre, $k['hash'])) return null;
    $id = kanuni_uye_id($k['ad']);
    $u = uye_al($id);
    if (!$u) {
        $u = uye_ekle(['id' => $id, 'kaynak' => 'kanuni', 'kanuni_ad' => $k['ad'], 'ad' => $k['isim'] !== '' ? $k['isim'] : $k['ad'],
            'eposta' => '', 'kurum' => 'Trabzon Kanuni Eğitim ve Araştırma Hastanesi', 'kurum_turu' => 'Eğitim ve araştırma hastanesi',
            'il' => 'Trabzon', 'kanuni_yetki' => $k['yetki'], 'dogrulandi' => time(), 'kayit' => time()]);
    } else {
        $u = uye_guncelle($id, ['kanuni_yetki' => $k['yetki']] + ($k['isim'] !== '' ? ['ad' => $k['isim']] : []));
    }
    return $u;
}
// Hoca ve yönetici hesapları asistan değildir; asistanlık başlangıcı onlardan istenmez.
function asistan_degil($u) {
    return in_array($u['kanuni_yetki'] ?? '', ['admin', 'hoca'], true)
        || (($u['kaynak'] ?? '') === 'kanuni' && in_array(kucuk($u['kanuni_ad'] ?? ''), ANKET_YONETICI_HESAPLARI, true));
}
function profil_eksik($u) { return !asistan_degil($u) && !baslangic_gecerli($u['baslangic'] ?? ''); }

// ---- Oturum ----
function oturum_ac($u) {
    if (PHP_SAPI !== 'cli') session_regenerate_id(true);
    $_SESSION['uye'] = $u['id'];
    unset($_SESSION['bekleyen']);
    uye_guncelle($u['id'], ['giris' => time()]);
}
function oturum_kapat() { $_SESSION = []; if (PHP_SAPI !== 'cli') session_destroy(); }
// Açık oturumun güncel üye kaydı; kayıt silinmişse oturum kapanır.
function ben() {
    static $u = false;
    if ($u !== false) return $u;
    $id = $_SESSION['uye'] ?? null;
    $u = is_string($id) ? uye_al($id) : null;
    if ($id && !$u) oturum_kapat();
    return $u;
}
// Paylaşılan anket bağlantısıyla (doldur.php?a=..) gelip giriş yapmamış kişi girişten sonra o ankete döner.
function donus_kaydet() {
    if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'doldur.php' && preg_match('/^[a-f0-9]{10}$/', (string)($_GET['a'] ?? '')))
        $_SESSION['donus'] = 'doldur.php?a=' . $_GET['a'];
    elseif (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'iletisim.php') $_SESSION['donus'] = 'iletisim.php';
}
function donus_al($varsayilan = './') {
    $d = $_SESSION['donus'] ?? '';
    unset($_SESSION['donus']);
    return is_string($d) && preg_match('/^(doldur\.php\?a=[a-f0-9]{10}|iletisim\.php)\z/', $d) ? $d : $varsayilan;
}
function anket_paylas_adresi($a) { return ANKET_SITE . '/anket/doldur.php?a=' . rawurlencode($a['id']); }
function giris_sart($profil_sayfasi = false) {
    $u = ben();
    if (!$u) { donus_kaydet(); header('Location: ./'); exit; }
    if (!$profil_sayfasi && profil_eksik($u)) { header('Location: profil.php'); exit; }
    return $u;
}

function csrf() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_alan() { return '<input type="hidden" name="t" value="' . csrf() . '">'; }
function csrf_dogrula() {
    $b = (string)($_SESSION['csrf'] ?? '');
    if ($b === '' || !hash_equals($b, (string)($_POST['t'] ?? ''))) { http_response_code(400); exit('Oturum süresi doldu; sayfayı yenileyin.'); }
}

// ---- Sayfa ----
function sayfa($baslik, $icerik) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $h = file_get_contents(__DIR__ . '/cerceve.html');
    // Tarayıcı site.css'in eski kopyasını (sunucu 1 gün önbellekletir) kullanmasın: dosya değişince adres değişir
    $h = str_replace('../assets/site.css"', '../assets/site.css?v=' . (int)@filemtime(dirname(__DIR__) . '/assets/site.css') . '"', $h);
    // Menüde mesaj kutusu bağlantısı: yöneticide okunmamış yazışma sayısı, üyede yeni yanıt işareti
    $gelen = '';
    if ($u = ben()) {
        if (iletisim_yonetici($u)) {
            $n = iletisim_yonetici_okunmamis();
            $gelen = '<a href="gelen.php">Gelen kutusu' . ($n ? ' <span class="rozet">' . $n . '</span>' : '') . '</a>';
        } else {
            $gelen = '<a href="iletisim.php">Mesajlar' . (iletisim_uye_okunmamis($u['id']) ? ' <span class="rozet" title="Yeni yanıt">●</span>' : '') . '</a>';
        }
    }
    echo str_replace(['%BASLIK%', '<!--ICERIK-->', '<!--GELEN-->'], [e($baslik), $icerik, $gelen], $h);
    exit;
}
function kutu_hata($m) { return $m ? '<p class="giris-hata" role="alert">' . e($m) . '</p>' : ''; }
function kutu_tamam($m) { return $m ? '<p class="giris-tamam" role="status">' . e($m) . '</p>' : ''; }
function secenekler($liste, $secili, $bos) {
    $h = '<option value="">' . e($bos) . '</option>';
    foreach ($liste as $x) $h .= '<option' . ($x === $secili ? ' selected' : '') . '>' . e($x) . '</option>';
    return $h;
}
// Kurum, kurum türü, il ve asistanlık başlangıcı alanları (kayıt ve profil).
function profil_alanlari($d, $hata, $baslangic_goster = true) {
    $alan = function ($ad) use ($hata) { return isset($hata[$ad]) ? '<small class="alan-hata">' . e($hata[$ad]) . '</small>' : ''; };
    $h = '<label>Kurum<input name="kurum" type="text" maxlength="120" value="' . e($d['kurum'] ?? '') . '" placeholder="Hastane adı" required>' . $alan('kurum') . '</label>'
       . '<label>Kurum türü<select name="kurum_turu" required>' . secenekler(KURUM_TURLERI, $d['kurum_turu'] ?? '', 'Seçin') . '</select>' . $alan('kurum_turu') . '</label>'
       . '<label>İl<select name="il" required>' . secenekler(ILLER, $d['il'] ?? '', 'Seçin') . '</select>' . $alan('il') . '</label>';
    if ($baslangic_goster)
        $h .= '<label>Asistanlığa başladığınız ay<input name="baslangic" type="month" min="2010-01" max="' . bu_ay() . '" value="' . e($d['baslangic'] ?? '') . '" required>' . $alan('baslangic') . '</label>';
    return $h;
}

require __DIR__ . '/anket-veri.php';
require __DIR__ . '/iletisim-veri.php';
