<?php
// Tez takibi: veri, erişim kuralı, süre hesabı ve dosya saklama.
// Yalnızca tez.php ve tez-indir.php tarafından kullanılır (.htaccess ile doğrudan erişime kapalı).
//
// Veri: TZ_CFG (.httez.php; sunucuda, depoda yok, 0600). Puantaj ve hesap dosyalarına YAZILMAZ; puantaj yalnızca
// okunur (asistanın başlangıç tarihi). Kayıtlar puantajdaki asistan kimliğine (id) bağlanır.
// Dosyalar: TZ_DEPO (varsayılan egitim/tezdepo/; "Require all denied" + rastgele adlar). Mümkünse KAH_TEZ_DEPO ortam
// değişkeniyle web kökü dışındaki bir klasör gösterilmelidir. İndirme yalnızca tez-indir.php üzerinden, yetki kontrolüyle.
//
// Kaynak: Tıpta ve Diş Hekimliğinde Uzmanlık Eğitimi Yönetmeliği Md. 17/2-d, 19, 20, 21 (hukuki yorum değildir; resmi metinle teyit edilmeli).
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'tez-motor.php') { http_response_code(403); exit; }

if (!defined('TZ_CFG')) define('TZ_CFG', __DIR__ . '/.httez.php');
if (!defined('TZ_DEPO')) define('TZ_DEPO', rtrim((string)(getenv('KAH_TEZ_DEPO') ?: (__DIR__ . '/tezdepo')), '/'));

const TZ_EGITIM_AY = 36;          // uzmanlık süresi (aile hekimliği: 36 ay; puantaj-motor.php'deki varsayımla aynı)
const TZ_IZLEM_AY = 3;            // Md. 17/2-d: danışman üç ayda bir değerlendirir
const TZ_TESLIM_ONCE_AY = 3;      // Md. 19/4: eğitim bitiminden en geç 3 ay önce teslim
const TZ_JURI_AY = 1;             // Md. 19/4-5: jüri en geç 1 ay içinde inceler
const TZ_DUZELTME_AY = 6;         // Md. 19/6: yetersiz bulunursa 6 ay ek süre
const TZ_KONU_YARI = 0.5;         // Md. 19/2: eğitim süresinin ilk yarısı içinde konu + danışman

// "Yaklaşıyor" uyarı eşikleri (gün)
const TZ_UYARI_KONU_GUN = 90;
const TZ_UYARI_IZLEM_GUN = 14;
const TZ_UYARI_TESLIM_GUN = 60;
const TZ_UYARI_JURI_GUN = 7;
const TZ_UYARI_DUZELTME_GUN = 30;

const TZ_MAX_DANISMAN = 3;
const TZ_DOSYA_MAX = 20 * 1048576;        // tek dosya
const TZ_DOSYA_ADET = 40;                 // tez başına dosya
const TZ_DOSYA_TOPLAM = 400 * 1048576;    // tez başına toplam
const TZ_LOG_SINIR = 300;

const TZ_SONUCLAR = ['' => 'Henüz sonuçlanmadı', 'kabul' => 'Kabul', 'duzeltme' => 'Düzeltme', 'ret' => 'Ret'];
const TZ_DOSYA_TURLERI = ['taslak' => 'Tez taslağı', 'etik' => 'Etik kurul belgesi', 'veri' => 'Veri seti', 'juri' => 'Jüri / savunma', 'diger' => 'Diğer'];
// Uzantı → [izinli, içerik denetimi]; içerik denetimi: 'pdf','zip','ole','jpg','png','metin'
const TZ_UZANTILAR = [
    'pdf' => 'pdf', 'doc' => 'ole', 'xls' => 'ole', 'ppt' => 'ole',
    'docx' => 'zip', 'xlsx' => 'zip', 'pptx' => 'zip', 'odt' => 'zip', 'ods' => 'zip', 'zip' => 'zip',
    'jpg' => 'jpg', 'jpeg' => 'jpg', 'png' => 'png', 'txt' => 'metin', 'csv' => 'metin',
];

