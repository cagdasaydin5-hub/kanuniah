<?php
// Puantaj, Rotasyon, Eğitim ASM, Hesap Yetkileri ve Oryantasyon Hafta-Hafta birim testleri.
// Yalnızca sentetik test verileri içerir; kişisel veri bulunmaz.
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;

$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
require $egitim . '/puantaj-motor.php';
require $egitim . '/puantaj-belge.php';
require $egitim . '/oryantasyon.php';

function assert_true($cond, $msg) {
    if (!$cond) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

// 1) Yetki ve ilk girişte şifre değiştirme testleri
$fakeHash = password_hash('gecici1234', PASSWORD_DEFAULT);
$s1 = ek_kayit_norm($fakeHash, 'basasistan', 'sercan');
assert_true($s1['yetki'] === 'basasistan' && $s1['ilk'] === true, 'Eski yönetici kaydı başasistan ve ilk=true olmalı');

$s2 = ek_kayit_norm($fakeHash, 'asistan', 'sercan.deneme');
assert_true($s2['yetki'] === 'basasistan' && $s2['ilk'] === true, 'Sercan adı taşıyan eski kayıt başasistan sayılmalı');

$k1 = ek_kayit_norm(['hash' => $fakeHash, 'yetki' => 'puantaj', 'isim' => 'Test Puantaj', 'ilk' => false], 'asistan', 'test.puantaj');
assert_true($k1['yetki'] === 'puantaj' && $k1['ilk'] === false, 'Şifre değişiminden sonra ilk=false olmalı');

// 2) Rotasyon izin uzaması ve sabit nokta hesabı
$d = pt_bos_veri();
$kAsm = pt_kisi_bul_veya_ekle($d, 'Test Asm Asistan', '10000000001');
$kBol = pt_kisi_bul_veya_ekle($d, 'Test Bolum Asistan', '10000000002');
$kRot = pt_kisi_bul_veya_ekle($d, 'Test Rotasyon Asistan', '10000000003');
$kDon = pt_kisi_bul_veya_ekle($d, 'Test Donen Asistan', '10000000004');

// Asıl Eğitim ASM görevlendirmesi + ay içi 5 günlük vekalet
$d['asm_atama'][] = [
    'id' => 'a1', 'birim' => 'ORTAHİSAR 15', 'tur' => 'asil',
    'kisi_id' => $kAsm, 'ad_soyad' => '', 'tc' => '', 'bas' => '2026-10-01', 'bitis' => '',
];
$d['asm_atama'][] = [
    'id' => 'a2', 'birim' => 'ORTAHİSAR 15', 'tur' => 'vekalet',
    'kisi_id' => $kBol, 'ad_soyad' => '', 'tc' => '', 'bas' => '2026-10-05', 'bitis' => '2026-10-09',
];

// Test Asm Asistan'ın 5 günlük vekalet izni -> Ekim ASM günü 31 - 1.5 - 5 = 24.5 gün
$d['izinler'][] = [
    'id' => 'i1', 'kisi_id' => $kAsm, 'kod' => 'Y.İ',
    'bas' => '2026-10-05', 'bitis' => '2026-10-09', 'aciklama' => 'Test izin', 'durum' => 'onayli',
];

// Test Rotasyon Asistan: 01.10-31.10 Acil + 10-14.10 arası 5 gün izin + uzama günlerinde (02-03.11) 2 gün izin -> sabit nokta 07.11
$d['rotasyonlar'][] = [
    'id' => 'r1', 'kisi_id' => $kRot, 'bolum' => 'acil',
    'bas' => '2026-10-01', 'plan_bitis' => '2026-10-31', 'elle_bitis' => '', 'not' => '',
];
$d['izinler'][] = [
    'id' => 'i2', 'kisi_id' => $kRot, 'kod' => 'R',
    'bas' => '2026-10-10', 'bitis' => '2026-10-14', 'aciklama' => '', 'durum' => 'onayli',
];
$d['izinler'][] = [
    'id' => 'i3', 'kisi_id' => $kRot, 'kod' => 'E.İ',
    'bas' => '2026-11-02', 'bitis' => '2026-11-03', 'aciklama' => '', 'durum' => 'onayli',
];

// Test Dönen Asistan: 01.10-14.10 arası rotasyonda, 15.10'da bölüme döner
$d['rotasyonlar'][] = [
    'id' => 'r2', 'kisi_id' => $kDon, 'bolum' => 'cocuk',
    'bas' => '2026-10-01', 'plan_bitis' => '2026-10-14', 'elle_bitis' => '', 'not' => '',
];

$ef = pt_rotasyon_efektif($d['rotasyonlar'][0], [$d['izinler'][1], $d['izinler'][2]]);
assert_true($ef['uzama_gun'] === 7 && $ef['bitis'] === '2026-11-07', 'Sabit nokta izin uzaması 7 gün (07.11.2026) olmalı');

// 3) Ekim 2026 (yarım gün 28 Ekim + tatil 29 Ekim) puantaj, rotasyon ve Eğitim ASM hesabı
$hOct = pt_ay_hesapla($d, '2026-10');
assert_true($hOct['gereken_saat'] == 164, 'Ekim gereken saat 164 olmalı');
assert_true(count($hOct['bolum']) === 3, 'Ekim Bölüm Puantajında 3 kişi olmalı (tam rotasyondaki hariç)');
assert_true(count($hOct['rotasyon']) === 2, 'Ekim Rotasyon listesinde 2 kişi olmalı');
assert_true(count($hOct['asm']) === 2, 'Ekim Eğitim ASM listesinde 2 satır (asıl + vekalet) olmalı');

$byAd = [];
foreach ($hOct['bolum'] as $bs) $byAd[$bs['kisi']['id']] = $bs;

// Test Asm Asistan: 20.5 iş günü - 5 iş günü Y.İ = 15.5 gün * 8 = 124 saat
assert_true($byAd[$kAsm]['gun_0817'] == 15.5 && $byAd[$kAsm]['toplam_saat'] == 124, 'Asıl ASM asistanı 15.5 gün (124 saat) çalışmalı');
assert_true($byAd[$kAsm]['gunler'][28] === '08 12', '28 Ekim hücresi 08 12 olmalı');

// Test Bölüm Asistan: 5 gün 08 17 vekalet + 15.5 gün 0816 = 20.5 gün = 164 saat
assert_true($byAd[$kBol]['gun_0817'] == 5.0 && $byAd[$kBol]['gun_0816'] == 15.5 && $byAd[$kBol]['toplam_saat'] == 164, 'Vekalet eden asistan 5 gün 08 17 + 15.5 gün 0816 = 164 saat olmalı');

// Test Dönen Asistan: 15-30 Ekim arası 10.5 iş günü * 8 = 84 saat
assert_true($byAd[$kDon]['gun_0816'] == 10.5 && $byAd[$kDon]['toplam_saat'] == 84, 'Ay ortası rotasyondan dönen 10.5 gün (84 saat) olmalı');

// ASM günleri: asıl 31 - 1.5 - 5 = 24.5; vekalet 05-09.10 = 5 gün
assert_true($hOct['asm'][0]['gun'] == 24.5 && $hOct['asm'][1]['gun'] == 5.0, 'Eğitim ASM günleri (24.5 ve 5) doğru hesaplanmalı');

// 4) 28/29/30/31 günlük aylarda tüm 4 belge çıktısını ZIP ve XML olarak doğrula
function check_zip_xml($bytes, $beklenenParcalar, $ad) {
    $tmp = tempnam(sys_get_temp_dir(), 'pt_');
    file_put_contents($tmp, $bytes);
    $z = new ZipArchive();
    assert_true($z->open($tmp) === true, "$ad ZIP açılamadı");
    foreach ($beklenenParcalar as $parca) {
        $ic = $z->getFromName($parca);
        assert_true($ic !== false && simplexml_load_string($ic) !== false, "$ad -> $parca geçersiz XML");
    }
    $z->close();
    @unlink($tmp);
}

foreach (['2026-10', '2026-09', '2027-02', '2028-02'] as $ym) {
    $h = pt_ay_hesapla($d, $ym);
    check_zip_xml(pb_bolum_puantaj_xlsx($h), ['[Content_Types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml'], "bolum_$ym.xlsx");
    check_zip_xml(pb_rotasyon_docx($h, $d['imzalar']), ['[Content_Types].xml', 'word/document.xml'], "rotasyon_$ym.docx");
    check_zip_xml(pb_rotasyon_xlsx($h, $d['imzalar']), ['[Content_Types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml'], "rotasyon_$ym.xlsx");
    check_zip_xml(pb_asm_xlsx($h, $d['imzalar']), ['[Content_Types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'], "asm_$ym.xlsx");
}

// 5) Oryantasyon hafta hafta görünüm ve Excel testi
$hh = hafta_hafta('2026-10-05', 'EOA');
assert_true(count($hh) === 4, 'Oryantasyon hafta_hafta 4 hafta döndürmeli');
assert_true($hh[0][0] === 'E' && $hh[1][0] === 'E' && $hh[2][0] === 'O' && $hh[3][0] === 'A', 'Evde Sağlık 2 hafta, Obezite ve Aşı 1er hafta olmalı');
$orPlan = planla([['id' => 'o1', 'ad' => 'Test Oryantasyon', 'resmi' => '2026-10-05', 'bas' => '2026-10-05', 'sira' => 'oto']]);
$orHaftalar = haftalik_ozet($orPlan, '2026-10-12');
$orXlsx = or_excel_uret($orPlan, $orHaftalar, '2026-10-12');
check_zip_xml($orXlsx, ['[Content_Types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'], 'oryantasyon.xlsx');
assert_true(strpos($orXlsx, '1. Hafta') !== false && strpos($orXlsx, '4. Hafta') !== false, 'Oryantasyon Excel 1.-4. Hafta sütunlarını içermeli');

// 6) Çakışmasız kullanıcı adı önerme kuralları (sentetik)
$isimTest = [
    'Elif Gökçe Örnek',
    'Elif Ay',
    'Elif Ban',
    'Barış Örnek',
    'Elif Ay Üçüncü',
];
$onerTest = kullanici_adlari_oner($isimTest, ['Elif Deneme', 'Elif Ay'], ['sercan' => '']);
assert_true($onerTest[0] === 'elifgokce', '2 isimli çakışan ad ilk iki ismi birleştirmeli (elifgokce)');
assert_true($onerTest[1] === 'elifay', 'Tek isimli çakışan ad soyad eklemeli (elifay)');
assert_true($onerTest[2] === 'elifban', 'Tek isimli çakışan ad soyad eklemeli (elifban)');
assert_true($onerTest[3] === 'baris', 'Tekil isim yalnızca ilk adı almalı (baris)');
assert_true($onerTest[4] === 'elifayucuncu', '3 kelimeli ek çakışmada 3. kelime eklenmeli (elifayucuncu)');

// 7) Asistan profil formu (sentetik veri): doğrudan geçerlilik, kilitli kayıtlar, denetim kaydı, telefon gizliliği
assert_true(pt_telefon_norm('+90 532 123 45 67') === '05321234567' && pt_telefon_norm('532 123 45 67') === '05321234567', 'Telefon 05XXXXXXXXX biçimine çevrilmeli');
assert_true(pt_telefon_norm('0212 123 45 67') === '' && pt_telefon_norm('12345') === '', 'Cep olmayan / kısa numara reddedilmeli');
$pd = pt_bos_veri();
$pA = pt_kisi_bul_veya_ekle($pd, 'Profil Deneme Bir');
$pB = pt_kisi_bul_veya_ekle($pd, 'Profil Deneme Iki');
// İkinci kişi için puantaj sorumlusu zaten Acil rotasyonu ve başlangıç girmiş: bunlara dokunulmamalı
foreach ($pd['asistanlar'] as &$pa) if ($pa['id'] === $pB) $pa['baslangic'] = '2025-03-01';
unset($pa);
$pd['rotasyonlar'][] = ['id' => 'rk', 'kisi_id' => $pB, 'bolum' => 'acil', 'bas' => '2025-05-01', 'plan_bitis' => '2025-05-31', 'elle_bitis' => '', 'not' => ''];
$pForm = ['baslangic' => '2025-03-01', 'tamam' => ['ic_hastaliklari' => '1', 'acil' => '1'],
          'bas' => ['ic_hastaliklari' => '2025-06-01', 'acil' => '2026-01-01'], 'bit' => ['ic_hastaliklari' => '2025-09-30', 'acil' => '2026-01-31'],
          'nerede' => 'rotasyon', 'nerede_rot' => 'cocuk', 'r_bas' => '2026-11-15', 'r_bit' => '2027-03-14', 'asm_birim' => 'ORTAHİSAR 15', 'telefon' => '0532 123 45 67', 'tc' => '10000000146'];
assert_true(pt_profil_uygula($pd, $pA, $pForm, 'deneme1') === null, 'Geçerli profil formu kabul edilmeli');
assert_true(count(array_filter($pd['rotasyonlar'], fn($r) => $r['kisi_id'] === $pA && ($r['kaynak'] ?? '') === 'profil')) === 2, 'İşaretlenen 2 rotasyon puantaj kaydına yazılmalı');
$prof = array_values(array_filter($pd['rotasyonlar'], fn($r) => $r['kisi_id'] === $pA && $r['bolum'] === 'ic_hastaliklari'))[0];
assert_true($prof['kaynak'] === 'profil' && $prof['bas'] === '2025-06-01' && $prof['plan_bitis'] === '2025-09-30', 'Rotasyon kaydı profil kaynaklı ve girilen aralıkta olmalı');
$ka = array_values(array_filter($pd['asistanlar'], fn($a) => $a['id'] === $pA))[0];
assert_true($ka['baslangic'] === '2025-03-01' && pt_profil_dolu($ka) && $ka['profil']['telefon'] === '05321234567', 'Başlangıç ve profil asistan kaydına yazılmalı');
$logMetin = json_encode($pd['profil_log'], JSON_UNESCAPED_UNICODE);
assert_true(count($pd['profil_log']) >= 5 && strpos($logMetin, '05321234567') === false && strpos($logMetin, '532 123') === false, 'Değişiklikler kayda alınmalı, telefon numarası kayda yazılmamalı');
assert_true($ka['tc'] === '10000000146' && strpos($logMetin, '10000000146') === false, 'TC asistan kaydına yazılmalı, kayda (log) yazılmamalı');
// TC eklenmeden önce doldurulmuş profil "dolu" sayılmaz: bir kez TC sorulur
assert_true(!pt_profil_dolu(['profil' => ['tarih' => 1, 'telefon' => '05321234567']]), 'TC girilmemiş eski profil yeniden istenmeli');
// Aynı form ikinci kez: değişiklik yok → yeni rotasyon/kayıt satırı eklenmemeli
$logSayi = count($pd['profil_log']); $rotSayi = count($pd['rotasyonlar']);
pt_profil_uygula($pd, $pA, $pForm, 'deneme1');
assert_true($rotSayi === count($pd['rotasyonlar']) && $logSayi === count($pd['profil_log']), 'Değişmeyen form tekrar kaydedilince çoğalma/kayıt olmamalı');
// Düzenleme: rotasyon tarihi değişir, işaret kalkınca profil kaynaklı kayıt kaldırılır
$pForm['bit']['ic_hastaliklari'] = '2025-10-15'; unset($pForm['tamam']['acil']);
pt_profil_uygula($pd, $pA, $pForm, 'deneme1');
$kalan = array_values(array_filter($pd['rotasyonlar'], fn($r) => $r['kisi_id'] === $pA && ($r['kaynak'] ?? '') === 'profil'));
assert_true(count($kalan) === 1 && $kalan[0]['plan_bitis'] === '2025-10-15', 'Düzenleme tarihi güncellemeli, işareti kalkan rotasyon kaldırılmalı');
// Kilitli: puantaj sorumlusunun kaydı ve başlangıcı ezilmez
$pForm2 = $pForm; $pForm2['baslangic'] = '2020-01-01'; $pForm2['tamam'] = ['acil' => '1']; $pForm2['bas'] = ['acil' => '2024-01-01']; $pForm2['bit'] = ['acil' => '2024-01-31'];
assert_true(pt_profil_uygula($pd, $pB, $pForm2, 'deneme2') === null, 'Kilitli alanlar yok sayılıp form kabul edilmeli');
$kb = array_values(array_filter($pd['asistanlar'], fn($a) => $a['id'] === $pB))[0];
$rb = array_values(array_filter($pd['rotasyonlar'], fn($r) => $r['kisi_id'] === $pB && ($r['kaynak'] ?? '') !== 'beyan'));
assert_true($kb['baslangic'] === '2025-03-01' && count($rb) === 1 && $rb[0]['id'] === 'rk' && $rb[0]['bas'] === '2025-05-01', 'Puantaj sorumlusunun başlangıç ve rotasyon kaydı değişmemeli');
// Hatalı form: kayıt değişmez
$once = json_encode($pd);
foreach ([['telefon' => '123'], ['nerede' => ''], ['nerede' => 'asm', 'asm_birim' => ''], ['nerede' => 'rotasyon', 'nerede_rot' => ''],
          ['tamam' => ['deri' => '1'], 'bas' => ['deri' => '2025-01-01'], 'bit' => ['deri' => '2024-01-01']], ['asm_birim' => 'YOK 1'], ['tc' => ''], ['tc' => '12345678901'], ['tc' => '1000000014']] as $bozuk) {
    assert_true(is_string(pt_profil_uygula($pd, $pA, $bozuk + $pForm, 'deneme1')), 'Hatalı profil formu reddedilmeli');
    assert_true(json_encode($pd) === $once, 'Reddedilen form hiçbir şeyi değiştirmemeli');
}

// T.C. kimlik no algoritması
foreach (['10000000146', '11111111110', '12345678950'] as $iyi) assert_true(pt_tc_gecerli($iyi), "Geçerli TC: $iyi");
foreach (['10000000145', '10000000156', '00000000000', '1234567890', '123456789012', '1000000014a', '', '01234567890'] as $kotu) assert_true(!pt_tc_gecerli($kotu), "Geçersiz TC: $kotu");
assert_true(pt_tc_norm('100 000 001 46') === '10000000146', 'TC biçimlendirmesi temizlenir');

// İlk 4 ay rotasyon sorulmaz; yer klinik sayılır
assert_true(pt_rotasyon_oncesi('2026-11-15', '2026-12-31') && !pt_rotasyon_oncesi('2026-08-31', '2026-12-31') && !pt_rotasyon_oncesi('', '2026-12-31'), 'İlk 4 ay sınırı');
echo "Tüm PHP puantaj, rotasyon, yetki ve oryantasyon testleri geçti.\n";

// ---- Aylık "neredesiniz" + rotasyon beyanı ----
$bd = pt_bos_veri();
$b1 = pt_kisi_bul_veya_ekle($bd, 'Beyan Deneme Bir');
$b2 = pt_kisi_bul_veya_ekle($bd, 'Beyan Deneme Iki');
$b3 = pt_kisi_bul_veya_ekle($bd, 'Beyan Deneme Uc');
$ara = function ($id) use (&$bd) { foreach ($bd['asistanlar'] as $x) if ($x['id'] === $id) return $x; };
$bugun = '2026-12-01'; // ay başı
// Kayıt yok -> sorulur
assert_true(pt_ay_sorusu_gerekli($bd, $ara($b1), $bugun) === true, 'Kaydı olmayan asistana sorulmalı');
// 4 ay dahiliye, kesin, ay sonundan sonra bitiyor -> sorulmaz
assert_true(pt_ay_beyan_uygula($bd, $b1, ['nerede' => 'rotasyon', 'nerede_rot' => 'ic_hastaliklari', 'r_bas' => '2026-11-15', 'r_bit' => '2027-03-14'], 'x') === null, 'Kesin rotasyon beyanı kabul edilmeli');
$bd['asistanlar'][0]['ay_beyan'] = '2026-11'; // geçen ay cevaplanmış gibi
assert_true(pt_ay_sorusu_gerekli($bd, $ara($b1), $bugun) === false, 'Bitişi kesin ve ay sonundan sonra olan rotasyon: sorulmamalı');
// Bu ay içinde bitiyor -> sorulur
pt_ay_beyan_uygula($bd, $b2, ['nerede' => 'rotasyon', 'nerede_rot' => 'acil', 'r_bas' => '2026-11-10', 'r_bit' => '2026-12-20'], 'x');
foreach ($bd['asistanlar'] as &$q) if ($q['id'] === $b2) $q['ay_beyan'] = '2026-11';
unset($q);
assert_true(pt_ay_sorusu_gerekli($bd, $ara($b2), $bugun) === true, 'Bu ay biten rotasyon: sorulmalı');
// Gelecek ay biten -> sorulmaz
foreach ($bd['rotasyonlar'] as &$q) if ($q['kisi_id'] === $b2) $q['plan_bitis'] = '2027-01-05';
unset($q);
assert_true(pt_ay_sorusu_gerekli($bd, $ara($b2), $bugun) === false, 'Gelecek ay biten rotasyon: sorulmamalı');
// Belirsiz -> sorulur, plan_bitis boş değil
pt_ay_beyan_uygula($bd, $b3, ['nerede' => 'rotasyon', 'nerede_rot' => 'cocuk', 'r_bas' => '2026-10-01', 'r_belirsiz' => '1'], 'x');
foreach ($bd['asistanlar'] as &$q) if ($q['id'] === $b3) $q['ay_beyan'] = '2026-11';
unset($q);
assert_true(pt_ay_sorusu_gerekli($bd, $ara($b3), $bugun) === true, 'Bitişi belirsiz rotasyon: sorulmalı');
$bk = null; foreach ($bd['rotasyonlar'] as $q) if ($q['kisi_id'] === $b3) $bk = $q;
assert_true($bk && $bk['plan_bitis'] !== '' && !empty($bk['bitis_belirsiz']) && $bk['kaynak'] === 'beyan', 'Belirsiz beyanda plan_bitis boş olmamalı');
// Bu ay cevaplanmış -> sorulmaz
pt_ay_beyan_uygula($bd, $b3, ['nerede' => 'klinik'], 'x');
assert_true(pt_ay_sorusu_gerekli($bd, $ara($b3), date('Y-m-d')) === false, 'Bu ay cevaplayana tekrar sorulmamalı');
// Aynı rotasyonu tekrar beyan: çoğalmamalı
$n0 = count($bd['rotasyonlar']);
pt_ay_beyan_uygula($bd, $b1, ['nerede' => 'rotasyon', 'nerede_rot' => 'ic_hastaliklari', 'r_bas' => '2026-11-15', 'r_bit' => '2027-03-20'], 'x');
assert_true(count($bd['rotasyonlar']) === $n0, 'Aynı rotasyon beyanı güncellenmeli, çoğaltılmamalı');
// Doğrulama
assert_true(pt_nerede_dogrula(['nerede' => 'rotasyon', 'nerede_rot' => 'acil', 'r_bas' => '2026-11-10'])[0] !== null, 'Rotasyonda bitiş ya da belirsiz şart');
assert_true(pt_nerede_dogrula(['nerede' => 'rotasyon', 'nerede_rot' => 'acil', 'r_bas' => '2026-11-10', 'r_bit' => '2026-11-01'])[0] !== null, 'Bitiş başlangıçtan önce olamaz');
