<?php
// Düzenlenebilir yazıları kaydeder (assets/metin-duzenle.js çağırır). Yalnızca ana yönetici (admin).
// POST: t (csrf), is = kaydet | sifirla, k (anahtar), mod (satir | blok), html. Yanıt JSON.
require __DIR__ . '/ortak.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function mt_cevap($kod, $veri) { http_response_code($kod); echo json_encode($veri, JSON_UNESCAPED_UNICODE); exit; }

if (!rol()) mt_cevap(401, ['hata' => 'Oturum kapanmış; yeniden giriş yapın.']);
if (!metin_duzenleyebilir()) mt_cevap(403, ['hata' => 'Yazıları yalnızca admin düzenleyebilir.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') mt_cevap(405, ['hata' => 'Yalnızca POST.']);
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['t'] ?? ''))) mt_cevap(400, ['hata' => 'Oturum süresi doldu; sayfayı yenileyin.']);

$k = (string)($_POST['k'] ?? '');
if (!metin_anahtar_gecerli($k)) mt_cevap(400, ['hata' => 'Geçersiz yazı.']);
$is = (string)($_POST['is'] ?? '');
$d = metinler();

if ($is === 'sifirla') {
    unset($d[$k]);
    if (!metinler_yaz($d)) mt_cevap(500, ['hata' => 'Kaydedilemedi (sunucu yazma izni).']);
    mt_cevap(200, ['ok' => true, 'sifirlandi' => true]);
}
if ($is !== 'kaydet') mt_cevap(400, ['hata' => 'Geçersiz işlem.']);

$mod = in_array($_POST['mod'] ?? '', METIN_MODLAR, true) ? $_POST['mod'] : 'blok';
$ham = (string)($_POST['html'] ?? '');
if (strlen($ham) > METIN_SINIR * 3) mt_cevap(400, ['hata' => 'Yazı çok uzun.']);
$html = metin_temizle($ham, $mod);
if (strlen($html) > METIN_SINIR) mt_cevap(400, ['hata' => 'Yazı çok uzun.']);
if (trim(strip_tags($html)) === '') mt_cevap(400, ['hata' => 'Yazı boş olamaz. Eski hâline getirmek için "Varsayılana dön"ü kullanın.']);

$d[$k] = ['html' => $html, 'zaman' => time(), 'kim' => (string)($_SESSION['kullanici'] ?? '')];
if (!metinler_yaz($d)) mt_cevap(500, ['hata' => 'Kaydedilemedi (sunucu yazma izni).']);
mt_cevap(200, ['ok' => true, 'html' => $html]);
