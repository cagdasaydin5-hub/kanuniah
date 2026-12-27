<?php
// "Şifre değiştirsin" bayrağı: hesapta 'ilk' açılınca açık oturum da bir sonraki istekte şifre değiştirmeye zorlanır.
// Yalnızca sahte hesaplar; hesap dosyaları geçici yazılır ve test sonunda silinir (var olan dosyaya dokunulmaz).
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
function assert_true($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
if (is_file(EK_ASISTAN_CFG) || is_file(EK_YONETICI_CFG)) { echo "Hesap dosyaları var; test atlandı.\n"; exit(0); }
register_shutdown_function(function () { foreach ([EK_ASISTAN_CFG, EK_YONETICI_CFG] as $f) if (is_file($f)) @unlink($f); });

$h = password_hash('Deneme-Sifre-1', PASSWORD_DEFAULT);
assert_true(ek_hesap_kaydet('deneme.asistan', $h, 'asistan', 'Deneme Asistan', false), 'Hesap kaydedilir');
$_SESSION = [];
oturum_yaz(kullanici_bul('deneme.asistan'));
assert_true(!sifre_degismeli(), 'Şifresini belirlemiş hesap şifre değiştirmeye zorlanmaz');
// Yönetici "sonraki girişte şifresini değiştirsin" der: hesabın ilk bayrağı açılır, şifre aynı kalır
$m = kullanici_bul('deneme.asistan');
assert_true(ek_hesap_kaydet($m['ad'], $m['hash'], $m['yetki'], $m['isim'], true), 'Bayrak açılır');
$yeni = kullanici_bul('deneme.asistan');
assert_true($yeni['ilk'] === true && password_verify('Deneme-Sifre-1', $yeni['hash']), 'Bayrak dosyada açık, şifre değişmedi');
// Açık oturum bir sonraki istekte hesabın güncel değerini okur
assert_true(!sifre_degismeli(), 'Oturum henüz tazelenmedi');
oturum_tazele();
assert_true(sifre_degismeli(), 'Açık oturum, bir sonraki istekte şifre değiştirmeye yönlenir');
// Şifre değiştirilince bayrak kalkar
ek_hesap_kaydet($m['ad'], password_hash('Yeni-Sifre-22', PASSWORD_DEFAULT), $m['yetki'], $m['isim'], false);
oturum_tazele();
assert_true(!sifre_degismeli(), 'Şifre değişince zorlama kalkar');
// SAHU yetkisi: kaydedilir, asistan sayılmaz, puantaj/çalışma/oryantasyon/tez/liste/profil kapalı
assert_true(ek_hesap_kaydet('deneme.sahu', $h, 'sahu', 'Deneme Sahu', false), 'SAHU hesabı kaydedilir');
$_SESSION = [];
oturum_yaz(kullanici_bul('deneme.sahu'));
assert_true(hesap_yetki() === 'sahu' && sahu_hesabi(), 'Yetki sahu olarak okunur');
assert_true(!asistan_sayilir() && !puantaj_yetkisi() && !puantaj_gor_yetkisi() && !asistan_listesi_yetkisi(), 'SAHU asistan/puantaj/liste/profil yetkisi almaz');
// Telefon hesapta durur; şifre/yetki güncellemesi (tel verilmeden) numarayı silmez
assert_true(ek_hesap_kaydet('deneme.tel', $h, 'sahu', 'Deneme Tel', true, '05551112233'), 'Telefonlu hesap kaydedilir');
assert_true(kullanici_bul('deneme.tel')['tel'] === '05551112233', 'Telefon okunur');
assert_true(ek_hesap_kaydet('deneme.tel', $h, 'asistan', 'Deneme Tel', false), 'Telefonsuz güncelleme');
assert_true(kullanici_bul('deneme.tel')['tel'] === '05551112233', 'Güncelleme telefonu korur (yetki dosyası değişse bile)');
// Ortak asistan hesabı kaldırıldı: dosyası kalsa da giriş bulunmaz; açık ortak oturum kapanır, aynı adlı kişisel hesaba dönüşmez
if (!is_file(ASISTAN_CFG)) {
    file_put_contents(ASISTAN_CFG, "<?php\nreturn " . var_export(['kullanici' => 'deneme.ortak', 'hash' => password_hash('Ortak-1', PASSWORD_DEFAULT)], true) . ";\n");
    assert_true(kullanici_bul('deneme.ortak') === null, 'Ortak asistan hesabı giriş için bulunmaz');
    @unlink(ASISTAN_CFG);
}
assert_true(ek_hesap_kaydet('deneme.ortak', $h, 'asistan', 'Aynı Adlı Kişi', false), 'Aynı kullanıcı adıyla kişisel hesap');
$_SESSION = ['ok' => 1, 'rol' => 'asistan', 'yetki' => 'ortak', 'kullanici' => 'deneme.ortak', 'ek' => false, 'ilk' => false];
oturum_tazele();
assert_true(empty($_SESSION['ok']) && !rol(), 'Açık ortak asistan oturumu kapanır (aynı adlı kişisel hesaba dönüşmez)');
session_start();
$_SESSION = []; oturum_yaz(kullanici_bul('deneme.asistan')); oturum_tazele();
assert_true(rol() === 'asistan', 'Kişisel hesap oturumu açık kalır');
$ks = file_get_contents(dirname(__DIR__) . '/egitim/kurulum.php');
assert_true(strpos($ks, 'if (is_file(YONETICI_CFG)) dur(403') !== false && strpos($ks, 'ASISTAN_CFG') === false, 'Kurulum yalnız admin yokken açılır, ortak hesap oluşturmaz');
// Hesap silme düğmesi satır formunun içinde (görünür) durur ve ayrı sil formuna bağlıdır
$hp = file_get_contents(dirname(__DIR__) . '/egitim/hesaplar.php');
assert_true(strpos($hp, 'form="hs-\' . md5($ad)') !== false && strpos($hp, '<form id="hs-\' . md5($ad)') !== false, 'Hesabı sil düğmesi satırda, sil formuna bağlı');
echo "Hesap şifre bayrağı testleri geçti.\n";
