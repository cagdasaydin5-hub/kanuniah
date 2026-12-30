<?php
// ESH giriş doğrulama ucu (egitim/esh-giris.php): doğru/yanlış şifre, geçici şifre, deneme sınırı, çerez yazılmaması.
// Yalnızca sahte hesaplar; hesap dosyaları geçici yazılır ve test sonunda silinir (var olan dosyaya dokunulmaz).
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$kok = dirname(__DIR__);
require $kok . '/egitim/ortak.php';
function assert_true($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
$deneme = $kok . '/egitim/.htesh-deneme.php';
if (is_file(EK_ASISTAN_CFG) || is_file(EK_YONETICI_CFG) || is_file($deneme)) { echo "Hesap dosyaları var; test atlandı.\n"; exit(0); }
$sunucu = null;
register_shutdown_function(function () use (&$sunucu, $deneme) {
    if (is_resource($sunucu)) proc_terminate($sunucu);
    foreach ([EK_ASISTAN_CFG, EK_YONETICI_CFG, $deneme] as $f) if (is_file($f)) @unlink($f);
});

assert_true(ek_hesap_kaydet('deneme.asistan', password_hash('Deneme-Sifre-1', PASSWORD_DEFAULT), 'asistan', 'Deneme Asistan', false), 'Hesap kaydedilir');
assert_true(ek_hesap_kaydet('yeni.asistan', password_hash('Gecici-Sifre-1', PASSWORD_DEFAULT), 'asistan', 'Yeni Asistan', true), 'Geçici şifreli hesap kaydedilir');

$port = 8123;
$sunucu = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $kok], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $borular);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

function sor($k, $s, $yontem = 'POST') {
    global $port;
    $c = stream_context_create(['http' => ['method' => $yontem, 'header' => "Content-Type: application/json\r\n",
        'content' => json_encode(['k' => $k, 's' => $s]), 'ignore_errors' => true, 'timeout' => 10]]);
    $g = (string)file_get_contents("http://127.0.0.1:$port/egitim/esh-giris.php", false, $c);
    return [json_decode($g, true), implode("\n", $http_response_header)];
}

[$y, $bas] = sor('deneme.asistan', 'Deneme-Sifre-1');
assert_true($y === ['ok' => true, 'ad' => 'deneme.asistan', 'isim' => 'Deneme Asistan', 'gorev' => 'asistan'], 'Doğru şifre: ad ve görev döner');
assert_true(stripos($bas, 'Set-Cookie') === false, 'Çerez yazılmaz');
assert_true(sor('deneme.asistan', 'yanlis')[0] === ['ok' => false], 'Yanlış şifre');
assert_true(sor('olmayan', 'yanlis')[0] === ['ok' => false], 'Olmayan kullanıcı aynı yanıtı alır');
assert_true(sor('yeni.asistan', 'Gecici-Sifre-1')[0] === ['ok' => false, 'neden' => 'sifre'], 'Geçici şifreyle girilmez');
assert_true(strpos(sor('deneme.asistan', 'x', 'GET')[1], ' 405') !== false, 'GET kabul edilmez');
for ($i = 0; $i < 8; $i++) sor('deneme.asistan', 'yanlis');
assert_true(sor('deneme.asistan', 'Deneme-Sifre-1')[0] === ['ok' => false, 'neden' => 'fren'], 'Üst üste yanlış denemede kapanır');
echo "ESH giriş testleri geçti.\n";
