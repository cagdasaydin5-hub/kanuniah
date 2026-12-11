<?php
// Asistan listesi: yetki, satırlar, birim, Excel çıktısı ve erişim kaydı. Yalnızca sentetik veri.
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
require $egitim . '/puantaj-motor.php';
require $egitim . '/liste-motor.php';
function assert_true($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// Yetki: admin, başasistan, puantaj, hoca görür; asistan ve ortak görmez
function oturum($y, $ek = true) { $_SESSION = ['ok' => 1, 'rol' => in_array($y, ['admin', 'basasistan', 'hoca'], true) ? 'yonetici' : 'asistan', 'yetki' => $y, 'kullanici' => 'u', 'ek' => $ek, 'ilk' => false]; }
foreach (['admin' => true, 'basasistan' => true, 'puantaj' => true, 'hoca' => true, 'asistan' => false] as $y => $bek) { oturum($y); assert_true(asistan_listesi_yetkisi() === $bek, "Liste yetkisi: $y"); }
oturum('ortak', false); assert_true(!asistan_listesi_yetkisi(), 'Ortak hesap listeyi göremez');
$_SESSION = []; assert_true(!asistan_listesi_yetkisi(), 'Oturumsuz görmez');

$d = pt_bos_veri();
$a = pt_kisi_bul_veya_ekle($d, 'Ayşe Deneme');
$b = pt_kisi_bul_veya_ekle($d, 'Burak Deneme');
$c = pt_kisi_bul_veya_ekle($d, 'Ceren Ayrılmış');
foreach ($d['asistanlar'] as &$k) {
    if ($k['id'] === $a) { $k['tc'] = '10000000146'; $k['baslangic'] = '2025-03-01'; $k['profil'] = ['telefon' => '05321234567', 'nerede' => 'klinik', 'tc_girildi' => true, 'tarih' => 1]; }
    if ($k['id'] === $b) { $k['profil'] = ['nerede' => 'asm', 'asm_birim' => 'ORTAHİSAR 15', 'tarih' => 1]; }
    if ($k['id'] === $c) $k['durum'] = 'ayrildi';
}
unset($k);
$s = li_satirlar($d, '2026-02-10');
assert_true(count($s) === 2, 'Ayrılan asistan listede yok');
assert_true($s[0] === ['Ayşe Deneme', '10000000146', '0532 123 45 67', '01.03.2025', 'Klinik'], 'Satır sütunları: ad, TC, telefon, başlangıç, birim');
assert_true($s[1][4] === 'Eğitim ASM: ORTAHİSAR 15' && $s[1][1] === '' && $s[1][2] === '', 'Profil beyanından birim; boş TC/telefon boş kalır');
$d['rotasyonlar'][] = ['id' => 'r1', 'kisi_id' => $a, 'bolum' => 'acil', 'bas' => '2026-02-01', 'plan_bitis' => '2026-02-28', 'elle_bitis' => '', 'not' => ''];
assert_true(li_satirlar($d, '2026-02-10')[0][4] === pt_rotasyon_kisa_ad('acil'), 'Bugünü kapsayan rotasyon birimi belirler');
assert_true(li_satirlar($d, '2026-03-10')[0][4] === 'Klinik', 'Rotasyon dışında profil beyanına döner');

// Excel
$x = li_xlsx($s, ['Asistan adı', 'T.C. kimlik no', 'Telefon', 'Başlangıç tarihi', 'Bulunduğu birim']);
$tmp = tempnam(sys_get_temp_dir(), 'tl'); file_put_contents($tmp, $x);
$z = new ZipArchive(); assert_true($z->open($tmp) === true, 'xlsx zip olarak açılır');
$sheet = $z->getFromName('xl/worksheets/sheet1.xml');
assert_true($z->getFromName('[Content_Types].xml') !== false && $z->getFromName('xl/workbook.xml') !== false, 'xlsx gerekli parçalar');
assert_true(simplexml_load_string($sheet) !== false && strpos($sheet, '10000000146') !== false && strpos($sheet, 'Ayşe Deneme') !== false, 'xlsx geçerli XML ve veri içerir');
$z->close(); unlink($tmp);
$x2 = li_xlsx([['<&>"', '', '', '', '']], ['a', 'b', 'c', 'd', 'e']);
file_put_contents($tmp, $x2); $z->open($tmp); assert_true(simplexml_load_string($z->getFromName('xl/worksheets/sheet1.xml')) !== false, 'Özel karakterler kaçışlanır'); $z->close(); unlink($tmp);

// Erişim kaydı: kim/ne zaman/adet var, TC ve telefon yok
$d['liste_log'][] = ['zaman' => time(), 'kim' => 'u', 'yetki' => 'basasistan', 'islem' => 'indirdi', 'adet' => count($s)];
assert_true(strpos(json_encode($d['liste_log']), '10000000146') === false, 'Erişim kaydında TC yok');
assert_true(strpos(file_get_contents(dirname(__DIR__) . '/egitim/asistan-listesi.php'), "li_log('indirdi'") !== false && strpos(file_get_contents(dirname(__DIR__) . '/egitim/asistan-listesi.php'), "li_log('görüntüledi'") !== false, 'Görüntüleme ve indirme kayda yazılıyor');
$rm = new ReflectionFunction('li_log'); $kaynak = implode('', array_slice(file($rm->getFileName()), $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1));
assert_true(strpos($kaynak, "'tc'") === false && strpos($kaynak, 'telefon') === false, 'li_log TC/telefon yazmaz');
echo "Asistan listesi testleri geçti.\n";
