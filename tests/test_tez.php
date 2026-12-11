<?php
// Tez takibi birim testleri (egitim/tez-motor.php). Yalnızca sentetik veri; kişisel veri yok.
// Çalıştırma: php tests/test_tez.php
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$tmp = sys_get_temp_dir() . '/kah-tez-test-' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
define('TZ_CFG', $tmp . '/httez.php');
define('TZ_DEPO', $tmp . '/depo');

$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
require $egitim . '/puantaj-motor.php';
require $egitim . '/tez-motor.php';

function assert_true($cond, $msg) {
    if (!$cond) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); }
}
function assert_eq($a, $b, $msg) {
    if ($a !== $b) { fwrite(STDERR, "FAIL: $msg\n  beklenen: " . var_export($b, true) . "\n  gelen:    " . var_export($a, true) . "\n"); exit(1); }
}
function durum($h, $k) { return $h['adimlar'][$k]['durum'] ?? null; }

// ---- Tarih yardımcıları ----
assert_eq(tz_ay_ekle('2026-08-31', 6), '2027-02-28', 'Ay sonu sığmazsa ayın son gününe çekilmeli');
assert_eq(tz_ay_ekle('2027-08-31', 6), '2028-02-29', 'Artık yıl şubat');
assert_eq(tz_ay_ekle('2028-02-29', -3), '2027-11-29', 'Geriye ay ekleme');
assert_eq(tz_egitim_bitis('2025-03-01'), '2028-02-29', '36 aylık eğitim bitişi son gündür');
assert_eq(tz_egitim_bitis('2024-10-15'), '2027-10-14', 'Eğitim bitişi başlangıç gününden 1 gün önce');
assert_eq(tz_egitim_bitis(''), '', 'Başlangıç yoksa bitiş yok');
assert_eq(tz_gun_kala('2026-12-09', '2026-12-19'), 10, 'Gün farkı pozitif');
assert_eq(tz_gun_kala('2026-12-09', '2026-12-01'), -8, 'Gün farkı negatif');
assert_true(tz_tarih_ok('2026-02-28') && !tz_tarih_ok('2026-02-30') && !tz_tarih_ok('26-02-28') && !tz_tarih_ok('2014-12-31'), 'Tarih doğrulama');

// ---- Konu ve danışman: eğitim süresinin ilk yarısı ----
// Başlangıç 2025-03-01: yarı bitiş 2026-08-31 (18 ay)
$bas = '2025-03-01';
$h = tz_hesapla($bas, tz_bos(), '2026-12-09');
assert_eq($h['yari'], '2026-08-31', 'İlk yarı bitişi 18. ayın sonu');
assert_eq(durum($h, 'konu'), 'gecti', 'Yarı geçtiği halde konu/danışman yoksa gecikti');
assert_true(tz_ozet_seviye($h) === 'gecti', 'Özet seviye gecikti');
$h = tz_hesapla($bas, tz_bos(), '2026-06-15');
assert_eq(durum($h, 'konu'), 'yaklasiyor', 'Yarıya 90 günden az varken uyarı');
$h = tz_hesapla($bas, tz_bos(), '2025-09-01');
assert_eq(durum($h, 'konu'), 'bekliyor', 'Erken dönemde uyarı yok');
$t = tz_bos(); $t['konu'] = 'Örnek konu'; $t['danismanlar'] = ['hoca1'];
assert_eq(durum(tz_hesapla($bas, $t, '2026-12-09'), 'konu'), 'tamam', 'Konu ve danışman girilince tamam');
$t['danismanlar'] = [];
assert_eq(durum(tz_hesapla($bas, $t, '2026-12-09'), 'konu'), 'gecti', 'Yalnız konu yetmez; danışman da gerekir');

// ---- Başlangıç tarihi yoksa ----
$h = tz_hesapla('', tz_bos(), '2026-12-09');
assert_eq(durum($h, 'konu'), 'yok', 'Başlangıç yoksa konu adımı hesaplanamaz');
assert_eq(durum($h, 'teslim'), 'yok', 'Başlangıç yoksa teslim hesaplanamaz');
assert_eq($h['uyarilar'], [], 'Hesaplanamayan adımlar uyarı üretmez');