// Etik kurul, yayın şartı ve yazım kuralları için SABİT METİN YOKTUR: yönetmelikte bunlar yer almaz.
// Trabzon Üniversitesi (ve bağlı olduğu kurumun) kuralları öğrenilince buraya yazılır; boş olan kutu sayfada "eklenecek" olarak görünür.
const TZ_KURAL_BASLIKLARI = ['etik' => 'Etik kurul başvurusu', 'yayin' => 'Yayın şartı', 'yazim' => 'Tez yazım kuralları'];
const TZ_KURAL_METINLERI = ['etik' => '', 'yayin' => '', 'yazim' => ''];

// ---- Tarih yardımcıları ----
function tz_tarih_ok($s, $ileri = true) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$s, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return false;
    return $s >= '2015-01-01' && $s <= date('Y-m-d', strtotime($ileri ? '+10 years' : '+1 day'));
}
// Gün sayısı korunur, ay sonuna sığmazsa ayın son gününe çekilir (31.08 + 6 ay → 28/29.02).
function tz_ay_ekle($ymd, $n) {
    $dt = DateTime::createFromFormat('!Y-m-d', (string)$ymd);
    if (!$dt) return '';
    $gun = (int)$dt->format('j');
    $dt->modify('first day of this month');
    $dt->modify(sprintf('%+d month', $n));
    $dt->setDate((int)$dt->format('Y'), (int)$dt->format('n'), min($gun, (int)$dt->format('t')));
    return $dt->format('Y-m-d');
}
// hedef − bugün (gün); geçmişse negatif
function tz_gun_kala($bugun, $hedef) {
    $a = new DateTime($bugun); $b = new DateTime($hedef);
    $f = (int)$a->diff($b)->days;
    return $a > $b ? -$f : $f;
}
function tz_tr($ymd) { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$ymd, $m) ? "{$m[3]}.{$m[2]}.{$m[1]}" : ''; }
function tz_gun_ekle($ymd, $n) { return date('Y-m-d', strtotime(sprintf('%s %+d day', $ymd, $n))); }
// Eğitim bitişi (son gün). pt_ay_ekle() başlangıçtan 1 gün öncesini verir: 01.03.2025 + 36 ay → 28/29.02.2028.
function tz_egitim_bitis($baslangic) {
    if (!tz_tarih_ok($baslangic)) return '';
    return tz_gun_ekle(tz_ay_ekle($baslangic, TZ_EGITIM_AY), -1);
}

// ---- Kayıt biçimi ----
function tz_bos() {
    return [
        'konu' => '', 'danismanlar' => [], 'atanma' => '',
        'etik_basvuru' => '', 'etik_onay' => '', 'etik_karar_no' => '',
        'plan_teslim' => '', 'teslim' => '',
        'juri' => '', 'savunma' => '', 'sonuc' => '', 'sonuc_tarihi' => '',
        'duzeltme_son' => '', 'duzeltme_teslim' => '',
        'izlemler' => [], 'notlar' => [], 'dosyalar' => [], 'log' => [],
    ];
}
function tz_norm($t) { return array_replace(tz_bos(), is_array($t) ? $t : []); }

const TZ_TARIH_ALANLARI = [
    'atanma' => 'Atanma tarihi', 'etik_basvuru' => 'Etik kurul başvuru tarihi', 'etik_onay' => 'Etik kurul onay tarihi',
    'plan_teslim' => 'Planlanan teslim tarihi', 'teslim' => 'Teslim tarihi', 'savunma' => 'Savunma tarihi',
    'sonuc_tarihi' => 'Sonuç tarihi', 'duzeltme_son' => 'Düzeltme son tarihi', 'duzeltme_teslim' => 'Düzeltilmiş tezin teslim tarihi',
];
const TZ_METIN_ALANLARI = ['konu' => ['Tez konusu', 300], 'etik_karar_no' => ['Etik kurul karar no', 60], 'juri' => ['Jüri', 1000]];

// Gönderilen form alanlarını doğrular. Dönüş: [temiz alanlar, hata metni|''].
function tz_alanlari_dogrula($g) {
    $out = [];
    foreach (TZ_TARIH_ALANLARI as $k => $ad) {
        if (!array_key_exists($k, $g)) continue;
        $v = trim((string)$g[$k]);
        if ($v !== '' && !tz_tarih_ok($v)) return [[], "$ad geçerli bir tarih değil (gün/ay/yıl)."];
        $out[$k] = $v;
    }
    foreach (TZ_METIN_ALANLARI as $k => [$ad, $sinir]) {
        if (!array_key_exists($k, $g)) continue;
        $v = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', (string)$g[$k])));
        if (mb_strlen($v) > $sinir) return [[], "$ad en çok $sinir karakter olabilir."];
        $out[$k] = $v;
    }
    if (array_key_exists('sonuc', $g)) {
        $v = (string)$g['sonuc'];
        if (!array_key_exists($v, TZ_SONUCLAR)) return [[], 'Sonuç değeri geçersiz.'];
        $out['sonuc'] = $v;
    }
    return [$out, ''];
}

