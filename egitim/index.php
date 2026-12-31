<?php
require __DIR__ . '/ortak.php';
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');

if (!is_file(YONETICI_CFG)) { header('Location: kurulum.php'); exit; }

if (isset($_GET['cikis'])) {
    oturum_kapat();
    header('Location: ../');
    exit;
}

$hata = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $k = trim($_POST['k'] ?? '');
    $s = $_POST['s'] ?? '';
    $hesap = kullanici_bul($k);
    if ($hesap && password_verify($s, $hesap['hash'])) {
        session_regenerate_id(true);
        oturum_yaz($hesap);
        unset($_SESSION['profil_tamam'], $_SESSION['profil_gec'], $_SESSION['ay_tamam'], $_SESSION['ay_gec'], $_SESSION['ilk_sifre_dogrulandi']);
        // Başlangıç şifresini az önce yazdı: ilk şifre belirlemede mevcut şifre bir daha sorulmaz (sifre.php)
        if (sifre_degismeli()) $_SESSION['ilk_sifre_dogrulandi'] = time();
        // "Bu cihazda oturumu açık tut" işaretliyse cihaz çıkış yapana kadar açık kalır.
        if (!empty($_POST['h'])) kalici_ver(); else kalici_sil();
        header('Location: ' . (sifre_degismeli() ? 'sifre.php' : (profil_gerekli() ? 'profil.php' : (ay_sorusu_gerekli() ? 'ay-soru.php' : './'))));
        exit;
    }
    sleep(1);
    $hata = 'Kullanıcı adı veya şifre hatalı.';
}