// ---- Danışman izlemi: üç ayda bir ----
$t = tz_bos(); $t['konu'] = 'K'; $t['danismanlar'] = ['hoca1']; $t['atanma'] = '2026-06-10';
$h = tz_hesapla($bas, $t, '2026-12-09');            // sonraki 10.09.2026 → 90 gün geçti
assert_eq($h['sonraki_izlem'], '2026-09-10', 'İlk izlem atanmadan 3 ay sonra');
assert_eq(durum($h, 'izlem'), 'gecti', 'İzlem gecikti');
$t['izlemler'][] = ['id' => 'a', 'tarih' => '2026-10-01', 'not' => 'x', 'kim' => 'hoca1', 'z' => 1];
$h = tz_hesapla($bas, $t, '2026-12-09');            // sonraki 01.01.2027 → 23 gün
assert_eq($h['sonraki_izlem'], '2027-01-01', 'Son izlemden 3 ay sonrası');
assert_eq(durum($h, 'izlem'), 'bekliyor', 'İzlem zamanı var');
$h = tz_hesapla($bas, $t, '2026-12-25');            // 7 gün kaldı
assert_eq(durum($h, 'izlem'), 'yaklasiyor', 'İzlem 14 günden az kala uyarı');
$t2 = $t; $t2['atanma'] = '';  $t2['izlemler'] = [];
assert_eq(durum(tz_hesapla($bas, $t2, '2026-12-09'), 'izlem'), 'bekliyor', 'Atanma tarihi yoksa izlem başlamaz');
$t3 = tz_bos();
assert_eq(durum(tz_hesapla($bas, $t3, '2026-12-09'), 'izlem'), 'bekliyor', 'Danışman yoksa izlem başlamaz');
// Başlangıç yokken izlem yine hesaplanır
assert_eq(durum(tz_hesapla('', $t, '2026-12-09'), 'izlem'), 'bekliyor', 'Başlangıçsız izlem hesabı');

// ---- Teslim: eğitim bitiminden en geç 3 ay önce ----
$h = tz_hesapla($bas, tz_bos(), '2026-12-09');
assert_eq($h['son_teslim'], '2027-11-29', 'Son teslim = eğitim bitişi − 3 ay');
assert_eq(durum($h, 'teslim'), 'bekliyor', 'Teslime çok var');
assert_eq(durum(tz_hesapla($bas, tz_bos(), '2027-10-15'), 'teslim'), 'yaklasiyor', '60 günden az kala uyarı');
assert_eq(durum(tz_hesapla($bas, tz_bos(), '2027-12-05'), 'teslim'), 'gecti', 'Son tarih geçince gecikti');
$t = tz_bos(); $t['plan_teslim'] = '2028-01-15';
assert_true(strpos(tz_hesapla($bas, $t, '2026-12-09')['adimlar']['teslim']['metin'], 'Planlanan teslim tarihi son tarihten sonra') !== false, 'Plan son tarihi aşıyorsa uyarı metni');
$t = tz_bos(); $t['teslim'] = '2027-11-01';
$h = tz_hesapla($bas, $t, '2027-12-05');
assert_eq(durum($h, 'teslim'), 'tamam', 'Zamanında teslim tamam');
assert_true(!in_array('teslim', array_column($h['uyarilar'], 'kod'), true), 'Zamanında teslimde teslim uyarısı yok');
$t['teslim'] = '2027-12-10';
$h = tz_hesapla($bas, $t, '2027-12-20');
assert_eq(durum($h, 'teslim'), 'gecti', 'Geç teslim işaretlenir');
assert_true(!in_array('teslim', array_column($h['uyarilar'], 'kod'), true), 'Teslim edilmiş tez için artık uyarı listesinde değil');
assert_eq(durum(tz_hesapla($bas, $t, '2027-12-20'), 'izlem'), 'tamam', 'Teslimden sonra izlem gerekmez');

