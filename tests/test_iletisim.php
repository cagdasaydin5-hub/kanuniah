<?php
// Mesaj kutusu: yazışma, okundu bilgisi, hız sınırları, yönetici yetkisi. Veri geçici klasöre yazılır.
$gecici = sys_get_temp_dir() . '/iletisim_test_' . bin2hex(random_bytes(4));
mkdir($gecici . '/egitim', 0700, true);
define('ANKET_VERI', $gecici);
define('ANKET_EGITIM', $gecici . '/egitim');
define('ANKET_POSTA_TEST', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require dirname(__DIR__) . '/anket/ortak.php';
register_shutdown_function(function () use ($gecici) { exec('rm -rf ' . escapeshellarg($gecici)); });
function ok($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

ok(iletisim_denetle('')[0] !== '' && iletisim_denetle(str_repeat('a', 2001))[0] !== '' && iletisim_denetle("  Merhaba\r\n\r\n\r\n\r\nDünya \x07 ")[0] === '', 'Metin denetimi');
ok(iletisim_denetle("Merhaba\r\n\r\n\r\n\r\nDünya\x07")[1] === "Merhaba\n\nDünya", 'Satır sonu ve denetim karakteri temizlenir');

$ayse = uye_ekle(['kaynak' => 'kayit', 'ad' => 'Ayşe', 'eposta' => 'a@x.edu.tr', 'kurum' => 'X']);
$ali = uye_ekle(['kaynak' => 'kayit', 'ad' => 'Ali', 'eposta' => 'b@x.edu.tr', 'kurum' => 'X']);
$adm = uye_ekle(['id' => 'k-aaaaaaaaaaaa', 'kaynak' => 'kanuni', 'kanuni_ad' => 'kanuniadmin', 'kanuni_yetki' => 'kullanici', 'ad' => 'Y', 'kurum' => 'K']);
$hoca = uye_ekle(['id' => 'k-bbbbbbbbbbbb', 'kaynak' => 'kanuni', 'kanuni_ad' => 'hoca.b', 'kanuni_yetki' => 'hoca', 'ad' => 'H', 'kurum' => 'K']);
$mudur = uye_ekle(['id' => 'k-cccccccccccc', 'kaynak' => 'kanuni', 'kanuni_ad' => 'mudur', 'kanuni_yetki' => 'admin', 'ad' => 'M', 'kurum' => 'K']);
ok(iletisim_yonetici($adm) && iletisim_yonetici($mudur), 'kanuniadmin ve Eğitim admin yöneticidir');
ok(!iletisim_yonetici($hoca) && !iletisim_yonetici($ayse) && !iletisim_yonetici(null), 'Hoca, anket hesabı ve ziyaretçi yönetici değildir');
ok(!iletisim_yonetici(['kaynak' => 'kayit', 'kanuni_yetki' => 'admin']), 'Dışarıdan kayıtlı hesap kanuni_yetki alanıyla bile yönetici olamaz');

ok(iletisim_yonetici_okunmamis() === 0 && !iletisim_uye_okunmamis($ayse['id']), 'Başta bildirim yok');
ok(iletisim_ekle($ayse['id'], 'y', 'yok') === 'yok', 'Yönetici olmayan yazışmaya yanıt yazılmaz');
ok(iletisim_ekle($ayse['id'], 'u', 'Merhaba') === true, 'Üye yazar');
ok(iletisim_yonetici_okunmamis() === 1 && !iletisim_uye_okunmamis($ayse['id']), 'Yönetici için okunmamış');
ok(iletisim_ekle($ayse['id'], 'u', 'Bir daha') === 'sik', 'Hızlı ikinci mesaj engellenir');
iletisim_oku($ayse['id'], 'y');
ok(iletisim_yonetici_okunmamis() === 0, 'Yönetici okuyunca sayı düşer');
ok(iletisim_ekle($ayse['id'], 'y', 'Merhaba Ayşe') === true && iletisim_uye_okunmamis($ayse['id']), 'Yanıt üyede okunmamış olur');
ok(iletisim_yonetici_okunmamis() === 0, 'Yanıt yönetici sayısını artırmaz');
iletisim_oku($ayse['id'], 'u');
ok(!iletisim_uye_okunmamis($ayse['id']) && !iletisim_uye_okunmamis($ali['id']), 'Üye okuyunca temizlenir; başka üye etkilenmez');
ok(iletisim_konu($ali['id']) === null, 'Başkasının yazışması ayrı');

// Bekleyen ileti sınırı: yanıt gelmeden en fazla 5; yanıt gelince sayaç sıfırlanır
$d = json_decode(substr(file_get_contents(ILETISIM_DOSYA), strpos(file_get_contents(ILETISIM_DOSYA), "\n") + 1), true);
$gec = function () { iletisim_dosya(true, function (&$d) { foreach ($d['konular'] as $id => $k) foreach ($k['ileti'] as $i => $x) $d['konular'][$id]['ileti'][$i]['t'] -= 60; }); };
for ($i = 1; $i <= 5; $i++) { $gec(); ok(iletisim_ekle($ali['id'], 'u', "m$i") === true, "Bekleyen $i"); }
$gec(); ok(iletisim_ekle($ali['id'], 'u', 'altı') === 'bekleyen', 'Altıncı bekleyen ileti engellenir');
iletisim_ekle($ali['id'], 'y', 'yanıt'); $gec();
ok(iletisim_ekle($ali['id'], 'u', 'teşekkürler') === true, 'Yanıttan sonra yeniden yazılabilir');

iletisim_dosya(true, function (&$d) use ($ayse) { $d['konular'][$ayse['id']]['son'] -= 1000; });
ok(count(iletisim_konulari()) === 2 && iletisim_konulari()[0]['uye'] === $ali['id'], 'Liste en son hareket edene göre');
$g = iletisim_goster(iletisim_konu($ayse['id']), '<b>Ayşe</b>', true);
ok(strpos($g, '<b>') === false && strpos($g, 'Site yöneticisi') !== false, 'Çıktı kaçışlanır');
iletisim_sil($ali['id']);
ok(iletisim_konu($ali['id']) === null && iletisim_konu($ayse['id']) !== null, 'Silme yalnızca o yazışmayı siler');
ok(strpos(file_get_contents(ILETISIM_DOSYA), "<?php exit; ?>\n") === 0, 'Dosya PHP olarak çalıştırılınca boş döner');

// Eğitim bölümüne dokunulmaz
ok(glob($gecici . '/egitim/*') === [], 'Mesaj kutusu egitim/ klasörüne yazmaz');
ok(!isset($_SESSION['egitim']) && !isset($_SESSION['kullanici']), 'Mesaj kutusu Eğitim oturumu açmaz');
echo "iletisim: tamam\n";

// Bozuk dosyanın üzerine yazılmaz; açılamayan dosyada kayıt başarılı sayılmaz; boş CSRF belirteci geçmez
file_put_contents(ILETISIM_DOSYA, "<?php exit; ?>\n{\"konular\": {bozuk");
$bozuk = file_get_contents(ILETISIM_DOSYA);
ok(iletisim_ekle($ayse['id'], 'u', 'Yeni mesaj') === false && file_get_contents(ILETISIM_DOSYA) === $bozuk, 'Bozuk dosya üzerine yazılmaz');
file_put_contents(UYE_DOSYA, "<?php exit; ?>\n{\"uyeler\": {bozuk");
$bozukU = file_get_contents(UYE_DOSYA);
ok(uye_ekle(['eposta' => 'z@x.tr']) === false && file_get_contents(UYE_DOSYA) === $bozukU, 'Bozuk üye dosyası üzerine yazılmaz');
unlink(ILETISIM_DOSYA);
if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {   // root her yere yazabildiği için yalnızca root olmayanda denenir
    chmod($gecici, 0500);
    ok(iletisim_ekle($ayse['id'], 'u', 'Yazılamayan yer') === false, 'Yazılamazsa false döner');
    chmod($gecici, 0700);
}
// Boş oturum belirteci + boş form belirteci eşleşmiş sayılmamalı (csrf_dogrula exit eder, ayrı süreçte denenir)
$kod = 'define("ANKET_VERI", sys_get_temp_dir()); define("ANKET_EGITIM", sys_get_temp_dir()); $_SERVER["SCRIPT_FILENAME"] = "x"; require ' . var_export(dirname(__DIR__) . '/anket/ortak.php', true)
     . '; $_SESSION = ["csrf" => ""]; $_POST = ["t" => ""]; csrf_dogrula(); echo "GECTI";';
exec('php -r ' . escapeshellarg($kod) . ' 2>&1', $cikti);
ok(strpos(implode("\n", $cikti), 'GECTI') === false, 'Boş CSRF belirteci reddedilir');
echo "iletisim (ek): tamam\n";
