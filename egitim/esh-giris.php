<?php
// ESH (Evde Sağlık'ın hastane içi uygulaması) giriş doğrulaması: kullanıcı adı ve şifreyi alır; yalnız doğru/yanlış,
// ad ve görev döner. Oturum açmaz, çerez yazmaz. Üst üste yanlış denemede kapanır.
require __DIR__ . '/ortak.php';
header_remove('Set-Cookie');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!defined('ESH_DENEME')) define('ESH_DENEME', __DIR__ . '/.htesh-deneme.php');   // depoda yok, doğrudan erişime kapalı
const ESH_SURE = 900;          // 15 dakika
const ESH_KISI_SINIR = 8;      // aynı adres + aynı kullanıcı
const ESH_ADRES_SINIR = 60;    // aynı adres (hastanenin tamamı tek adresten görünür)

function esh_bitir($d, $kod = 200) { http_response_code($kod); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

// Deneme dosyasını kilitleyip okur, eskiyen kayıtları atar; $f listeyi (başvuruyla) değiştirirse geri yazar.
function esh_denemeler($f) {
    $h = fopen(ESH_DENEME, 'c+');
    if (!$h) { $bos = []; return $f($bos); }
    flock($h, LOCK_EX);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $d = $i === false ? [] : (json_decode(substr($s, $i + 1), true) ?: []);
    foreach ($d as $a => $z) {
        $z = array_values(array_filter($z, function ($t) { return $t > time() - ESH_SURE; }));
        if ($z) $d[$a] = $z; else unset($d[$a]);
    }
    $sonuc = $f($d);
    rewind($h); ftruncate($h, 0);
    fwrite($h, "<?php exit; ?>\n" . json_encode($d));
    fflush($h); @chmod(ESH_DENEME, 0600);
    flock($h, LOCK_UN); fclose($h);
    return $sonuc;
}

$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') esh_bitir(['ok' => false], 405);
if (empty($_SERVER['HTTPS']) && !in_array($ip, ['127.0.0.1', '::1'], true)) esh_bitir(['ok' => false], 403);

$g = json_decode((string)file_get_contents('php://input', false, null, 0, 2000), true);
$k = trim((string)($g['k'] ?? ''));
$s = (string)($g['s'] ?? '');
if ($k === '' || $s === '' || strlen($k) > 80 || strlen($s) > 200) esh_bitir(['ok' => false], 400);

$kisi = 'k:' . sha1($ip . '|' . mb_strtolower($k));
$adres = 'a:' . sha1($ip);
$dolu = esh_denemeler(function (&$d) use ($kisi, $adres) {
    return count($d[$kisi] ?? []) >= ESH_KISI_SINIR || count($d[$adres] ?? []) >= ESH_ADRES_SINIR;
});
if ($dolu) esh_bitir(['ok' => false, 'neden' => 'fren']);

$h = kullanici_bul($k);
if (!$h || !password_verify($s, $h['hash'])) {
    esh_denemeler(function (&$d) use ($kisi, $adres) { $d[$kisi][] = time(); $d[$adres][] = time(); });
    sleep(1);
    esh_bitir(['ok' => false]);
}
if ($h['ek'] && $h['ilk']) esh_bitir(['ok' => false, 'neden' => 'sifre']);
esh_denemeler(function (&$d) use ($kisi) { unset($d[$kisi]); });
esh_bitir(['ok' => true, 'ad' => $h['ad'], 'isim' => $h['isim'] !== '' ? $h['isim'] : $h['ad'], 'gorev' => $h['yetki']]);