// ---- Jüri: teslimden itibaren 1 ay ----
$t = tz_bos(); $t['teslim'] = '2027-10-31';
$h = tz_hesapla($bas, $t, '2027-11-05');
assert_eq($h['juri_son'], '2027-11-30', 'Jüri son tarihi teslimden 1 ay sonra');
assert_eq(durum($h, 'juri'), 'bekliyor', 'Jüri süresi içinde');
assert_eq(durum(tz_hesapla($bas, $t, '2027-11-25'), 'juri'), 'yaklasiyor', 'Jüri bitimine 7 günden az');
assert_eq(durum(tz_hesapla($bas, $t, '2027-12-02'), 'juri'), 'gecti', 'Jüri süresi doldu');
$t['sonuc'] = 'kabul';
assert_eq(durum(tz_hesapla($bas, $t, '2027-12-02'), 'juri'), 'tamam', 'Sonuç girilince jüri adımı tamam');
assert_true(!isset(tz_hesapla($bas, $t, '2027-12-02')['adimlar']['duzeltme']), 'Kabulde düzeltme sayacı yok');
assert_eq(durum(tz_hesapla($bas, tz_bos(), '2027-12-02'), 'juri'), 'bekliyor', 'Teslim yoksa jüri adımı beklemede');

// ---- Düzeltme: 6 ay ek süre ----
$t = tz_bos(); $t['teslim'] = '2027-10-31'; $t['sonuc'] = 'duzeltme'; $t['sonuc_tarihi'] = '2027-11-20';
$h = tz_hesapla($bas, $t, '2027-12-01');
assert_eq($h['duzeltme_son'], '2028-05-20', 'Düzeltme sonuç tarihinden 6 ay sonra');
assert_eq(durum($h, 'duzeltme'), 'bekliyor', 'Düzeltme süresi işliyor');
assert_eq(durum(tz_hesapla($bas, $t, '2028-05-01'), 'duzeltme'), 'yaklasiyor', 'Düzeltme bitimine 30 günden az');
assert_eq(durum(tz_hesapla($bas, $t, '2028-06-01'), 'duzeltme'), 'gecti', 'Düzeltme süresi doldu');
$t['duzeltme_son'] = '2028-07-01';
assert_eq(tz_hesapla($bas, $t, '2028-06-01')['duzeltme_son'], '2028-07-01', 'Elle girilen düzeltme son tarihi önceliklidir');
$t['duzeltme_teslim'] = '2028-02-01';
assert_eq(durum(tz_hesapla($bas, $t, '2028-06-01'), 'duzeltme'), 'tamam', 'Düzeltilmiş tez teslim edilince tamam');
$t = tz_bos(); $t['sonuc'] = 'duzeltme';
assert_eq(durum(tz_hesapla($bas, $t, '2027-12-01'), 'duzeltme'), 'bekliyor', 'Sonuç tarihi yoksa düzeltme sayacı başlamaz');

// ---- Form doğrulama ----
[$o, $e] = tz_alanlari_dogrula(['konu' => "  Konu  \n", 'atanma' => '2026-03-01', 'sonuc' => 'kabul', 'etik_karar_no' => '2026/12']);
assert_eq($e, '', 'Geçerli alanlar hata vermez');
assert_eq($o['konu'], "Konu", 'Metin kırpılır');
[, $e] = tz_alanlari_dogrula(['atanma' => '2026-13-01']);
assert_true($e !== '', 'Geçersiz tarih reddedilir');
[, $e] = tz_alanlari_dogrula(['sonuc' => 'belki']);
assert_true($e !== '', 'Geçersiz sonuç reddedilir');
[, $e] = tz_alanlari_dogrula(['konu' => str_repeat('a', 301)]);
assert_true($e !== '', 'Çok uzun konu reddedilir');
[$o, $e] = tz_alanlari_dogrula(['atanma' => '']);
assert_true($e === '' && $o['atanma'] === '', 'Boş tarih alanı temizler');
[$o] = tz_alanlari_dogrula(['hacker' => 'x', 'danismanlar' => 'x']);
assert_eq($o, [], 'Bilinmeyen alanlar (danışman dahil) form üzerinden yazılamaz');

