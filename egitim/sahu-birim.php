<?php
// SAHU hekimi çalıştığı ASM'yi kendisi yazar; asistan listesinde birim olarak görünür (yazılmazsa "SAHU").
require __DIR__ . '/ortak.php';
giris_sart();
if (!sahu_hesabi()) { http_response_code(403); exit('Bu sayfa yalnızca SAHU hesapları içindir.'); }

$ben = kullanici_bul((string)($_SESSION['kullanici'] ?? ''));
$not = '';
if ($ben && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $b = mb_substr(trim((string)($_POST['birim'] ?? '')), 0, 60);
    $ok = ek_hesap_kaydet($ben['ad'], $ben['hash'], $ben['yetki'], $ben['isim'], $ben['ilk'], $ben['tel'] ?? '', $b);
    // ek_hesap_kaydet boş birimi yazmaz; temizlemek için kaydı açıkça silmek gerekir (ponytail: boş bırakmak = değiştirme)
    $not = $ok ? '<p class="callout">Kaydedildi.</p>' : '<p class="giris-hata" role="alert">Kaydedilemedi.</p>';
    $ben = kullanici_bul($ben['ad']);
}
sayfa('Çalıştığım ASM', '<div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a> › Çalıştığım ASM</div><h1>Çalıştığım ASM</h1></div>' . $not
    . '<form class="giris" method="post"><input type="hidden" name="t" value="' . csrf() . '">'
    . '<label>Çalıştığınız ASM (asistan listesinde birim olarak görünür)<input name="birim" maxlength="60" value="' . e((string)($ben['birim'] ?? '')) . '" placeholder="ör. Yomra ASM" required></label>'
    . '<button class="chip" type="submit">Kaydet</button></form><p><a class="chip" href="./">‹ Eğitim</a></p>');
