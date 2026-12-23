<?php
// Admin'in sayfa üzerinden düzenlediği yazılar: temizleme (betik/öznitelik geçmez), kayıt, yetki ve basım.
// Kayıt dosyası geçici klasöre yazılır; sunucudaki .htmetinler.php'ye dokunulmaz.
define('PT_TEST_MOD', true);
define('METIN_CFG', sys_get_temp_dir() . '/kah-metin-test-' . getmypid() . '.php');
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require dirname(__DIR__) . '/egitim/ortak.php';
function assert_true($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
register_shutdown_function(function () { if (is_file(METIN_CFG)) @unlink(METIN_CFG); });

// ---- Temizleme ----
$t = metin_temizle('<p><span class="ak-et" style="color:red" onclick="x()">Süre</span> Olgu <strong>5</strong> dk</p><script>alert(1)</script>');
assert_true($t === '<p><span class="ak-et">Süre</span> Olgu <b>5</b> dk</p>', 'Etiket korunur, betik ve öznitelikler atılır: ' . $t);
$t = metin_temizle('<div>Bir</div><div>İki&nbsp;satır</div>');
assert_true($t === '<p>Bir</p><p>İki satır</p>', 'Tarayıcının div satırları paragraf olur: ' . $t);
$t = metin_temizle('<a href="javascript:alert(1)">x</a> <a href="//kotu.example">y</a> <a href="kutuphane.php">z</a> <a href="https://kanuniah.tr/" target="_blank">w</a>');
assert_true(strpos($t, 'javascript') === false && strpos($t, '//kotu') === false, 'Tehlikeli bağlantılar düşer: ' . $t);
assert_true(strpos($t, '<a href="kutuphane.php">z</a>') !== false && strpos($t, '<a href="https://kanuniah.tr/">w</a>') !== false, 'Site içi ve https bağlantılar kalır: ' . $t);
$t = metin_temizle('<p>Bir</p><p>İki</p>', 'satir');
assert_true($t === 'Bir<br>İki', 'Tek paragraflı yazıda satırlar <br> olur: ' . $t);
$t = metin_temizle('<img src=x onerror=alert(1)>Merhaba<iframe src="x"></iframe>');
assert_true($t === 'Merhaba', 'Resim/iframe atılır: ' . $t);
$t = metin_temizle('<p><br></p><p>Dolu</p><p> </p>');
assert_true($t === '<p>Dolu</p>', 'Boş paragraflar atılır: ' . $t);
assert_true(metin_anahtar_gecerli('oryantasyon.isleyis') && !metin_anahtar_gecerli('../x') && !metin_anahtar_gecerli(''), 'Anahtar denetimi');

// ---- Yetki: yalnızca ana yönetici (admin) düzenleyebilir ----
$_SESSION = ['ok' => true, 'rol' => 'asistan', 'ek' => true, 'yetki' => 'asistan'];
assert_true(!metin_duzenleyebilir(), 'Asistan düzenleyemez');
$_SESSION = ['ok' => true, 'rol' => 'yonetici', 'yetki' => 'basasistan'];
assert_true(!metin_duzenleyebilir(), 'Başasistan düzenleyemez');
$_SESSION = ['ok' => true, 'rol' => 'yonetici', 'ana' => true];
assert_true(metin_duzenleyebilir(), 'Admin düzenler');

// ---- Kayıt ve basım ----
assert_true(metinler() === [], 'Başta kayıt yok');
assert_true(metinler_yaz(['oryantasyon.isleyis' => ['html' => '<p>Yeni süre 4 ay</p>', 'zaman' => 1, 'kim' => 'admin']]), 'Kayıt yazılır');
assert_true((fileperms(METIN_CFG) & 0777) === 0600, 'Kayıt dosyası 0600');
assert_true(metinler()['oryantasyon.isleyis']['html'] === '<p>Yeni süre 4 ay</p>', 'Kayıt okunur');
$h = metin('oryantasyon.isleyis', '<p>Eski</p>', 'blok', 'Kısaca işleyiş');
assert_true(strpos($h, 'Yeni süre 4 ay') !== false && strpos($h, 'Eski') === false, 'Kaydedilen yazı varsayılanın yerine geçer');
assert_true(strpos($h, 'data-mt="oryantasyon.isleyis"') !== false && strpos($h, 'data-mt-ozel="1"') !== false, 'Admin düzenleme işaretlerini görür');
$h = metin('kutuphane.ust', 'Varsayılan', 'satir', 'Üst açıklama', 'lede');
assert_true($h === '<p class="lede" data-mt="kutuphane.ust" data-mt-mod="satir" data-mt-ad="Üst açıklama">Varsayılan</p>', 'Kayıt yoksa varsayılan: ' . $h);
$s = metin_arac_ekle('<html><body><p data-mt="x">a</p></body></html>');
assert_true(strpos($s, 'metin-duzenle.js') !== false && strpos($s, 'MT_T') < strpos($s, '</body>'), 'Admin sayfasına düzenleme betiği eklenir');
$_SESSION = ['ok' => true, 'rol' => 'asistan', 'ek' => true, 'yetki' => 'asistan'];
$h = metin('kutuphane.ust', 'Varsayılan', 'satir', 'Üst açıklama', 'lede');
assert_true($h === '<p class="lede">Varsayılan</p>', 'Asistan düz yazıyı görür, işaret yok: ' . $h);
assert_true(metin_arac_ekle('<body><p data-mt="x">a</p></body>') === '<body><p data-mt="x">a</p></body>', 'Asistana betik eklenmez');
echo "test_metin: tamam\n";