// ---- Erişim: yalnız asistan, danışmanı ve admin ----
$t = tz_bos(); $t['danismanlar'] = ['hoca1'];
$admin = ['rol' => 'admin', 'kullanici' => 'yonetici', 'asistan_id' => ''];
$hocaD = ['rol' => 'hoca', 'kullanici' => 'Hoca1', 'asistan_id' => ''];      // büyük/küçük harf duyarsız
$hocaY = ['rol' => 'hoca', 'kullanici' => 'hoca2', 'asistan_id' => ''];
$asiBen = ['rol' => 'asistan', 'kullanici' => 'ali', 'asistan_id' => 'A1'];
$asiOb = ['rol' => 'asistan', 'kullanici' => 'veli', 'asistan_id' => 'A2'];
assert_true(tz_erisim($admin, $t, 'A1'), 'Admin görür');
assert_true(tz_erisim($hocaD, $t, 'A1'), 'Danışman hoca görür');
assert_true(!tz_erisim($hocaY, $t, 'A1'), 'Danışmanı olmayan hoca göremez');
assert_true(tz_erisim($asiBen, $t, 'A1'), 'Asistan kendi tezini görür');
assert_true(!tz_erisim($asiOb, $t, 'A1'), 'Başka asistan göremez');
assert_true(!tz_erisim(null, $t, 'A1'), 'Kimliksiz erişemez');
assert_true(!tz_erisim(['rol' => 'basasistan', 'kullanici' => 'b', 'asistan_id' => ''], $t, 'A1'), 'Başasistan rolü tanınmaz');
assert_true(!tz_erisim(['rol' => 'asistan', 'kullanici' => 'x', 'asistan_id' => ''], $t, ''), 'Boş asistan kimliği eşleşmez');

// Oturumdan kim: asistan, başasistan ve puantaj sorumlusu (kendi kaydıyla) görür; ortak hesap göremez
$pd = pt_bos_veri();
$kid = pt_kisi_bul_veya_ekle($pd, 'Test Tez Asistan', '10000000099');
$pd['asistanlar'][0]['kullanici'] = 'testtez';
function oturum_kur($yetki, $kul, $ek = true, $isim = '') { $_SESSION = ['ok' => 1, 'rol' => in_array($yetki, ['admin', 'basasistan', 'hoca'], true) ? 'yonetici' : 'asistan', 'yetki' => $yetki, 'kullanici' => $kul, 'ek' => $ek, 'isim' => $isim, 'ilk' => false]; }
oturum_kur('asistan', 'testtez');
$k = tz_kim($pd);
assert_true($k && $k['rol'] === 'asistan' && $k['asistan_id'] === $kid, 'Bireysel asistan kendi puantaj kaydıyla eşleşir');
oturum_kur('asistan', 'baskasi', true, 'Baska Kisi');
assert_true(tz_kim($pd) === null, 'Puantajla eşleşmeyen asistan tez sayfası alamaz');
oturum_kur('asistan', 'ortak', false);
assert_true(tz_kim($pd) === null, 'Ortak hesap tez göremez');
// Başasistan ve puantaj sorumlusu asistan sayılır: kendi puantaj kaydıyla eşleşirse kendi tezlerini görür, eşleşmezse null.
$pd['asistanlar'][] = ['id' => 'B1', 'ad' => 'Test Basasistan', 'kullanici' => 'bas', 'baslangic' => '2025-03-01'];
$pd['asistanlar'][] = ['id' => 'P1', 'ad' => 'Test Puantajci', 'kullanici' => 'pt', 'baslangic' => '2025-03-01'];
oturum_kur('basasistan', 'bas'); $k = tz_kim($pd);
assert_true($k && $k['rol'] === 'asistan' && $k['asistan_id'] === 'B1', 'Başasistan kendi kaydıyla eşleşip asistan gibi tez görür');
assert_true(tz_erisim($k, tz_bos(), 'B1') && !tz_erisim($k, tz_bos(), $kid), 'Başasistan yalnız kendi tezine erişir');
oturum_kur('puantaj', 'pt'); $k = tz_kim($pd);
assert_true($k && $k['rol'] === 'asistan' && $k['asistan_id'] === 'P1', 'Puantaj sorumlusu kendi kaydıyla eşleşip asistan gibi tez görür');
oturum_kur('basasistan', 'eslesmeyen'); assert_true(tz_kim($pd) === null, 'Puantajla eşleşmeyen başasistan tez göremez');
oturum_kur('puantaj', 'eslesmeyen'); assert_true(tz_kim($pd) === null, 'Puantajla eşleşmeyen puantaj sorumlusu tez göremez');
oturum_kur('basasistan', 'bas', false); assert_true(tz_kim($pd) === null, 'Ek hesap olmayan oturum asistan sayılmaz');
// asistan_sayilir(): tek karar noktası
foreach ([['asistan', true, true], ['basasistan', true, true], ['puantaj', true, true], ['hoca', true, false], ['admin', false, false], ['ortak', false, false], ['asistan', false, false]] as [$y, $ek, $bek]) {
    oturum_kur($y, 'x', $ek);
    assert_eq(asistan_sayilir(), $bek, "asistan_sayilir() $y ek=" . var_export($ek, true));
}
$_SESSION = [];
assert_true(!asistan_sayilir(), 'Oturumsuz asistan sayılmaz');
// İlk giriş profil formu (profil_gerekli): asistan, başasistan ve puantaj için; admin, hoca ve ortak hesap için değil.
foreach (['asistan' => true, 'basasistan' => true, 'puantaj' => true, 'hoca' => false] as $y => $beklenen) {
    oturum_kur($y, 'eslesmeyen', true, 'Profil Deneme');
    assert_eq(profil_gerekli(), $beklenen, "profil_gerekli() $y");
}
oturum_kur('admin', 'yonetici', false, 'Profil Deneme'); assert_true(!profil_gerekli(), 'Admin profil formuna yönlenmez');
oturum_kur('ortak', 'ortak', false, 'Profil Deneme'); assert_true(!profil_gerekli(), 'Ortak hesap profil formuna yönlenmez');
$_SESSION = [];
oturum_kur('hoca', 'hoca1'); assert_eq(tz_kim($pd)['rol'], 'hoca', 'Hoca rolü');
oturum_kur('admin', 'yonetici', false); assert_eq(tz_kim($pd)['rol'], 'admin', 'Admin rolü');
$_SESSION = [];

