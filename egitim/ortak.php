<?php
// Eğitim bölümü ortak işlevleri: oturum, roller, güvenli yol, sayfa çerçevesi.
// Hesaplar yalnızca sunucuda durur (depoda yok):
//   .htsifre.php    → asistan hesabı (görüntüle/indir)
//   .htasistanlar.php → yöneticinin panelden eklediği ek asistan hesapları (kullanıcı adı → şifre özeti)
//   .htyonetici.php → yönetici hesabı (site sahibi: yükle, klasör, adlandır, taşı, sil; ek yönetici açar)
//   .htyoneticiler.php → site sahibinin panelden açtığı ek yönetici hesapları (başasistan, hocalar)
// Kişiye özgü hesaplar (ek hesaplar ve ana yönetici) kendi şifresini sifre.php'den değiştirir.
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
const KALICI_CFG = __DIR__ . '/.htkalici.php';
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
// Hesap kaydı: ['dosya', 'ad', 'ek', 'hash']; hesap yoksa null.
function hesap_kaydi($yon, $ek, $ad) {
    if ($ek) {
        $dosya = $yon ? EK_YONETICI_CFG : EK_ASISTAN_CFG;
        $d = ek_hesaplar($dosya);
        return isset($d[$ad]) ? ['dosya' => $dosya, 'ad' => $ad, 'ek' => true, 'hash' => (string)$d[$ad]] : null;
    }
    $dosya = $yon ? YONETICI_CFG : ASISTAN_CFG;
    $c = hesap_oku($dosya);
    return ($c && $c['kullanici'] === $ad) ? ['dosya' => $dosya, 'ad' => $ad, 'ek' => false, 'hash' => $c['hash']] : null;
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
    $kayit = ['yon' => rol() === 'yonetici', 'ek' => $hesap['ek'], 'ad' => $hesap['ad'], 'iz' => hash('sha256', $hesap['hash']), 't' => time(), 's' => time()];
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
        ? hesap_kaydi(!empty($x['yon']), !empty($x['ek']), (string)($x['ad'] ?? '')) : null;
    if (!$hesap || !hash_equals((string)($x['iz'] ?? ''), hash('sha256', $hesap['hash']))) { kalici_sil(); return; }
    session_regenerate_id(true);
    $_SESSION['ok'] = 1;
    $_SESSION['rol'] = !empty($x['yon']) ? 'yonetici' : 'asistan';
    $_SESSION['ana'] = !empty($x['yon']) && empty($x['ek']);
    $_SESSION['kullanici'] = $hesap['ad'];
    $_SESSION['ek'] = $hesap['ek'];
    if ($x['s'] < time() - 86400) {     // son kullanım ve çerez süresi günde en çok bir kez yenilenir
        kalici_dosya(true, function (&$d) use ($ozet) { if (isset($d[$ozet])) $d[$ozet]['s'] = time(); });
        kalici_cerez($c);
    }
}
kalici_dene();
// Çıkış: oturum ve bu cihazın kalıcı girişi kapanır.
function oturum_kapat() { kalici_sil(); $_SESSION = []; session_destroy(); }

function rol() {
    if (empty($_SESSION['ok'])) return null;
    return ($_SESSION['rol'] ?? 'asistan') === 'yonetici' ? 'yonetici' : 'asistan';
}

// Ana yönetici: .htyonetici.php hesabıyla girilmiş oturum. Ek yönetici hesaplarını yalnızca o açar ve siler.
// Bu özellikten önce açılmış oturumlarda 'ana' bilgisi yoktur; o zaman yalnızca ana yönetici hesabı vardı.
function ana_yonetici() { return rol() === 'yonetici' && (!array_key_exists('ana', $_SESSION) || !empty($_SESSION['ana'])); }

// Oturum, herkesin ortak kullandığı asistan hesabıyla (.htsifre.php) mı açılmış?
function ortak_asistan() { return rol() === 'asistan' && isset($_SESSION['kullanici']) && empty($_SESSION['ek']); }

// Oturumu açan hesabın kaydı: ['dosya', 'ad', 'ek', 'hash']. Oturum bu bilgiyi taşımıyorsa (özellik gelmeden önce
// açılmış) ya da hesap o arada silinmişse null.
function oturum_hesabi() {
    $ad = $_SESSION['kullanici'] ?? null;
    if (!rol() || !is_string($ad) || $ad === '') return null;
    return hesap_kaydi(rol() === 'yonetici', !empty($_SESSION['ek']), $ad);
}

function giris_sart($yonetici = false) {
    $r = rol();
    if (!$r) { header('Location: ./'); exit; }
    if ($yonetici && $r !== 'yonetici') { http_response_code(403); exit('Bu sayfa yalnızca yönetici hesabına açıktır.'); }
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
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['t'] ?? '')) { http_response_code(400); exit('Oturum süresi doldu; sayfayı yenileyin.'); }
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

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
function tam_yol($rel) { return ARSIV . ($rel === '' ? '' : '/' . $rel); }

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

function kirinti($rel, $sayfa) {
    $h = '<a href="' . $sayfa . '">Dosyalar</a>';
    $acc = '';
    foreach ($rel === '' ? [] : explode('/', $rel) as $p) {
        $acc = $acc === '' ? $p : "$acc/$p";
        $h .= ' › <a href="' . $sayfa . '?y=' . rawurlencode($acc) . '">' . e($p) . '</a>';
    }
    return $h;
}

function sayfa($baslik, $icerik) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $h = file_get_contents(__DIR__ . '/cerceve.html');
    echo str_replace(['%BASLIK%', '<!--ICERIK-->'], [e($baslik), $icerik], $h);
    exit;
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