// ---- Depolama (JSON, kilitli) ----
function tz_dosya($yaz, $cb) {
    $h = @fopen(TZ_CFG, $yaz ? 'c+' : 'r');
    if (!$h) { $bos = ['tezler' => []]; return $cb($bos); }
    flock($h, $yaz ? LOCK_EX : LOCK_SH);
    $s = (string)stream_get_contents($h);
    $i = strpos($s, "\n");
    $okunan = $i === false ? [] : (json_decode(substr($s, $i + 1), true) ?: []);
    $d = ['tezler' => (isset($okunan['tezler']) && is_array($okunan['tezler'])) ? $okunan['tezler'] : []];
    $once = json_encode($d, JSON_UNESCAPED_UNICODE);
    $sonuc = $cb($d);
    if ($yaz) {
        $sonra = json_encode($d, JSON_UNESCAPED_UNICODE);
        if ($sonra !== $once) {
            rewind($h); ftruncate($h, 0);
            fwrite($h, "<?php exit; ?>\n" . $sonra);
            fflush($h); @chmod(TZ_CFG, 0600);
        }
    }
    flock($h, LOCK_UN); fclose($h);
    return $sonuc;
}
function tz_oku() { return tz_dosya(false, function ($d) { return $d; }); }
function tz_yaz($cb) {
    // Dosya yoksa 'c+' ile oluşturulur
    if (!is_file(TZ_CFG)) { @file_put_contents(TZ_CFG, "<?php exit; ?>\n{}", LOCK_EX); @chmod(TZ_CFG, 0600); }
    return tz_dosya(true, $cb);
}
function tz_tez($d, $aid) { return tz_norm($d['tezler'][$aid] ?? null); }

function tz_log(&$t, $kim, $alan, $eski, $yeni) {
    $t['log'][] = ['z' => time(), 'kim' => (string)$kim, 'alan' => $alan, 'eski' => (string)$eski, 'yeni' => (string)$yeni];
    if (count($t['log']) > TZ_LOG_SINIR) $t['log'] = array_slice($t['log'], -TZ_LOG_SINIR);
}

// ---- Kim, neyi görür ----
// Hoca hesapları: [kullanıcı adı => görünen ad]
function tz_hoca_hesaplari() {
    $o = [];
    foreach (tum_ek_hesaplar() as $ad => $m) if ($m['yetki'] === 'hoca') $o[$ad] = $m['isim'] !== '' ? $m['isim'] : $ad;
    return $o;
}
// Oturumdaki kişi: admin | hoca | asistan (kendi asistan kaydıyla eşleşmiş bireysel asistan). Diğerleri null:
// başasistan, puantaj sorumlusu ve ortak hesap tez bilgisini göremez (kural: yalnız asistan ve danışmanı; yönetici hariç).
function tz_kim($pd = null) {
    $y = hesap_yetki();
    $kul = (string)($_SESSION['kullanici'] ?? '');
    if ($y === 'admin') return ['rol' => 'admin', 'kullanici' => $kul, 'asistan_id' => ''];
    if ($y === 'hoca') return ['rol' => 'hoca', 'kullanici' => $kul, 'asistan_id' => ''];
    if ($y === 'asistan' && !empty($_SESSION['ek'])) {
        $ben = pt_oturum_kisisi($pd ?? pt_oku());
        if ($ben) return ['rol' => 'asistan', 'kullanici' => $kul, 'asistan_id' => (string)$ben['id']];
    }
    return null;
}
function tz_danisman_mi($t, $kullanici) {
    foreach ($t['danismanlar'] as $d) if (strcasecmp((string)$d, (string)$kullanici) === 0) return true;
    return false;
}
// Bu kişi (kim) şu asistanın (aid) tezine erişebilir mi?
function tz_erisim($kim, $t, $aid) {
    if (!$kim) return false;
    if ($kim['rol'] === 'admin') return true;
    if ($kim['rol'] === 'asistan') return $kim['asistan_id'] !== '' && $kim['asistan_id'] === (string)$aid;
    if ($kim['rol'] === 'hoca') return tz_danisman_mi($t, $kim['kullanici']);
    return false;
}

