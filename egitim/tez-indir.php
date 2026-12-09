<?php
// Tez dosyası indirme: yalnızca tezin asistanı, danışman hocası ve admin. Dosya web kökünden doğrudan sunulmaz;
// diskte rastgele adla (TZ_DEPO) durur, buradan yetki denetiminden sonra "indirme" olarak verilir.
//   tez-indir.php?a=ASISTAN_ID&f=DOSYA_ID
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
require __DIR__ . '/tez-motor.php';
if (!rol()) { http_response_code(403); exit('Giriş gerekli.'); }
if (sifre_degismeli()) { header('Location: sifre.php'); exit; }

$kim = tz_kim();
$aid = (string)($_GET['a'] ?? '');
$fid = (string)($_GET['f'] ?? '');
$d = tz_oku();
$t = tz_tez($d, $aid);
if (!$kim || !tz_erisim($kim, $t, $aid)) { http_response_code(403); exit('Bu dosyaya erişim yetkiniz yok.'); }
$x = tz_dosya_bul($t, $fid);
$p = $x ? tz_dosya_yolu($fid) : null;
if (!$x || !$p || !is_file($p)) { http_response_code(404); exit('Dosya bulunamadı.'); }

// Tarayıcıda açılmaz, her zaman indirilir; tür tahmini yapılmaz.
header('Content-Type: application/octet-stream');
header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($x['ad']));
header('Content-Length: ' . filesize($p));
header('Cache-Control: private, no-store');
header('Content-Security-Policy: sandbox');
readfile($p);
