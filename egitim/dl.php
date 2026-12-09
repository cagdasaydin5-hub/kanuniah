<?php
// Giriş yapmış kullanıcıya egitim/dosyalar/ içindeki dosyayı verir: dl.php?d=dosya-adi.pdf
require __DIR__ . '/ortak.php';     // oturum (ve kalıcı giriş) oradan
if (!rol()) { http_response_code(403); exit('Giriş gerekli.'); }
if (sifre_degismeli()) { header('Location: sifre.php'); exit; }
$f = basename($_GET['d'] ?? '');
$p = __DIR__ . '/dosyalar/' . $f;
if ($f === '' || $f[0] === '.' || !is_file($p)) { http_response_code(404); exit('Dosya bulunamadı.'); }
header('Content-Type: ' . (mime_content_type($p) ?: 'application/octet-stream'));
header('Content-Disposition: inline; filename="' . rawurlencode($f) . '"');
header('Content-Length: ' . filesize($p));
header('Cache-Control: private, no-store');
readfile($p);
