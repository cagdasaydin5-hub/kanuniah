<?php
// Mesaj kutusu: giriş yapmış üyeyle site yöneticisi arasındaki yazışmalar. ortak.php'nin sonunda yüklenir.
// Her üyenin tek bir yazışması (konusu) vardır; yönetici aynı yazışmaya yanıt yazar. Veri yalnızca sunucuda durur (depoda yok):
//   .htiletisim.php → {"konular": {üye_id: {uye, t, son, ileti: [{k: 'u'|'y', t, m}], u_oku, y_oku}}}
// 'u' üyenin, 'y' yöneticinin iletisidir. u_oku: üye son yanıtı okudu; y_oku: yönetici son iletiyi okudu.
// Bu kutu yalnızca /anket/ oturumunu kullanır; egitim/ bölümüne hiçbir erişim vermez ve egitim/ dosyalarına dokunmaz.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'iletisim-veri.php') { http_response_code(403); exit; }

define('ILETISIM_DOSYA', ANKET_VERI . '/.htiletisim.php');
const ILETISIM_ENAZ = 2;
const ILETISIM_ENCOK = 2000;
const ILETISIM_ARALIK_SN = 20;          // aynı üyenin iki iletisi arası
const ILETISIM_BEKLEYEN_ENCOK = 5;      // yanıt gelmeden art arda gönderilebilecek ileti
const ILETISIM_GUNLUK_ENCOK = 20;       // üye başına 24 saatte
const ILETISIM_YAZISMA_ENCOK = 300;     // bir yazışmadaki toplam ileti; dolunca en eskiler silinir

// Gelen kutusunu yalnızca site yöneticisi (Kanuni Eğitim "admin" yetkisi ya da ANKET_YONETICI_HESAPLARI) okur.
// Anket onaylayan hocalar okumaz: mesajlar üyelerle yönetici arasındadır.
function iletisim_yonetici($u) {
    if (!$u || ($u['kaynak'] ?? '') !== 'kanuni') return false;
    return ($u['kanuni_yetki'] ?? '') === 'admin' || in_array(kucuk($u['kanuni_ad'] ?? ''), ANKET_YONETICI_HESAPLARI, true);
}

