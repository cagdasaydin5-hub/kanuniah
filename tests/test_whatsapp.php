<?php
// Akademik program › WhatsApp hatırlatmaları: eşleşme, numara biçimi, mesaj ve yetki. Yalnızca sentetik veri.
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
require $egitim . '/puantaj-motor.php';
require $egitim . '/liste-motor.php';
require $egitim . '/whatsapp-motor.php';
function assert_true($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

assert_true(wa_numara('0532 123 45 67') === '905321234567', 'Numara 90 ile başlar');
assert_true(wa_numara('+90 532 123 45 67') === '905321234567', '+90 biçimi');
assert_true(wa_numara('123') === '', 'Geçersiz numara boş');

$kisi = [['Ayşe Deneme', '0532 123 45 67'], ['Burak Deneme', ''], ['Ceren Ak Yılmaz', '0533 000 11 22'], ['Ali Veli', '0544 111 22 33'], ['Ali Veli Can', '0555 111 22 33']];
assert_true(wa_telefon_bul('Ayşe Deneme', $kisi) === ['05321234567', ''], 'Tam ad eşleşir');
assert_true(wa_telefon_bul('AYŞE DENEME', $kisi)[0] === '05321234567', 'Büyük harf eşleşir');
assert_true(wa_telefon_bul('Ceren Yılmaz', $kisi)[0] === '05330001122', 'İkinci ad olmadan eşleşir');
assert_true(wa_telefon_bul('Burak Deneme', $kisi) === ['', 'telsiz'], 'Telefonsuz kişi');
assert_true(wa_telefon_bul('Zeynep Yok', $kisi) === ['', 'yok'], 'Bulunamayan kişi');
assert_true(wa_telefon_bul('Ali Veli', $kisi) === ['', 'coklu'], 'Birden çok numara: gönderilmez');

$program = ['saat' => '08:30-10:00', 'unvan' => ['Hoca Bir' => 'Doç. Dr.'], 'haftalar' => [
    ['tarih' => '2027-01-05', 'seminer' => [['ad' => 'Ayşe Deneme', 'konu' => 'Diyabet & tiroid']], 'makale' => ['Burak Deneme'], 'olgu' => ['Zeynep Yok'], 'danisman' => 'Hoca Bir'],
    ['tarih' => '2026-12-01', 'seminer' => [], 'makale' => ['Ayşe Deneme'], 'olgu' => [], 'danisman' => ''],
    ['tarih' => '2027-01-12', 'seminer' => [], 'makale' => [], 'olgu' => [], 'danisman' => ''],
]];
usort($program['haftalar'], fn($a, $b) => strcmp($a['tarih'], $b['tarih']));
$l = wa_liste($program, $kisi, '2026-12-20', 4);
assert_true(count($l) === 2 && $l[0]['tarih'] === '2027-01-05', 'Geçmiş toplantılar listede yok');
$k = $l[0]['kisiler'];
assert_true(count($k) === 3 && $k[0]['tur'] === 'seminer' && $k[0]['link'] !== '' && $k[1]['link'] === '' && $k[2]['neden'] === 'yok', 'Kişiler ve eksik telefon nedenleri');
assert_true(strpos($k[0]['link'], 'https://wa.me/905321234567?text=') === 0, 'wa.me bağlantısı');
$m = rawurldecode(substr($k[0]['link'], strpos($k[0]['link'], '=') + 1));
assert_true($m === "Merhaba Ayşe hocam,\n\"Diyabet & tiroid\" seminer sunumunu siteye yükler misin? Olmazsa bana buradan da atabilirsin.\n\nYüklemek için bu bağlantıdan kendi hesabınla gir, dosyanı seç ve Kaydet'e bas:\nhttps://kanuniah.tr/egitim/sunum-ekle.php?s=20270105s1", "Mesaj metni: $m");
assert_true(strpos($k[1]['govde'], '5 Ocak günkü makale sunumunu') === 0 && strpos($k[1]['govde'], '?s=20270105m1') !== false, 'Başlıksız sunum tarihle anılır');
assert_true(strpos($m, '08:30') === false && strpos($m, 'Süre') === false, 'Saat ve süre yazılmaz');
assert_true(strpos(rawurldecode($l[0]['grup']), 'Seminer: Ayşe Deneme – Diyabet & tiroid') !== false && strpos($l[0]['grup'], '0532') === false, 'Grup mesajı numarasız');
// Hitap: varsayılan ilk ad (Türkçe büyük/küçük), kayıtlı olan önce gelir
assert_true(wa_hitap('HURİYE SENA ŞENGÜL', []) === 'Huriye' && wa_hitap('ışıl kaya', []) === 'Işıl', 'Varsayılan hitap ilk ad');
assert_true(wa_hitap('Huriye Sena ŞENGÜL', [wa_hitap_anahtar('huriye sena şengül') => 'Sena']) === 'Sena', 'Kayıtlı hitap');
assert_true(wa_hitap_gecerli(' Sena ') === 'Sena' && wa_hitap_gecerli('<b>') === null && wa_hitap_gecerli('') === null, 'Hitap doğrulama');
$l2 = wa_liste($program, $kisi, '2026-12-20', 4, [wa_hitap_anahtar('Ayşe Deneme') => 'Ayşecim']);
assert_true(strpos(rawurldecode($l2[0]['kisiler'][0]['link']), 'Merhaba Ayşecim hocam,') !== false, 'Kayıtlı hitap mesaja girer');
assert_true(wa_mesaj('', 'x') === "Merhaba hocam,\nx", 'Boş hitap');
// Kısa kod programdan çözülür
assert_true(wa_kod_coz('20270105s1', $program) === ['tur' => 'Seminer', 'sunan' => 'Ayşe Deneme', 'tarih' => '2027-01-05', 'baslik' => 'Diyabet & tiroid', 'danisman' => 'Doç. Dr. Hoca Bir'], 'Kod çözülür');
assert_true(wa_kod_coz('20270105o1', $program)['sunan'] === 'Zeynep Yok' && wa_kod_coz('20270105m2', $program) === null && wa_kod_coz('x', $program) === null && wa_kod_coz('20270106s1', $program) === null, 'Geçersiz kod');

$h = wa_bolum($l);
assert_true(strpos($h, 'WhatsApp\'ta aç') !== false && strpos($h, 'profil formunu doldurmamış') !== false && strpos($h, '&amp;') !== false && strpos($h, 'value="Ayşe"') !== false, 'HTML bölümü');
assert_true(strpos($h, '<script>') !== false && strpos($h, '"Diyabet & tiroid"') === false, 'Konu HTML içinde kaçışlı');

// Yetki: akademik.php bölümü yalnızca telefon görebilenlere basar
$sayfa = file_get_contents($egitim . '/akademik.php');
assert_true(strpos($sayfa, "if (asistan_listesi_yetkisi() && \$veri !== 'null')") !== false, 'Bölüm yetki şartına bağlı');
assert_true(strpos(file_get_contents($egitim . '/.htaccess'), 'whatsapp-motor') !== false, 'Motor doğrudan açılamaz');
// Girişten sonra istenen sayfaya dönüş: yalnızca bu klasördeki .php sayfası, 30 dakika
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['SCRIPT_NAME'] = '/egitim/sunum-ekle.php'; $_SERVER['QUERY_STRING'] = 'tur=Seminer&sunan=A%20B';
$_SESSION = []; giris_donus_kaydet(); assert_true(giris_donus_al() === 'sunum-ekle.php?tur=Seminer&sunan=A%20B', 'Dönüş adresi saklanır');
assert_true(giris_donus_al() === '', 'Dönüş adresi bir kez kullanılır');
$_SESSION['donus'] = ['u' => 'sunum-ekle.php', 't' => time() - 4000]; assert_true(giris_donus_al() === '', 'Eski dönüş adresi kullanılmaz');
foreach (['https://kotu.example/x.php', '//kotu.example/a.php', '../anket/x.php', "a.php\r\nX: y"] as $u) { $_SESSION['donus'] = ['u' => $u, 't' => time()]; assert_true(giris_donus_al() === '', "Geçersiz dönüş reddedilir: $u"); }
$_SERVER['REQUEST_METHOD'] = 'POST'; $_SESSION = []; giris_donus_kaydet(); assert_true(empty($_SESSION['donus']), 'POST saklanmaz');
echo "OK test_whatsapp\n";