// ---- Danışman seçimi ----
$hocalar = ['hoca1' => 'Hoca Bir', 'hoca2' => 'Hoca İki', 'hoca3' => 'Hoca Üç', 'hoca4' => 'Hoca Dört'];
$t = tz_bos();
assert_eq(tz_danisman_kaydet($t, ['HOCA1', 'hoca2'], $asiBen, $hocalar), '', 'Asistan ilk seçimi yapabilir');
assert_eq($t['danismanlar'], ['hoca1', 'hoca2'], 'Hesap adları kayıtlı yazımla saklanır');
assert_true(tz_danisman_kaydet($t, ['hoca3'], $asiBen, $hocalar) !== '', 'Asistan sonradan değiştiremez');
assert_eq($t['danismanlar'], ['hoca1', 'hoca2'], 'Reddedilen değişiklik uygulanmaz');
assert_true(tz_danisman_kaydet($t, ['hoca3'], $hocaD, $hocalar) !== '', 'Hoca danışmanı değiştiremez');
assert_eq(tz_danisman_kaydet($t, ['hoca3'], $admin, $hocalar), '', 'Admin değiştirebilir');
assert_eq($t['danismanlar'], ['hoca3'], 'Admin değişikliği uygulanır');
assert_true(tz_danisman_kaydet($t, ['hoca1', 'hoca2', 'hoca3', 'hoca4'], $admin, $hocalar) !== '', 'En çok 3 danışman');
assert_true(tz_danisman_kaydet($t, ['sahte'], $admin, $hocalar) !== '', 'Hoca hesabı olmayan seçilemez');
$t = tz_bos();
assert_true(tz_danisman_kaydet($t, ['hoca1'], $hocaD, $hocalar) !== '', 'Hoca kendini danışman atayamaz');
assert_eq(count($t['log']), 0, 'Reddedilen değişiklik günlüğe girmez');
$t = tz_bos(); tz_danisman_kaydet($t, ['hoca1'], $asiBen, $hocalar);
assert_eq($t['log'][0]['alan'], 'danışman', 'Danışman değişikliği günlüğe yazılır');

