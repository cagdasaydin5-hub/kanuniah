<?php
// Asistan listesi: yetki, satırlar, birim, Excel çıktısı ve erişim kaydı. Yalnızca sentetik veri.
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
require $egitim . '/puantaj-motor.php';
require $egitim . '/liste-motor.php';
require $egitim . '/calisma-oku.php';
function assert_true($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// Yetki: admin, başasistan, puantaj, hoca görür; asistan ve ortak görmez
function oturum($y, $ek = true) { $_SESSION = ['ok' => 1, 'rol' => in_array($y, ['admin', 'basasistan', 'hoca'], true) ? 'yonetici' : 'asistan', 'yetki' => $y, 'kullanici' => 'u', 'ek' => $ek, 'ilk' => false]; }
foreach (['admin' => true, 'basasistan' => true, 'puantaj' => true, 'hoca' => true, 'asistan' => false] as $y => $bek) { oturum($y); assert_true(asistan_listesi_yetkisi() === $bek, "Liste yetkisi: $y"); }
oturum('ortak', false); assert_true(!asistan_listesi_yetkisi(), 'Ortak hesap listeyi göremez');
// Bireysel asistan hesabı listeyi görür (TC ve Excel olmadan); ortak hesap yine göremez
oturum('asistan'); assert_true(asistan_listesi_gorur() && !asistan_listesi_yetkisi(), 'Asistan listeyi görür ama tam yetkili değildir');
oturum('ortak', false); assert_true(!asistan_listesi_gorur(), 'Ortak hesap listeyi göremez (gorur)');
$sayfa = file_get_contents(dirname(__DIR__) . '/egitim/asistan-listesi.php');
assert_true(strpos($sayfa, 'unset($s[1], $s[3])') !== false && strpos($sayfa, "isset(\$_GET['indir']) && \$tam") !== false, 'Asistan görünümünde TC sunucuda atılır ve Excel kapalı');
$_SESSION = []; assert_true(!asistan_listesi_yetkisi(), 'Oturumsuz görmez');

$d = pt_bos_veri();
$a = pt_kisi_bul_veya_ekle($d, 'Ayşe Deneme');
$b = pt_kisi_bul_veya_ekle($d, 'Burak Deneme');
$c = pt_kisi_bul_veya_ekle($d, 'Ceren Ayrılmış');
foreach ($d['asistanlar'] as &$k) {
    if ($k['id'] === $a) { $k['tc'] = '10000000146'; $k['baslangic'] = '2025-03-01'; $k['profil'] = ['telefon' => '05321234567', 'nerede' => 'klinik', 'tc_girildi' => true, 'tarih' => 1]; }
    if ($k['id'] === $b) { $k['profil'] = ['nerede' => 'asm', 'asm_birim' => 'ORTAHİSAR 15', 'tarih' => 1]; }
    if ($k['id'] === $c) $k['durum'] = 'ayrildi';
}
unset($k);
$s = li_satirlar($d, '2026-02-10');
assert_true(count($s) === 2, 'Ayrılan asistan listede yok');
assert_true($s[0] === ['Ayşe Deneme', '10000000146', '0532 123 45 67', '01.03.2025', 'Klinik'], 'Satır sütunları: ad, TC, telefon, başlangıç, birim');
assert_true($s[1][4] === 'Eğitim ASM' && $s[1][1] === '' && $s[1][2] === '', 'Profil beyanından birim; boş TC/telefon boş kalır');
$d['rotasyonlar'][] = ['id' => 'r1', 'kisi_id' => $a, 'bolum' => 'acil', 'bas' => '2026-02-01', 'plan_bitis' => '2026-02-28', 'elle_bitis' => '', 'not' => ''];
assert_true(li_satirlar($d, '2026-02-10')[0][4] === pt_rotasyon_kisa_ad('acil'), 'Bugünü kapsayan rotasyon birimi belirler');
assert_true(li_satirlar($d, '2026-03-10')[0][4] === 'Klinik', 'Rotasyon dışında profil beyanına döner');

// Telefon hesapta tutulur: puantaj kaydı olmayan asistan ve SAHU hesapları da listeye girer, ASM numarası yazılmaz
$hes = ['ayse' => ['ad' => 'ayse', 'isim' => 'Ayşe Deneme', 'yetki' => 'asistan', 'tel' => '05550000001'],
         'sahu1' => ['ad' => 'sahu1', 'isim' => 'Zeynep Sahu', 'yetki' => 'sahu', 'tel' => '05550000002'],
         'hoca1' => ['ad' => 'hoca1', 'isim' => 'Hoca Bir', 'yetki' => 'hoca', 'tel' => '05550000003']];
$hes['sahu1']['birim'] = '';
$h = li_satirlar($d, '2026-03-10', false, $hes);
assert_true(count($h) === 3 && $h[0][2] === '0532 123 45 67', 'Puantaj kaydındaki telefon hesaptakine öncelikli, hesaplı asistan çift yazılmaz');
$z = array_values(array_filter($h, fn($r) => $r[0] === 'Zeynep Sahu'))[0] ?? null;
assert_true($z && $z[2] === '0555 000 00 02', 'SAHU hesabı listede, telefonu hesaptan');
$hes['sahu1']['birim'] = 'Yomra ASM';
assert_true(array_values(array_filter(li_satirlar($d, '2026-03-10', false, $hes), fn($r) => $r[0] === 'Zeynep Sahu'))[0][4] === 'Yomra ASM', 'SAHU kendi yazdığı ASM birim olur');
$hes['sahu1']['birim'] = '';
assert_true($z[4] === 'SAHU' && !in_array('Hoca Bir', array_column($h, 0), true), 'SAHU birimi yazılmadıysa SAHU; hoca listeye girmez');

// Birim: çalışma listesindeki ASM adı (numara değil); hafta sonu en yakın önceki gün; kişi yoksa eski mantık
$cl = ['gunler' => ['2026-02-06' => ['İnönü ASM-1#1' => ['AYŞE DENEME'], 'Çatak ASM#1' => ['Başka KİŞİ']]]];
assert_true(li_calisma_birim($cl, 'Ayşe Deneme', '2026-02-08') === 'İnönü ASM-1', 'Çalışma listesinden birim adı, hafta sonunda önceki gün');
assert_true(li_calisma_birim($cl, 'Ayşe Deneme', '2026-02-05') === '' && li_calisma_birim($cl, 'Yok Kişi', '2026-02-08') === '', 'Gün öncesi ya da listede yoksa boş');
// Profil erişimi ve sunum eşleşmesi
assert_true(li_profil_yetkisi(true, '', 'x') && li_profil_yetkisi(false, 'a1', 'a1') && !li_profil_yetkisi(false, 'a1', 'a2') && !li_profil_yetkisi(false, '', 'a2') && !li_profil_yetkisi(true, '', ''), 'Profil erişimi: yetkililer herkesi, asistan yalnızca kendini');
assert_true(li_ayni_kisi('Ayşe Deneme', 'Dr. AYŞE DENEME') && li_ayni_kisi('Burcu Yurtsever', 'Burcu A Yurtsever') && !li_ayni_kisi('Ayşe', 'Ayşe Deneme') && !li_ayni_kisi('Ayşe Deneme', 'Ayşe Başka'), 'Ad eşleşmesi');
$prog = ['haftalar' => [['tarih' => '2026-01-10', 'seminer' => [['ad' => 'Ayşe Deneme', 'konu' => 'Gut']], 'makale' => ['Burak Deneme'], 'olgu' => []], ['tarih' => '2026-03-10', 'seminer' => [], 'makale' => [], 'olgu' => ['Ayşe Deneme']]]];
$dz = [['presenter' => 'Ayşe Deneme', 'type' => 'Seminer', 'title' => 'Gut', 'date' => '2026-01-10']];
$su = li_sunumlar('Ayşe Deneme', $dz, $prog, '2026-02-01');
assert_true(count($su['eklenen']) === 1 && count($su['plan']) === 2 && $su['plan'][0]['eklendi'] === true && $su['plan'][1]['eklendi'] === false && $su['plan'][1]['gecmis'] === false, 'Sunum: eklenen ve planlanan ayrışır, başkasının sunumu karışmaz');
$sp = file_get_contents(dirname(__DIR__) . '/egitim/asistan-profil.php');
assert_true(strpos($sp, 'li_profil_yetkisi(') !== false && strpos($sp, "li_log('profil görüntüledi'") !== false, 'Profil sayfası yetki kontrolü ve erişim kaydı içerir');

// Excel
$x = li_xlsx($s, ['Asistan adı', 'T.C. kimlik no', 'Telefon', 'Başlangıç tarihi', 'Bulunduğu birim']);
$tmp = tempnam(sys_get_temp_dir(), 'tl'); file_put_contents($tmp, $x);
$z = new ZipArchive(); assert_true($z->open($tmp) === true, 'xlsx zip olarak açılır');
$sheet = $z->getFromName('xl/worksheets/sheet1.xml');
assert_true($z->getFromName('[Content_Types].xml') !== false && $z->getFromName('xl/workbook.xml') !== false, 'xlsx gerekli parçalar');
assert_true(simplexml_load_string($sheet) !== false && strpos($sheet, '10000000146') !== false && strpos($sheet, 'Ayşe Deneme') !== false, 'xlsx geçerli XML ve veri içerir');
$z->close(); unlink($tmp);
$x2 = li_xlsx([['<&>"', '', '', '', '']], ['a', 'b', 'c', 'd', 'e']);
file_put_contents($tmp, $x2); $z->open($tmp); assert_true(simplexml_load_string($z->getFromName('xl/worksheets/sheet1.xml')) !== false, 'Özel karakterler kaçışlanır'); $z->close(); unlink($tmp);

// Erişim kaydı: kim/ne zaman/adet var, TC ve telefon yok
$d['liste_log'][] = ['zaman' => time(), 'kim' => 'u', 'yetki' => 'basasistan', 'islem' => 'indirdi', 'adet' => count($s)];
assert_true(strpos(json_encode($d['liste_log']), '10000000146') === false, 'Erişim kaydında TC yok');
assert_true(strpos(file_get_contents(dirname(__DIR__) . '/egitim/asistan-listesi.php'), "li_log('indirdi'") !== false && strpos(file_get_contents(dirname(__DIR__) . '/egitim/asistan-listesi.php'), "li_log('görüntüledi'") !== false, 'Görüntüleme ve indirme kayda yazılıyor');
$rm = new ReflectionFunction('li_log'); $kaynak = implode('', array_slice(file($rm->getFileName()), $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1));
assert_true(strpos($kaynak, "'tc'") === false && strpos($kaynak, 'telefon') === false, 'li_log TC/telefon yazmaz');
// ---- Tek form: doğrulama (yalnız sahte TC'ler) ----
$sat = fn($ad, $tarih, $tc, $tel) => [['no' => 1, 'ad' => $ad, 'tarih' => $tarih, 'tc' => $tc, 'tel' => $tel, 'birim' => '']];
$d2 = pt_bos_veri();
$dg = li_dogrula(array_merge($sat('Deneme ASİSTAN Bir', '15.02.2026', '10000000146', '532 123 45 67'), $sat('Sahte KİŞİ İki', '01.03.2026', '11111111110', '5329998877')), $d2);
assert_true($dg[0]['ok'] && $dg[0]['ad'] === 'Deneme Asistan Bir' && $dg[0]['baslangic'] === '2026-02-15' && $dg[0]['tel'] === '05321234567', 'Geçerli satır doğrulanır ve normalleştirilir');
assert_true($dg[1]['ok'] && $dg[1]['tel'] === '05329998877', '10 haneli 5xx telefon 05xx olur');
foreach ([['Hatalı TC Üç', '01.03.2026', '12345678901', '5321112233'], ['Hatalı Tarih', '31.02.2026', '12345678950', '5321112233'], ['Telefonsuz Altı', '01.03.2026', '12345678950', '12'], ['Tek', '01.03.2026', '12345678950', '5321112233']] as $k) {
    assert_true(!li_dogrula($sat(...$k), $d2)[0]['ok'], 'Geçersiz TC / tarih / telefon / tek sözcüklü ad eklenmez: ' . $k[0]);
}
// Kayıtlı TC ve ad
li_kayit_ekle($d2, $dg[0], 'deneme');
$kk = $d2['asistanlar'][0];
assert_true($kk['tc'] === '10000000146' && $kk['baslangic'] === '2026-02-15' && $kk['kullanici'] === 'deneme' && $kk['profil']['telefon'] === '05321234567' && empty($kk['profil']['tarih']), 'Puantaj kaydı TC, telefon ve başlangıçla açılır; profil formu yine istenir');
assert_true(!pt_profil_dolu($kk), 'Eklenen asistana profil formu gösterilir');
$tekrar = li_dogrula([['no' => 1, 'ad' => 'Başka Kişi', 'tarih' => '01.01.2026', 'tc' => '10000000146', 'tel' => '5321234567', 'birim' => '']], $d2);
assert_true(!$tekrar[0]['ok'], 'Kayıtlı TC tekrar eklenmez');
$tekrar = li_dogrula([['no' => 1, 'ad' => 'Deneme Asistan Bir', 'tarih' => '01.01.2026', 'tc' => '11111111110', 'tel' => '5321234567', 'birim' => '']], $d2);
assert_true(!$tekrar[0]['ok'], 'Kayıtlı ad tekrar eklenmez');
$b = li_dogrula([['no' => 1, 'ad' => 'Birim Deneme', 'tarih' => '2026-01-05', 'tc' => '11111111110', 'tel' => '5321234567', 'birim' => 'YOK 9']], pt_bos_veri());
assert_true(!$b[0]['ok'], 'Geçersiz birim reddedilir');
// Tek hesap açarken tarih, T.C. ve telefon boş bırakılabilir; asistan profil formunda doldurur
$bos = li_dogrula($sat('Boş Bilgili Asistan', '', '', ''), $d2, true);
assert_true($bos[0]['ok'] && $bos[0]['baslangic'] === '' && $bos[0]['tc'] === '' && $bos[0]['tel'] === '', 'Boş tarih/TC/telefon tek hesapta kabul edilir');
assert_true(!li_dogrula($sat('Boş Bilgili Asistan', '', '', ''), $d2)[0]['ok'], 'Toplu listede boş alanlar yine reddedilir');
assert_true(!li_dogrula($sat('Yarım Bilgili', '', '12345678901', ''), $d2, true)[0]['ok'], 'Girilen hatalı TC boş bırakılabilir modda da reddedilir');
assert_true(!li_dogrula($sat('Yarım Tc Tekrar', '', '10000000146', ''), $d2, true)[0]['ok'], 'Girilen kayıtlı TC boş bırakılabilir modda da reddedilir');
assert_true(!li_dogrula($sat('Deneme Asistan Bir', '', '', ''), $d2, true)[0]['ok'], 'Kayıtlı ad boş bırakılabilir modda da reddedilir');
li_kayit_ekle($d2, $bos[0], 'bosasistan');
$kb = end($d2['asistanlar']);
assert_true($kb['kullanici'] === 'bosasistan' && $kb['tc'] === '' && $kb['baslangic'] === '' && empty($kb['profil']) && !pt_profil_dolu($kb), 'Boş bilgili kayıt açılır, profil formu istenir');
$dd = $d2; $hata = pt_profil_uygula($dd, $kb['id'], ['baslangic' => '2026-09-01', 'nerede' => 'klinik', 'telefon' => '5321234568', 'tc' => '11111111110'], 'bosasistan');
$kb2 = end($dd['asistanlar']);
assert_true($hata === null && $kb2['baslangic'] === '2026-09-01' && ($kb2['baslangic_kaynak'] ?? '') === 'profil' && $kb2['tc'] === '11111111110' && pt_profil_dolu($kb2), 'Asistan eksikleri profil formunda kendisi doldurur');
assert_true(li_tarih_coz('5.1.2026') === '2026-01-05' && li_tarih_coz('2026-01-05') === '2026-01-05' && li_tarih_coz('32.01.2026') === '', 'Tarih biçimleri');
$sf = li_gecici_sifre(); assert_true(strlen($sf) === 8 && preg_match('/^[a-zA-Z2-9]+$/', $sf) && !preg_match('/[0O1lI]/', $sf), 'Geçici şifre okunaklı karakterlerden');
assert_true(li_gecici_sifre() !== li_gecici_sifre(), 'Geçici şifreler her seferinde farklı');
// Çalışma listesi adları: asistan listesindeki iki adlı kişinin ikinci adı büyük harfe dönmez
require_once $egitim . '/calisma-oku.php';
assert_true(cl_asistan_ad('Ayşe Nur Deneme') === 'Ayşe Nur DENEME', 'Asistan adı: son kelime soyad');
$esle = cl_ad_eslestir([cl_asistan_ad('Ayşe Nur Deneme'), cl_asistan_ad('Can Örnek'), 'Can ÖRNEK']);
assert_true($esle('AYŞE NUR DENEME') === 'Ayşe Nur DENEME', 'İkinci ad büyük harfe dönmez');
assert_true($esle('CAN ÖRNEK') === 'Can ÖRNEK' && $esle('YOK KİŞİ') === 'Yok KİŞİ', 'Eşleşme ve eşleşmeyen ad');

// Çalışma listesi kendi programıyla açılır: hesaptaki ad listedeki yazımla eşleşir
$gl = ['2027-01-04' => ['İnönü ASM-1' => ['Ayşe Nur DENEME', 'Can ÖRNEK'], 'ESH' => ['Ayşe Kaya', 'Ayşe Kara']]];
$b = cl_ben_bul($gl, 'Ayşe Nur Deneme');
assert_true($b['durum'] === 'tek' && $b['ad'] === 'Ayşe Nur DENEME', 'Tam ad (büyük/küçük harf farkıyla) eşleşir');
assert_true(cl_ben_bul($gl, 'Can Ali Örnek')['ad'] === 'Can ÖRNEK', 'Listedeki kısa yazım, hesaptaki uzun adla eşleşir');
assert_true(cl_ben_bul($gl, 'Mehmet Yok')['durum'] === 'yok', 'Listede olmayan kişi: yok');
$gl2 = ['2027-01-04' => ['ESH' => ['Ali Veli Kaya', 'Ali Veli Kara Kaya']]];
assert_true(cl_ben_bul($gl2, 'Ali Kaya')['durum'] === 'cok' && cl_ben_bul($gl2, 'Ali Kaya')['ad'] === '', 'Birden çok eşleşmede kimse seçilmez');

echo "Asistan listesi testleri geçti.\n";