// ---- Süre hesabı ----
// Durum kodları: tamam | gecti | yaklasiyor | bekliyor | yok (hesaplanamaz)
function tz_adim($kod, $durum, $metin, $tarih = '', $gun = null) {
    return ['kod' => $kod, 'durum' => $durum, 'metin' => $metin, 'tarih' => $tarih, 'gun' => $gun];
}
function tz_gun_metni($gun) {
    if ($gun === null) return '';
    if ($gun < 0) return (-$gun) . ' gün geçti';
    return $gun === 0 ? 'bugün' : $gun . ' gün kaldı';
}

// $baslangic: puantajdaki asistan başlangıç tarihi (YYYY-MM-DD ya da ''). Dönüş: tarihler + adım listesi + uyarılar.
function tz_hesapla($baslangic, $t, $bugun = null) {
    $bugun = $bugun ?: date('Y-m-d');
    $t = tz_norm($t);
    $r = ['baslangic' => '', 'egitim_bitis' => '', 'yari' => '', 'son_teslim' => '', 'sonraki_izlem' => '', 'juri_son' => '', 'duzeltme_son' => '',
          'adimlar' => [], 'uyarilar' => []];

    $konuTamam = $t['konu'] !== '' && count($t['danismanlar']) > 0;
    $teslimli = $t['teslim'] !== '';

    if (!tz_tarih_ok($baslangic)) {
        $yok = 'Puantajda başlangıç tarihi yok; süreler hesaplanamıyor. Asistan Profilim sayfasından girebilir.';
        foreach (['konu' => 'Konu ve danışman', 'teslim' => 'Teslim'] as $k => $ad) $r['adimlar'][$k] = tz_adim($k, 'yok', $yok);
        if ($t['sonuc'] === 'duzeltme') $r['adimlar']['duzeltme'] = tz_adim('duzeltme', 'yok', $yok);
        // Başlangıçtan bağımsız hesaplananlar aşağıda yine de çalışır (izlem, jüri, düzeltme)
    } else {
        $r['baslangic'] = $baslangic;
        $r['egitim_bitis'] = tz_egitim_bitis($baslangic);
        $r['yari'] = tz_gun_ekle(tz_ay_ekle($baslangic, (int)(TZ_EGITIM_AY * TZ_KONU_YARI)), -1);
        $r['son_teslim'] = tz_ay_ekle($r['egitim_bitis'], -TZ_TESLIM_ONCE_AY);

        // 1) Konu ve danışman: eğitim süresinin ilk yarısı bitmeden
        $g = tz_gun_kala($bugun, $r['yari']);
        if ($konuTamam) $a = tz_adim('konu', 'tamam', 'Konu ve danışman girildi.', $r['yari']);
        elseif ($g < 0) $a = tz_adim('konu', 'gecti', 'Konu ve danışman, eğitim süresinin ilk yarısı içinde belirlenmeliydi (' . tz_gun_metni($g) . ').', $r['yari'], $g);
        elseif ($g <= TZ_UYARI_KONU_GUN) $a = tz_adim('konu', 'yaklasiyor', 'Konu ve danışman henüz girilmedi (' . tz_gun_metni($g) . ').', $r['yari'], $g);
        else $a = tz_adim('konu', 'bekliyor', 'Konu ve danışman henüz girilmedi (' . tz_gun_metni($g) . ').', $r['yari'], $g);
        $r['adimlar']['konu'] = $a;

        // 3) Teslim: eğitim bitiminden en geç 3 ay önce
        $g = tz_gun_kala($bugun, $r['son_teslim']);
        $plan = ($t['plan_teslim'] !== '' && $t['plan_teslim'] > $r['son_teslim']) ? ' Planlanan teslim tarihi son tarihten sonra.' : '';
        if ($teslimli) {
            $fark = tz_gun_kala($r['son_teslim'], $t['teslim']);
            $a = $fark > 0 ? tz_adim('teslim', 'gecti', 'Tez son tarihten ' . $fark . ' gün sonra teslim edildi.', $t['teslim'])
                           : tz_adim('teslim', 'tamam', 'Tez zamanında teslim edildi.', $t['teslim']);
            if ($fark > 0) $a['gecmis_teslim'] = true;   // uyarı listesine girmez; bilgi
        }
        elseif ($g < 0) $a = tz_adim('teslim', 'gecti', 'Teslim son tarihi geçti (' . tz_gun_metni($g) . '). Danışman ve asistana yazılı uyarı yapılır (Md. 19/4).' . $plan, $r['son_teslim'], $g);
        elseif ($g <= TZ_UYARI_TESLIM_GUN) $a = tz_adim('teslim', 'yaklasiyor', 'Teslim son tarihi yaklaşıyor (' . tz_gun_metni($g) . ').' . $plan, $r['son_teslim'], $g);
        else $a = tz_adim('teslim', 'bekliyor', 'Teslim için ' . tz_gun_metni($g) . '.' . $plan, $r['son_teslim'], $g);
        $r['adimlar']['teslim'] = $a;
    }

    // 2) Danışman izlemi: üç ayda bir. Başlangıç: son izlem, yoksa atanma tarihi.
    $son = '';
    foreach ($t['izlemler'] as $iz) if (($iz['tarih'] ?? '') > $son) $son = $iz['tarih'];
    $ref = $son !== '' ? $son : $t['atanma'];
    {
        if ($teslimli) $a = tz_adim('izlem', 'tamam', 'Tez teslim edildi; izlem gerekmiyor.');
        elseif (count($t['danismanlar']) === 0) $a = tz_adim('izlem', 'bekliyor', 'Danışman girilince izlem takibi başlar.');
        elseif ($ref === '') $a = tz_adim('izlem', 'bekliyor', 'Atanma tarihi girilince izlem takibi başlar.');
        else {
            $r['sonraki_izlem'] = tz_ay_ekle($ref, TZ_IZLEM_AY);
            $g = tz_gun_kala($bugun, $r['sonraki_izlem']);
            if ($g < 0) $a = tz_adim('izlem', 'gecti', 'Danışman izlemi gecikti (' . tz_gun_metni($g) . ').', $r['sonraki_izlem'], $g);
            elseif ($g <= TZ_UYARI_IZLEM_GUN) $a = tz_adim('izlem', 'yaklasiyor', 'Danışman izlemi yaklaşıyor (' . tz_gun_metni($g) . ').', $r['sonraki_izlem'], $g);
            else $a = tz_adim('izlem', 'bekliyor', 'Sonraki izlem için ' . tz_gun_metni($g) . '.', $r['sonraki_izlem'], $g);
        }
        $r['adimlar']['izlem'] = $a;
    }

    // 4) Jüri incelemesi: teslimden itibaren 1 ay
    if (!$teslimli) $a = tz_adim('juri', 'bekliyor', 'Teslimden sonra başlar (jüri en geç 1 ay içinde inceler).');
    else {
        $r['juri_son'] = tz_ay_ekle($t['teslim'], TZ_JURI_AY);
        $g = tz_gun_kala($bugun, $r['juri_son']);
        if ($t['sonuc'] !== '') $a = tz_adim('juri', 'tamam', 'Jüri sonucu girildi.', $r['juri_son']);
        elseif ($g < 0) $a = tz_adim('juri', 'gecti', 'Jüri inceleme süresi doldu (' . tz_gun_metni($g) . ').', $r['juri_son'], $g);
        elseif ($g <= TZ_UYARI_JURI_GUN) $a = tz_adim('juri', 'yaklasiyor', 'Jüri inceleme süresi yaklaşıyor (' . tz_gun_metni($g) . ').', $r['juri_son'], $g);
        else $a = tz_adim('juri', 'bekliyor', 'Jüri incelemesi için ' . tz_gun_metni($g) . '.', $r['juri_son'], $g);
    }
    $r['adimlar']['juri'] = $a;

    // 5) Düzeltme: 6 ay ek süre sayacı (yalnız sonuç "düzeltme" ise)
    if ($t['sonuc'] === 'duzeltme') {
        $dson = $t['duzeltme_son'] !== '' ? $t['duzeltme_son'] : ($t['sonuc_tarihi'] !== '' ? tz_ay_ekle($t['sonuc_tarihi'], TZ_DUZELTME_AY) : '');
        $r['duzeltme_son'] = $dson;
        if ($t['duzeltme_teslim'] !== '') $a = tz_adim('duzeltme', 'tamam', 'Düzeltilmiş tez teslim edildi.', $t['duzeltme_teslim']);
        elseif ($dson === '') $a = tz_adim('duzeltme', 'bekliyor', 'Sonuç tarihini girin; 6 aylık ek süre ondan başlar.');
        else {
            $g = tz_gun_kala($bugun, $dson);
            if ($g < 0) $a = tz_adim('duzeltme', 'gecti', 'Düzeltme için verilen 6 aylık ek süre doldu (' . tz_gun_metni($g) . ').', $dson, $g);
            elseif ($g <= TZ_UYARI_DUZELTME_GUN) $a = tz_adim('duzeltme', 'yaklasiyor', 'Düzeltme süresi bitmek üzere (' . tz_gun_metni($g) . ').', $dson, $g);
            else $a = tz_adim('duzeltme', 'bekliyor', 'Düzeltme süresi: ' . tz_gun_metni($g) . '.', $dson, $g);
        }
        $r['adimlar']['duzeltme'] = $a;
    }

    foreach ($r['adimlar'] as $a) {
        if (($a['durum'] === 'gecti' && empty($a['gecmis_teslim'])) || $a['durum'] === 'yaklasiyor') $r['uyarilar'][] = $a;
    }
    return $r;
}