function iletisim_dosya($yaz, callable $f) {
    $h = @fopen(ILETISIM_DOSYA, $yaz ? 'c+' : 'r');
    if (!$h) { if ($yaz) return false; $d = ['konular' => []]; return $f($d); }
    flock($h, $yaz ? LOCK_EX : LOCK_SH);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $d = $i === false ? [] : json_decode(substr($s, $i + 1), true);
    // Dosya doluyken çözülemiyorsa (yarım yazılmış ya da bozuk) yazma kipinde dokunma: üzerine boş veri yazılırsa her şey silinir.
    if (!is_array($d) && trim($s) !== '') { if ($yaz) { flock($h, LOCK_UN); fclose($h); return false; } $d = []; }
    if (!is_array($d)) $d = [];
    if (!isset($d['konular']) || !is_array($d['konular'])) $d['konular'] = [];
    $once = $d;
    $sonuc = $f($d);
    if ($yaz && $d !== $once) {
        rewind($h); ftruncate($h, 0);
        fwrite($h, "<?php exit; ?>\n" . json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($h); @chmod(ILETISIM_DOSYA, 0600);
    }
    flock($h, LOCK_UN); fclose($h);
    return $sonuc;
}

// İleti metnini temizler (denetim karakterleri atılır, satır sonları korunur). Döner: [hata ya da '', metin]
function iletisim_denetle($m) {
    $m = str_replace(["\r\n", "\r"], "\n", (string)$m);
    $m = (string)preg_replace('/[^\P{C}\n]/u', '', $m);
    $m = (string)preg_replace("/\n{3,}/", "\n\n", trim($m));
    $n = mb_strlen($m, 'UTF-8');
    if ($n < ILETISIM_ENAZ) return ['Mesajınızı yazın.', $m];
    if ($n > ILETISIM_ENCOK) return ['Mesaj en fazla ' . ILETISIM_ENCOK . ' karakter olabilir.', $m];
    return ['', $m];
}

// Üyenin yazışmasına ileti ekler. $kim: 'u' (üye kendi yazışmasına) ya da 'y' (yönetici o üyeye yanıt).
// Döner: true | 'sik' | 'bekleyen' | 'gunluk' | 'yok'
function iletisim_ekle($uye_id, $kim, $metin) {
    return iletisim_dosya(true, function (&$d) use ($uye_id, $kim, $metin) {
        $k = $d['konular'][$uye_id] ?? null;
        if ($kim === 'y' && !$k) return 'yok';
        if (!$k) $k = ['uye' => $uye_id, 't' => time(), 'son' => 0, 'ileti' => [], 'u_oku' => true, 'y_oku' => true];
        if ($kim === 'u') {
            $simdi = time(); $bekleyen = 0; $gun = 0; $son = 0;
            foreach ($k['ileti'] as $i) {
                if ($i['k'] === 'y') { $bekleyen = 0; continue; }
                $bekleyen++;
                if ($i['t'] > $simdi - 86400) $gun++;
                $son = max($son, $i['t']);
            }
            if ($simdi - $son < ILETISIM_ARALIK_SN) return 'sik';
            if ($bekleyen >= ILETISIM_BEKLEYEN_ENCOK) return 'bekleyen';
            if ($gun >= ILETISIM_GUNLUK_ENCOK) return 'gunluk';
        }
        $k['ileti'][] = ['k' => $kim, 't' => time(), 'm' => $metin];
        if (count($k['ileti']) > ILETISIM_YAZISMA_ENCOK) $k['ileti'] = array_slice($k['ileti'], -ILETISIM_YAZISMA_ENCOK);
        $k['son'] = time();
        if ($kim === 'u') { $k['y_oku'] = false; $k['u_oku'] = true; }
        else { $k['u_oku'] = false; $k['y_oku'] = true; }
        $d['konular'][$uye_id] = $k;
        $GLOBALS['iletisim_son'] = [$uye_id, $kim, $metin];
        return true;
    });
}

// Yeni ileti bildirimi için kanca. Şimdilik bir şey göndermez (e-posta bildirimi kararlaştırılmadı).
// iletisim.php ve gelen.php başarılı kayıttan sonra çağırır: $kim 'u' ise yöneticiye, 'y' ise üyeye gidecek ileti demektir.
function iletisim_bildir($uye_id, $kim, $metin) { }

function iletisim_konu($uye_id) { return iletisim_dosya(false, function ($d) use ($uye_id) { return $d['konular'][$uye_id] ?? null; }); }
// Yönetici listesi: en son hareket eden üstte
function iletisim_konulari() {
    return iletisim_dosya(false, function ($d) { $l = array_values($d['konular']); usort($l, function ($a, $b) { return $b['son'] <=> $a['son']; }); return $l; });
}
function iletisim_yonetici_okunmamis() {
    return iletisim_dosya(false, function ($d) { $n = 0; foreach ($d['konular'] as $k) if (empty($k['y_oku'])) $n++; return $n; });
}
function iletisim_uye_okunmamis($uye_id) {
    $k = iletisim_konu($uye_id);
    return $k && empty($k['u_oku']);
}
// $taraf: 'u' ya da 'y'; ilgili tarafın okundu bilgisini günceller. $okundu false ise okunmadı yapar (yalnızca yönetici).
function iletisim_oku($uye_id, $taraf, $okundu = true) {
    iletisim_dosya(true, function (&$d) use ($uye_id, $taraf, $okundu) {
        if (!isset($d['konular'][$uye_id])) return;
        $d['konular'][$uye_id][$taraf . '_oku'] = $okundu;
    });
}
function iletisim_hepsi_okundu() {
    iletisim_dosya(true, function (&$d) { foreach ($d['konular'] as $id => $k) $d['konular'][$id]['y_oku'] = true; });
}
function iletisim_sil($uye_id) {
    iletisim_dosya(true, function (&$d) use ($uye_id) { unset($d['konular'][$uye_id]); });
}
// Üye silinirse (ya da yönetici kaldırırsa) yazışması da gider; üyeye ait hesap silme akışı için ayrı kanca gerekmez, iletisim_sil yeterli.

// Yazışmayı balonlar halinde gösterir
function iletisim_goster(array $k, $uye_adi, $yonetici_gorunumu) {
    $h = '';
    foreach ($k['ileti'] as $i) {
        $benim = $i['k'] === ($yonetici_gorunumu ? 'y' : 'u');
        $kim = $i['k'] === 'y' ? 'Site yöneticisi' : ($yonetici_gorunumu ? $uye_adi : 'Siz');
        $h .= '<div class="ileti ' . ($benim ? 'benim' : 'karsi') . '"><p class="sub">' . e($kim) . ' · ' . e(date('d.m.Y H:i', (int)$i['t'])) . '</p><p>' . nl2br(e($i['m'])) . '</p></div>';
    }
    return $h;
}
