<?php
// Giriş yapmış kullanıcıya egitim/dosyalar/ içindeki dosyayı verir: dl.php?d=dosya-adi.pdf
require __DIR__ . '/ortak.php';     // oturum (ve kalıcı giriş) oradan
if (!rol()) { dur(403, 'Giriş gerekli.'); }
if (sifre_degismeli()) { header('Location: sifre.php'); exit; }
$f = basename($_GET['d'] ?? '');
$p = __DIR__ . '/dosyalar/' . $f;
if ($f === '' || $f[0] === '.' || !is_file($p)) { dur(404, 'Dosya bulunamadı.'); }
header('Content-Type: ' . (mime_content_type($p) ?: 'application/octet-stream'));
header('Content-Disposition: inline; filename="' . rawurlencode($f) . '"');
header('Content-Length: ' . filesize($p));
header('Cache-Control: private, no-store');
readfile($p);