// ---- İzlem ve notlar ----
$t = tz_bos(); $t['danismanlar'] = ['hoca1'];
assert_eq(tz_izlem_ekle($t, $hocaD, '2026-11-01', 'İyi gidiyor'), '', 'Danışman izlem ekler');
assert_true(tz_izlem_ekle($t, $hocaY, '2026-11-02', 'x') !== '', 'Başka hoca izlem ekleyemez');
assert_true(tz_izlem_ekle($t, $asiBen, '2026-11-02', 'x') !== '', 'Asistan izlem ekleyemez');
assert_true(tz_izlem_ekle($t, $hocaD, date('Y-m-d', strtotime('+3 days')), 'x') !== '', 'İleri tarihli izlem reddedilir');
assert_true(tz_izlem_ekle($t, $hocaD, 'dün', 'x') !== '', 'Geçersiz tarih reddedilir');
assert_eq(tz_izlem_ekle($t, $admin, '2026-09-01', ''), '', 'Admin izlem ekleyebilir; not boş olabilir');
assert_eq($t['izlemler'][0]['tarih'], '2026-09-01', 'İzlemler tarihe göre sıralanır');
$izId = $t['izlemler'][1]['id'];
assert_true(tz_izlem_sil($t, $hocaY, $izId) !== '', 'Başkasının izlemi silinemez');
assert_eq(tz_izlem_sil($t, $hocaD, $izId), '', 'Giren kişi izlemi silebilir');
assert_eq(count($t['izlemler']), 1, 'İzlem silindi');
assert_eq(tz_not_ekle($t, $asiBen, "Merhaba\r\nnot"), '', 'Asistan not yazabilir');
assert_true(tz_not_ekle($t, $asiBen, '   ') !== '', 'Boş not reddedilir');
assert_true(tz_not_sil($t, $hocaD, $t['notlar'][0]['id']) !== '', 'Başkasının notu silinemez');
assert_eq(tz_not_sil($t, $admin, $t['notlar'][0]['id']), '', 'Admin not silebilir');

// ---- Kayıt ve değişiklik günlüğü ----
$t = tz_bos();
tz_alanlari_uygula($t, ['konu' => 'A', 'atanma' => '2026-03-01'], $asiBen);
tz_alanlari_uygula($t, ['konu' => 'A', 'atanma' => '2026-04-01'], $hocaD);
assert_eq(count($t['log']), 3, 'Yalnızca değişen alanlar günlüğe yazılır');
assert_eq($t['log'][2]['eski'] . '>' . $t['log'][2]['yeni'], '2026-03-01>2026-04-01', 'Günlük eski/yeni değeri tutar');

// ---- Sonuç: yalnız danışman ve admin ----
$t = tz_bos(); $t['danismanlar'] = ['hoca1'];
assert_true(tz_alanlari_uygula($t, ['sonuc' => 'kabul'], $asiBen) !== '', 'Asistan sonuç giremez');
assert_true(tz_alanlari_uygula($t, ['sonuc_tarihi' => '2027-01-01'], $asiBen) !== '', 'Asistan sonuç tarihi giremez');
assert_true(tz_alanlari_uygula($t, ['konu' => 'K', 'sonuc' => 'ret'], $asiBen) !== '' && $t['konu'] === '' && $t['sonuc'] === '', 'Reddedilen kayıtta hiçbir alan uygulanmaz');
assert_eq(tz_alanlari_uygula($t, ['konu' => 'K', 'sonuc' => ''], $asiBen), '', 'Asistan sonucu değiştirmeden diğer alanları kaydeder');
assert_eq(tz_alanlari_uygula($t, ['sonuc' => 'duzeltme', 'sonuc_tarihi' => '2027-01-01'], $hocaD), '', 'Danışman sonuç girer');
assert_eq($t['sonuc'], 'duzeltme', 'Danışmanın sonucu uygulanır');
assert_true(tz_alanlari_uygula($t, ['sonuc' => 'kabul'], $asiBen) !== '' && $t['sonuc'] === 'duzeltme', 'Asistan girilmiş sonucu değiştiremez');
assert_eq(tz_alanlari_uygula($t, ['sonuc' => 'kabul'], $admin), '', 'Admin sonuç girer');

