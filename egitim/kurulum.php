<?php
// Tek kullanımlık kurulum: ana yönetici (admin) hesabı (.htyonetici.php). Hesap oluşunca sayfa kendini kilitler.
// Ortak asistan hesabı kaldırıldı; asistanlar admin/başasistanın Hesaplar sayfasından açtığı kişisel hesaplarla girer.
require __DIR__ . '/ortak.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

if (is_file(YONETICI_CFG)) dur(403, 'Kurulum tamamlandı.');
$hedef = YONETICI_CFG; $ne = 'yönetici';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $k = trim($_POST['k'] ?? ''); $s = $_POST['s'] ?? ''; $s2 = $_POST['s2'] ?? '';
    if ($k === '' || strlen($s) < 8) $msg = 'Kullanıcı adı boş olamaz, şifre en az 8 karakter olmalı.';
    elseif ($s !== $s2) $msg = 'Şifreler aynı değil.';
    elseif (!hesap_yaz($hedef, $k, $s)) $msg = 'Dosya yazılamadı.';
    else {
        session_regenerate_id(true);
        oturum_yaz(kullanici_bul($k));
        header('Location: ./'); exit;
    }
}
?><!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Kurulum</title>
<style>body{font:16px system-ui,sans-serif;max-width:360px;margin:48px auto;padding:0 16px}label{display:block;margin:12px 0 4px;font-weight:600}input{width:100%;padding:9px;box-sizing:border-box}button{margin-top:16px;padding:10px 16px}p.e{color:#8a1c10;font-weight:600}</style></head><body>
<h1>Eğitim girişi kurulumu</h1><p><b><?= e(ucfirst($ne)) ?> hesabı</b> için kullanıcı adı ve şifre belirleyin. Bu adım bir kez yapılabilir.</p>
<?php if ($msg) echo '<p class="e">' . e($msg) . '</p>'; ?>
<form method="post"><label>Kullanıcı adı<input name="k" required></label><label>Şifre (en az 8 karakter)<input name="s" type="password" required></label><label>Şifre (tekrar)<input name="s2" type="password" required></label><button>Kaydet</button></form></body></html>
