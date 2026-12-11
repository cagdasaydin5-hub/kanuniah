<?php
// Eğitim ana sayfası görünüm testi: her yetki için sahte oturumla index.php çalıştırılır (yalnızca sentetik veri).
// Çalıştırma: php tests/test_ana_sayfa.php
$kok = dirname(__DIR__) . '/egitim';
$tmp = sys_get_temp_dir() . '/kah-ana-' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
foreach (glob($kok . '/*.{php,html}', GLOB_BRACE) as $f) copy($f, $tmp . '/' . basename($f));
// Sentetik hesaplar: oturum her istekte hesap dosyalarından tazelendiği için gerçek kayıtlar gerekir.
$hs = password_hash('x', PASSWORD_DEFAULT);
$yaz = function ($dosya, $d) use ($tmp) { file_put_contents("$tmp/$dosya", "<?php\nreturn " . var_export($d, true) . ";\n"); };
$yaz('.htsifre.php', ['kullanici' => 'ortak', 'hash' => $hs]);
$yaz('.htyonetici.php', ['kullanici' => 'adm', 'hash' => $hs]);
$yaz('.htyoneticiler.php', [
    'bas' => ['hash' => $hs, 'yetki' => 'basasistan', 'isim' => 'Başasistan Deneme', 'ilk' => false],
    'hoc' => ['hash' => $hs, 'yetki' => 'hoca', 'isim' => 'Hoca Deneme', 'ilk' => false]]);
$yaz('.htasistanlar.php', [
    'pt'  => ['hash' => $hs, 'yetki' => 'puantaj', 'isim' => 'Puantaj Deneme', 'ilk' => false],
    'asi' => ['hash' => $hs, 'yetki' => 'asistan', 'isim' => 'Asistan Deneme', 'ilk' => false]]);
file_put_contents($tmp . '/prep.php', '<?php
$_SERVER["REQUEST_METHOD"] = "GET"; if (getenv("KAH_K")) $_GET["k"] = getenv("KAH_K"); session_start();
$_SESSION = ["ok" => 1, "kullanici" => getenv("KAH_ROL"), "profil_tamam" => true];');
$HESAP = ['admin' => 'adm', 'basasistan' => 'bas', 'hoca' => 'hoc', 'puantaj' => 'pt', 'asistan' => 'asi', 'ortak' => 'ortak'];

function goster($tmp, $rol) {
    global $HESAP;
    $cmd = 'cd ' . escapeshellarg($tmp) . ' && KAH_ROL=' . escapeshellarg($HESAP[$rol]) . ' SCRIPT_FILENAME=index.php php -d display_errors=0 -d auto_prepend_file=prep.php index.php';
    return (string)shell_exec($cmd);
}
function fail($m) { fwrite(STDERR, "FAIL: $m\n"); exit(1); }
function var_mi($h, $href) { return strpos($h, 'href="' . $href . '"') !== false; }

// rol => [görünmesi gerekenler, görünmemesi gerekenler, görünmesi gereken başlıklar, görünmemesi gereken başlıklar]
$ortak = ['oryantasyon.php', 'akademik.php', 'kutuphane.php', 'sunum-ekle.php', '?k=sablonlar', 'calisma.php', 'puantaj.php'];
$durumlar = [
    'admin'      => [['tez.php', 'hesaplar.php', 'yonetim.php', 'sifre.php'], ['profil.php'], ['Hesap ve yönetim'], []],
    'basasistan' => [['profil.php', 'tez.php', 'hesaplar.php', 'yonetim.php', 'sifre.php'], [], ['Hesap ve yönetim'], []],
    'hoca'       => [['tez.php', 'sifre.php', 'yonetim.php'], ['profil.php', 'hesaplar.php'], ['Hesap ve yönetim'], []],
    'puantaj'    => [['profil.php', 'tez.php', 'sifre.php'], ['hesaplar.php', 'yonetim.php'], ['Hesap ve yönetim'], []],
    'asistan'    => [['profil.php', 'tez.php', 'sifre.php'], ['hesaplar.php', 'yonetim.php'], ['Hesap ve yönetim'], []],
    'ortak'      => [[], ['profil.php', 'tez.php', 'sifre.php', 'hesaplar.php', 'yonetim.php'], [], ['Hesap ve yönetim']],
];
foreach ($durumlar as $rol => [$var, $yok, $baslik, $baslikYok]) {
    $h = goster($tmp, $rol);
    if (strpos($h, 'Kliniğimizin eğitim alanı') === false) fail("$rol: ana sayfa açılmadı");
    foreach (array_merge($ortak, $var) as $x) if (!var_mi($h, $x)) fail("$rol: '$x' kutusu olmalı");
    foreach ($yok as $x) if (var_mi($h, $x)) fail("$rol: '$x' kutusu olmamalı");
    foreach (array_merge(['Eğitim', 'Klinik işleyiş'], $baslik) as $b) if (strpos($h, '>' . $b . '</h2>') === false) fail("$rol: '$b' başlığı olmalı");
    foreach ($baslikYok as $b) if (strpos($h, '>' . $b . '</h2>') !== false) fail("$rol: boş '$b' grubunun başlığı gösterilmemeli");
    // sıra: Eğitim grubu önce, sonra Klinik, sonra Hesap
    $p1 = strpos($h, 'id="g-egitim"'); $p2 = strpos($h, 'id="g-klinik"'); $p3 = strpos($h, 'id="g-hesap"');
    if (!($p1 < $p2) || ($p3 !== false && !($p2 < $p3))) fail("$rol: grup sırası yanlış");
    if (strpos($h, '<!--') !== false && preg_match('/<!--(KLINIK|HESAP|BILGI|YONETIM)-->/', $h)) fail("$rol: işaretçi kalmış");
    // başasistan/puantaj/asistan yalnız kendi sırasıyla: Tezim, Profilim sıralı
    if (in_array($rol, ['asistan', 'basasistan', 'puantaj'], true) && strpos($h, 'Tezim') > strpos($h, 'Profilim')) fail("$rol: Tezim, Profilim'den önce gelmeli");
}
// sunum şablonları sayfası etkilenmez (önizlemeli .tile'lar)
$s = shell_exec('cd ' . escapeshellarg($tmp) . ' && KAH_K=sablonlar KAH_ROL=asi SCRIPT_FILENAME=index.php php -d display_errors=0 -d auto_prepend_file=prep.php index.php');
if (substr_count((string)$s, 'class="tile"') < 11 || strpos((string)$s, 'onizleme-01.jpg') === false) fail('sunum şablonları sayfası bozulmuş');
if (strpos((string)$s, 'class="grup"') !== false) fail('şablon sayfasına grup yapısı sızmış');
echo "Eğitim ana sayfa testleri geçti.\n";