// En ağır uyarı: gecti > yaklasiyor > ''
function tz_ozet_seviye($hesap) {
    $s = '';
    foreach ($hesap['uyarilar'] as $u) { if ($u['durum'] === 'gecti') return 'gecti'; $s = 'yaklasiyor'; }
    return $s;
}

// ---- Danışman değişikliği ----
// Asistan yalnızca henüz danışman yokken seçebilir; sonradan değişiklik yalnız admin (Md. 19/3: değişiklik onay gerektirir).
function tz_danisman_kaydet(&$t, $secilen, $kim, $hocalar = null) {
    $hocalar = $hocalar ?? tz_hoca_hesaplari();
    $yeni = [];
    foreach (array_unique(array_map('strval', (array)$secilen)) as $s) {
        $bulundu = false;
        foreach ($hocalar as $ad => $_) if (strcasecmp((string)$ad, $s) === 0) { $bulundu = true; if (!in_array((string)$ad, $yeni, true)) $yeni[] = (string)$ad; }
        if (!$bulundu) return 'Seçilen hocalardan biri hoca hesapları arasında bulunamadı.';
    }
    if (count($yeni) > TZ_MAX_DANISMAN) return 'En çok ' . TZ_MAX_DANISMAN . ' danışman seçilebilir.';
    if ($kim['rol'] !== 'admin') {
        if ($kim['rol'] !== 'asistan') return 'Danışmanı yalnızca asistan (ilk seçim) ya da admin belirler.';
        if (count($t['danismanlar']) > 0) return 'Danışman değişikliğini yalnızca admin yapabilir.';
    }
    if ($yeni === $t['danismanlar']) return '';
    tz_log($t, $kim['kullanici'], 'danışman', implode(', ', $t['danismanlar']), implode(', ', $yeni));
    $t['danismanlar'] = $yeni;
    return '';
}