if (rol()) {
    if (sifre_degismeli()) { header('Location: sifre.php'); exit; }
    if (profil_gerekli()) { header('Location: profil.php'); exit; }
    if (sahu_birim_gerekli()) { header('Location: sahu-birim.php'); exit; }
    if (ay_sorusu_gerekli()) { header('Location: ay-soru.php'); exit; }
    if (($donus = giris_donus_al()) !== '') { header('Location: ' . $donus); exit; }
    $k = $_GET['k'] ?? '';
    $f = (preg_match('/^[a-z0-9-]+$/', $k) && is_file(__DIR__ . "/sayfa-$k.html")) ? "sayfa-$k.html" : 'icerik.html';
    $h = file_get_contents(__DIR__ . '/' . $f);
    if ($f === 'icerik.html') {
        $h = preg_replace_callback('#<p class="lede">(.*?)</p>#s', function ($m) {
            return metin('ana.ust', $m[1], 'satir', 'Üst açıklama', 'lede');
        }, $h, 1);
    }
    $kutu = static function (string $href, string $baslik, string $not): string {
        return '<a class="tile" href="' . $href . '"><b>' . $baslik . '</b><span>' . $not . '</span></a>';
    };
    $grup = static function (string $id, string $baslik, array $kutular): string {
        if (!$kutular) return '';
        return '<section class="grup" aria-labelledby="g-' . $id . '"><h2 id="g-' . $id . '">' . $baslik
            . '</h2><div class="grid kutular">' . implode('', $kutular) . '</div></section>';
    };
    $klinik = sahu_hesabi() ? [] : [
        $kutu('calisma.php', 'Çalışma listesi', 'Kim, hangi gün, hangi birimde'),
        $kutu('puantaj.php', 'Puantaj ve rotasyon', 'İzin/rapor bildirimi, rotasyon takibi, çıktılar'),
    ];
    if (asistan_sayilir()) {
        $klinik[] = $kutu('tez.php', 'Tezim', 'Konu, danışman, izlem ve teslimler · yalnızca siz ve danışmanınız');
    } elseif (hesap_yetki() === 'hoca') {
        $klinik[] = $kutu('tez.php', 'Tez danışmanlığı', 'Asistanlarınızın izlemleri ve yaklaşan teslimler');
    } elseif (hesap_yetki() === 'admin') {
        $klinik[] = $kutu('tez.php', 'Tez takibi', 'Tüm tez süreleri ve danışman atamaları · yalnızca admin');
    }
    if (asistan_listesi_yetkisi()) {
        $klinik[] = $kutu('asistan-listesi.php', 'Asistan listesi', 'Ad, T.C., telefon, başlangıç, birim · Excel');
    }
    elseif (asistan_listesi_gorur()) {
        $klinik[] = $kutu('asistan-listesi.php', 'Asistan listesi', 'Ad, telefon, bulunduğu birim · iletişim için');
    }
    if (sahu_hesabi()) $klinik[] = $kutu('sahu-birim.php', 'Çalıştığım ASM', 'Asistan listesinde birim olarak görünür · yazmazsanız SAHU yazar');
    if (asistan_sayilir()) {
        $klinik[] = $kutu('asistan-profil.php', 'Profil sayfam', 'Bilgileriniz, rotasyonlarınız, sunumlarınız · yalnızca siz ve yetkililer');
        $klinik[] = $kutu('profil.php', 'Profilim', 'Başlangıç, rotasyonlar, yeriniz ve telefon');
    }
    $hesap = [];
    if (!ortak_asistan()) {
        $kim = trim(($_SESSION['isim'] ?? '') !== '' ? $_SESSION['isim'] : ($_SESSION['kullanici'] ?? ''));
        $yetkiAd = YETKI_ADLARI[hesap_yetki()] ?? '';
        $etiket = trim($kim . ($yetkiAd ? " · $yetkiAd" : ''));
        $hesap[] = $kutu('sifre.php', 'Şifre değiştir', ($etiket !== '' ? e($etiket) . ' · ' : '') . 'Şifrenizi yenileyin');
    }
    if (hesap_yonetim_yetkisi()) {
        $hesap[] = $kutu('hesaplar.php', 'Hesaplar ve yetkiler', 'Hesap açın, yetki verin, şifre sıfırlayın');
    }
    if (rol() === 'yonetici') {
        $hesap[] = $kutu('yonetim.php', 'Dosya yönetimi', 'Yükle, klasör aç, adlandır, taşı, sil · yalnızca yönetici');
    }
    $h = str_replace(['<!--KLINIK-->', '<!--HESAP-->'],
        [$grup('klinik', 'Klinik işleyiş', $klinik), $grup('hesap', 'Hesap ve yönetim', $hesap)], $h);
    $bilgi = '';
    if (!empty($_SESSION['ana_mesaj'])) {
        $bilgi = '<p class="callout" role="status">' . e($_SESSION['ana_mesaj']) . '</p>';
        unset($_SESSION['ana_mesaj']);
    }
    // Oryantasyondaki (puantaj başlangıcından ilk 4 hafta ya da elle eklenmiş) asistan kendi haftasını ana sayfada görür
    if (asistan_sayilir() && !sifre_degismeli()) {
        require_once __DIR__ . '/puantaj-motor.php';
        require_once __DIR__ . '/oryantasyon-motor.php';
        $bugun = date('Y-m-d');
        $pd = pt_oku();
        $benK = pt_oturum_kisisi($pd);
        $benIsim = $benK['ad'] ?? trim((string)($_SESSION['isim'] ?? ''));
        $b = $benIsim !== '' ? or_benim(planla(or_birlesik(or_oku(), $pd, $bugun)), $bugun, $benIsim, $benK['id'] ?? '') : null;
        if ($b && $b['durum'] === 'simdi') {
            $bilgi .= '<p class="callout" role="status"><b>Oryantasyondasınız: ' . $b['hafta'] . '. hafta</b> · ' . e($b['ad']) . ' · ' . e($b['aralik'])
                . ' · <a href="oryantasyon.php">Programım</a></p>';
        } elseif ($b && $b['durum'] === 'gelecek') {
            $bilgi .= '<p class="callout" role="status"><b>Oryantasyonunuz ' . e(t($b['bas'])) . ' tarihinde başlıyor.</b> <a href="oryantasyon.php">Programım</a></p>';
        }
    }
    if ($bilgi !== '') {
        $h = preg_replace('/<(?:section class="grup"|div class="grid")/', strtr($bilgi, ['\\' => '\\\\', '$' => '\\$']) . "\n  $0", $h, 1);
    }
    echo metin_arac_ekle($h);
    exit;
}

$h = file_get_contents(__DIR__ . '/giris.html');
$kutu = $hata ? '<p class="giris-hata" role="alert">' . e($hata) . '</p>' : '';
echo str_replace('<!--HATA-->', $kutu, $h);