// ---- Depolama: JSON kilitli dosya; puantaj dosyasına dokunulmaz ----
assert_true(!is_file(PUANTAJ_CFG), 'Test ortamında puantaj dosyası yok (yazılmamalı)');
tz_yaz(function (&$d) { $t = tz_tez($d, 'A1'); $t['konu'] = 'Kalıcı konu'; $d['tezler']['A1'] = $t; });
assert_true(strpos(file_get_contents(TZ_CFG), "<?php exit; ?>\n") === 0, 'Veri dosyası PHP çıkış korumalı');
assert_eq(tz_tez(($dd = tz_oku()), 'A1')['konu'], 'Kalıcı konu', 'Yazılan veri okunur');
assert_eq(tz_tez($dd, 'YOK')['konu'], '', 'Kaydı olmayan asistan için boş tez');
assert_true(!is_file(PUANTAJ_CFG), 'Tez yazımı puantaj dosyasını oluşturmadı');

// ---- Dosyalar ----
function sahte_dosya($ad, $icerik) { global $tmp; $p = $tmp . '/yuk-' . bin2hex(random_bytes(3)); file_put_contents($p, $icerik); return ['name' => $ad, 'tmp_name' => $p, 'size' => strlen($icerik), 'error' => UPLOAD_ERR_OK, 'type' => 'x']; }
$tasi = function ($k, $h) { return copy($k, $h); };
$t = tz_bos(); $t['danismanlar'] = ['hoca1'];
assert_eq(tz_dosya_ekle($t, $asiBen, 'taslak', sahte_dosya('Tez taslağı v1.pdf', "%PDF-1.4\n%x"), $tasi), '', 'PDF yüklenir');
$x = $t['dosyalar'][0];
assert_true(preg_match('/^[a-f0-9]{32}$/', $x['id']) === 1, 'Diskteki ad rastgele ve uzantısız');
assert_true(is_file(tz_dosya_yolu($x['id'])) && dirname(tz_dosya_yolu($x['id'])) === rtrim(TZ_DEPO, '/'), 'Dosya depoda saklanır');
assert_true(strpos(file_get_contents(TZ_DEPO . '/.htaccess'), 'Require all denied') !== false, 'Depo web erişimine kapalı');
assert_eq($x['ad'], 'Tez taslağı v1.pdf', 'Görünen ad korunur');
assert_true(tz_dosya_ekle($t, $asiBen, 'taslak', sahte_dosya('x.exe', 'MZ...'), $tasi) !== '', 'Çalıştırılabilir dosya reddedilir');
assert_true(tz_dosya_ekle($t, $asiBen, 'taslak', sahte_dosya('x.php', '<?php echo 1;'), $tasi) !== '', 'PHP reddedilir');
assert_true(tz_dosya_ekle($t, $asiBen, 'taslak', sahte_dosya('x.pdf', '<?php echo 1;'), $tasi) !== '', 'İçeriği uzantısına uymayan dosya reddedilir');
assert_true(tz_dosya_ekle($t, $asiBen, 'taslak', sahte_dosya('x.docx', 'PK'), $tasi) !== '' , 'Kısa/bozuk zip imzası reddedilir');
assert_eq(tz_dosya_ekle($t, $asiBen, 'veri', sahte_dosya('veri.csv', "a;b\n1;2\n"), $tasi), '', 'CSV yüklenir');
assert_true(tz_dosya_ekle($t, $asiBen, 'veri', sahte_dosya('ikili.csv', "a\0b"), $tasi) !== '', 'İkili içerikli csv reddedilir');
assert_eq(tz_dosya_ekle($t, $hocaD, 'diger', sahte_dosya('a.docx', "PK\x03\x04rest"), $tasi), '', 'Danışman da dosya yükler');
assert_true(tz_dosya_ekle($t, $asiBen, 'bilinmeyen', sahte_dosya('b.pdf', '%PDF-1'), $tasi) !== '', 'Geçersiz tür reddedilir');
$buyuk = sahte_dosya('b.pdf', '%PDF-1'); $buyuk['size'] = TZ_DOSYA_MAX + 1;
assert_true(tz_dosya_ekle($t, $asiBen, 'taslak', $buyuk, $tasi) !== '', 'Boyut sınırı aşılınca reddedilir');
assert_true(tz_dosya_ekle($t, $asiBen, 'taslak', ['error' => UPLOAD_ERR_NO_FILE], $tasi) !== '', 'Dosya seçilmediyse hata');
assert_true(tz_dosya_ekle($t, $asiBen, 'taslak', ['error' => UPLOAD_ERR_INI_SIZE], $tasi) !== '', 'PHP boyut sınırı hatası bildirilir');
assert_eq(tz_dosya_adi('../../etc/passwd.pdf'), 'passwd.pdf', 'Yol bileşenleri atılır');
assert_eq(tz_dosya_adi('a<b>"c".pdf'), 'a_b_c_.pdf', 'Tehlikeli karakterler değiştirilir');
assert_eq(tz_dosya_yolu('../../ortak'), null, 'Yol gezintisi engellenir');
assert_eq(tz_dosya_yolu(str_repeat('a', 31)), null, 'Biçimi bozuk kimlik reddedilir');
// Adet sınırı
$dolu = tz_bos();
for ($i = 0; $i < TZ_DOSYA_ADET; $i++) $dolu['dosyalar'][] = ['id' => str_repeat('0', 32), 'ad' => 'x', 'tur' => 'diger', 'boyut' => 1, 'kim' => 'a', 'rol' => 'asistan', 'z' => 1];
assert_true(tz_dosya_ekle($dolu, $asiBen, 'diger', sahte_dosya('y.pdf', '%PDF-1'), $tasi) !== '', 'Dosya adedi sınırı');
// Silme yetkisi
$pdfId = $t['dosyalar'][0]['id']; $docxId = $t['dosyalar'][2]['id'];
assert_true(tz_dosya_sil($t, $hocaD, $pdfId) !== '', 'Başkasının dosyasını danışman silemez');
assert_true(is_file(tz_dosya_yolu($pdfId)), 'Reddedilen silme dosyayı bırakır');
assert_eq(tz_dosya_sil($t, $asiBen, $pdfId), '', 'Yükleyen kendi dosyasını siler');
assert_true(!is_file(TZ_DEPO . '/' . $pdfId), 'Silinen dosya diskten kalkar');
assert_eq(tz_dosya_sil($t, $admin, $docxId), '', 'Admin dosya silebilir');
assert_true(tz_dosya_bul($t, $docxId) === null, 'Kayıt kalkar');
// Depodaki dosyalar için web erişimi: dizinde dışarıdan açılabilir ad olmamalı
foreach (scandir(TZ_DEPO) as $f) assert_true($f === '.' || $f === '..' || $f === '.htaccess' || $f === 'index.html' || preg_match('/^[a-f0-9]{32}$/', $f), "Depoda beklenmeyen dosya: $f");

// ---- Kurum kuralları: sabit metin konmamış (yer tutucu) ----
foreach (TZ_KURAL_METINLERI as $k => $m) assert_true($m === '', "TZ_KURAL_METINLERI[$k] boş olmalı (kurum kuralları sonradan eklenecek)");
assert_eq(array_keys(TZ_KURAL_BASLIKLARI), array_keys(TZ_KURAL_METINLERI), 'Her kural başlığına yer ayrılmış');

// Temizlik
function rm_rf($p) { if (is_dir($p)) { foreach (scandir($p) as $f) if ($f !== '.' && $f !== '..') rm_rf("$p/$f"); rmdir($p); } else @unlink($p); }
rm_rf($tmp);
echo "Tez takibi testleri geçti.\n";