// Tez sonucu (kabul / düzeltme / ret) ve sonuç tarihi: yalnız danışman ve admin girer; asistan görür, değiştiremez.
const TZ_SONUC_ALANLARI = ['sonuc', 'sonuc_tarihi'];
function tz_sonuc_yetkisi($kim) { return in_array($kim['rol'] ?? '', ['hoca', 'admin'], true); }

// Alan güncellemesi. Değişen alanlar günlüğe yazılır. Hata metni ya da '' döner; hata varsa hiçbir alan uygulanmaz.
function tz_alanlari_uygula(&$t, $temiz, $kim) {
    if (!tz_sonuc_yetkisi($kim)) {
        foreach (TZ_SONUC_ALANLARI as $k) if (array_key_exists($k, $temiz) && $temiz[$k] !== $t[$k]) return 'Tez sonucunu yalnızca danışman ve admin girebilir.';
    }
    foreach ($temiz as $k => $v) {
        if ($t[$k] === $v) continue;
        tz_log($t, $kim['kullanici'], $k, $t[$k], $v);
        $t[$k] = $v;
    }
    return '';
}

// ---- İzlem ve notlar ----
function tz_id() { return bin2hex(random_bytes(6)); }

// İzlemi yalnızca o tezin danışmanı (ya da admin) ekler: tarih + kısa not.
function tz_izlem_ekle(&$t, $kim, $tarih, $not) {
    if ($kim['rol'] === 'hoca' ? !tz_danisman_mi($t, $kim['kullanici']) : $kim['rol'] !== 'admin') return 'İzlemi yalnızca danışman girebilir.';
    $tarih = trim((string)$tarih); $not = trim(str_replace("\r", '', (string)$not));
    if (!tz_tarih_ok($tarih, false)) return 'İzlem tarihini gün/ay/yıl olarak girin (ileri tarih olamaz).';
    if (mb_strlen($not) > 1000) return 'Not en çok 1000 karakter olabilir.';
    $t['izlemler'][] = ['id' => tz_id(), 'tarih' => $tarih, 'not' => $not, 'kim' => $kim['kullanici'], 'z' => time()];
    usort($t['izlemler'], function ($a, $b) { return strcmp($a['tarih'], $b['tarih']); });
    return '';
}
function tz_izlem_sil(&$t, $kim, $id) {
    foreach ($t['izlemler'] as $i => $iz) {
        if ($iz['id'] !== $id) continue;
        if ($kim['rol'] !== 'admin' && strcasecmp((string)$iz['kim'], $kim['kullanici']) !== 0) return 'İzlemi yalnızca giren kişi ya da admin silebilir.';
        array_splice($t['izlemler'], $i, 1);
        return '';
    }
    return 'İzlem bulunamadı.';
}
function tz_not_ekle(&$t, $kim, $metin) {
    $metin = trim(str_replace("\r", '', (string)$metin));
    if ($metin === '') return 'Not boş olamaz.';
    if (mb_strlen($metin) > 2000) return 'Not en çok 2000 karakter olabilir.';
    $t['notlar'][] = ['id' => tz_id(), 'metin' => $metin, 'kim' => $kim['kullanici'], 'rol' => $kim['rol'], 'z' => time()];
    return '';
}
function tz_not_sil(&$t, $kim, $id) {
    foreach ($t['notlar'] as $i => $n) {
        if ($n['id'] !== $id) continue;
        if ($kim['rol'] !== 'admin' && strcasecmp((string)$n['kim'], $kim['kullanici']) !== 0) return 'Notu yalnızca yazan kişi ya da admin silebilir.';
        array_splice($t['notlar'], $i, 1);
        return '';
    }
    return 'Not bulunamadı.';
}

// ---- Dosyalar ----
function tz_depo_hazirla() {
    if (!is_dir(TZ_DEPO) && !@mkdir(TZ_DEPO, 0700, true)) return false;
    $h = TZ_DEPO . '/.htaccess';
    if (!is_file($h)) @file_put_contents($h, "Require all denied\n");
    $i = TZ_DEPO . '/index.html';
    if (!is_file($i)) @file_put_contents($i, '');
    return is_writable(TZ_DEPO);
}
// Görünen dosya adı: yol ve denetim karakterleri atılır.
function tz_dosya_adi($ad) {
    $ad = son_ad(str_replace('\\', '/', (string)$ad));
    $ad = trim(preg_replace('/[^\p{L}\p{N} ._\-(),;]+/u', '_', $ad));
    $ad = ltrim($ad, '.');
    if (mb_strlen($ad) > 120) { $u = uzanti($ad); $ad = mb_substr($ad, 0, 110) . ($u !== '' ? '.' . $u : ''); }
    return $ad;
}
// İçerik, uzantıyla uyuşuyor mu? (ilk baytlara bakar; tam güvenlik denetimi değildir, dosya zaten yalnızca indirme olarak verilir)
function tz_icerik_uyar($yol, $tur) {
    $f = @fopen($yol, 'rb'); if (!$f) return false;
    $b = (string)fread($f, 4096); fclose($f);
    switch ($tur) {
        case 'pdf': return strncmp($b, '%PDF', 4) === 0;
        case 'zip': return strncmp($b, "PK\x03\x04", 4) === 0;
        case 'ole': return strncmp($b, "\xD0\xCF\x11\xE0", 4) === 0;
        case 'jpg': return strncmp($b, "\xFF\xD8\xFF", 3) === 0;
        case 'png': return strncmp($b, "\x89PNG", 4) === 0;
        case 'metin': return strpos($b, "\0") === false;
    }
    return false;
}
// $f: $_FILES girdisi. Dönüş: hata metni ya da ''.
function tz_dosya_dogrula($f, $t) {
    if (!is_array($f) || !isset($f['error'])) return 'Dosya seçilmedi.';
    if ($f['error'] === UPLOAD_ERR_NO_FILE) return 'Dosya seçilmedi.';
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) return 'Dosya çok büyük (en çok ' . boyut(TZ_DOSYA_MAX) . ').';
    if ($f['error'] !== UPLOAD_ERR_OK) return 'Dosya yüklenemedi (hata ' . (int)$f['error'] . ').';
    $boyut = (int)($f['size'] ?? 0);
    if ($boyut <= 0) return 'Dosya boş.';
    if ($boyut > TZ_DOSYA_MAX) return 'Dosya çok büyük (en çok ' . boyut(TZ_DOSYA_MAX) . ').';
    $ad = tz_dosya_adi($f['name'] ?? '');
    $u = uzanti($ad);
    if ($ad === '' || !isset(TZ_UZANTILAR[$u])) return 'Bu dosya türü kabul edilmiyor. İzinli: ' . implode(', ', array_keys(TZ_UZANTILAR)) . '.';
    if (!tz_icerik_uyar($f['tmp_name'] ?? '', TZ_UZANTILAR[$u])) return 'Dosya içeriği uzantısıyla uyuşmuyor.';
    if (count($t['dosyalar']) >= TZ_DOSYA_ADET) return 'Bu tez için en çok ' . TZ_DOSYA_ADET . ' dosya saklanabilir; birkaçını silin.';
    $top = $boyut; foreach ($t['dosyalar'] as $x) $top += (int)$x['boyut'];
    if ($top > TZ_DOSYA_TOPLAM) return 'Bu tez için toplam ' . boyut(TZ_DOSYA_TOPLAM) . ' sınırı aşılır.';
    return '';
}
// Doğrulanmış dosyayı depoya taşır ve kaydı ekler. $tasi: move_uploaded_file benzeri callable(kaynak, hedef).
function tz_dosya_ekle(&$t, $kim, $tur, $f, callable $tasi) {
    if (!isset(TZ_DOSYA_TURLERI[$tur])) return 'Dosya türünü seçin.';
    if ($h = tz_dosya_dogrula($f, $t)) return $h;
    if (!tz_depo_hazirla()) return 'Dosya deposu yazılabilir değil; yöneticiye bildirin.';
    $id = bin2hex(random_bytes(16));            // diskte tahmin edilemeyen, uzantısız ad
    if (!$tasi($f['tmp_name'], TZ_DEPO . '/' . $id)) return 'Dosya kaydedilemedi.';
    @chmod(TZ_DEPO . '/' . $id, 0600);
    $t['dosyalar'][] = ['id' => $id, 'ad' => tz_dosya_adi($f['name']), 'tur' => $tur, 'boyut' => (int)$f['size'], 'kim' => $kim['kullanici'], 'rol' => $kim['rol'], 'z' => time()];
    tz_log($t, $kim['kullanici'], 'dosya', '', tz_dosya_adi($f['name']));
    return '';
}
function tz_dosya_bul($t, $id) {
    foreach ($t['dosyalar'] as $x) if ($x['id'] === $id) return $x;
    return null;
}
function tz_dosya_yolu($id) { return preg_match('/^[a-f0-9]{32}$/', (string)$id) ? TZ_DEPO . '/' . $id : null; }
function tz_dosya_sil(&$t, $kim, $id) {
    foreach ($t['dosyalar'] as $i => $x) {
        if ($x['id'] !== $id) continue;
        if ($kim['rol'] !== 'admin' && strcasecmp((string)$x['kim'], $kim['kullanici']) !== 0) return 'Dosyayı yalnızca yükleyen kişi ya da admin silebilir.';
        if ($p = tz_dosya_yolu($id)) @unlink($p);
        array_splice($t['dosyalar'], $i, 1);
        tz_log($t, $kim['kullanici'], 'dosya silindi', $x['ad'], '');
        return '';
    }
    return 'Dosya bulunamadı.';
}
