<?php
// Puantajdan otomatik oryantasyon: ilk 4 hafta, çıkış, elle kayıt korunumu, kişinin kendi haftası. Yalnızca sahte ad ve tarihler.
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
require $egitim . '/puantaj-motor.php';
require $egitim . '/oryantasyon-motor.php';
function assert_true($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

$bugun = '2026-03-18';                       // çarşamba
$pd = pt_bos_veri();
$ekle = function ($ad, $bas, $durum = 'aktif') use (&$pd) {
    $id = pt_kisi_bul_veya_ekle($pd, $ad);
    foreach ($pd['asistanlar'] as &$a) if ($a['id'] === $id) { $a['baslangic'] = $bas; $a['durum'] = $durum; }
    unset($a);
    return $id;
};
$yeni  = $ekle('Yeni Başlayan', '2026-03-09');      // 2. gün... 10. gün: 2. hafta
$bitmis = $ekle('Eski Başlamış', '2026-01-05');     // 4 hafta çoktan bitti
$gelecek = $ekle('Gelecek Kişi', '2026-04-06');
$cokEski = $ekle('Çok Eski', '2024-01-01');
$cokIleri = $ekle('Çok İleri', '2027-01-01');
$ayrildi = $ekle('Ayrılan Kişi', '2026-03-02', 'ayrildi');
$tarihsiz = pt_kisi_bul_veya_ekle($pd, 'Tarihsiz Kişi');
$d = ['kisiler' => []];

$ad = array_column(or_oto_adaylar($d, $pd, $bugun), 'ad');
assert_true(in_array('Yeni Başlayan', $ad, true), 'Başlangıç tarihi girilmiş yeni başlayan otomatik eklenir');
assert_true(in_array('Gelecek Kişi', $ad, true), 'Yakında başlayacak olan planlanır');
assert_true(in_array('Eski Başlamış', $ad, true), 'Yakın zamanda bitenler tamamlananlarda görünür');
assert_true(!in_array('Çok Eski', $ad, true) && !in_array('Çok İleri', $ad, true), 'Çok eski ve çok ileri tarihliler dışarıda');
assert_true(!in_array('Ayrılan Kişi', $ad, true) && !in_array('Tarihsiz Kişi', $ad, true), 'Ayrılan ve tarihi olmayan eklenmez');

$plan = planla(or_birlesik($d, $pd, $bugun));
$b = or_benim($plan, $bugun, 'Yeni Başlayan', $yeni);
assert_true($b && $b['durum'] === 'simdi' && $b['hafta'] === 2, 'Başlangıçtan 9 gün sonra 2. haftada');
assert_true($b['kod'] === 'E' && $b['oto'] === true, 'İlk iki hafta Evde Sağlık (varsayılan sıra) ve otomatik işaretli');
// ilk 4 hafta: başlangıç günü 1. hafta, 28. gün 4. hafta, 29. gün bitti
$t0 = '2026-03-09';
foreach ([[$t0, 1], [gun_ekle($t0, 6), 1], [gun_ekle($t0, 7), 2], [gun_ekle($t0, 14), 3], [gun_ekle($t0, 21), 4], [gun_ekle($t0, 27), 4]] as [$g, $h]) {
    $x = or_benim($plan, $g, 'Yeni Başlayan', $yeni);
    assert_true($x && $x['durum'] === 'simdi' && $x['hafta'] === $h, "$g tarihinde $h. hafta");
}
assert_true(or_benim($plan, gun_ekle($t0, 28), 'Yeni Başlayan', $yeni)['durum'] === 'bitti', '28 gün sonra oryantasyon kendiliğinden biter');
assert_true(or_benim($plan, '2026-03-01', 'Yeni Başlayan', $yeni)['durum'] === 'gelecek', 'Başlamadan önce "başlıyor" görünür');
assert_true(or_benim($plan, $bugun, 'Gelecek Kişi', $gelecek)['durum'] === 'gelecek', 'Gelecek başlangıç planlı görünür');
assert_true(or_benim($plan, $bugun, 'Eski Başlamış', $bitmis)['durum'] === 'bitti', 'Süresi bitenin haftası gösterilmez');
assert_true(or_benim($plan, $bugun, 'Hiç Yok', 'zz') === null, 'Oryantasyonda olmayan kişi için sonuç yok');
assert_true(or_benim($plan, $bugun, 'yeni basLayan') !== null, 'Ad eşleşmesi büyük/küçük ve Türkçe harf farkını tolere eder');

// Elle ekleme korunur; aynı adlı elle kayıt otomatiği geçersiz kılar
$d['kisiler'][] = ['id' => 'm1', 'ad' => 'Elle Eklenen', 'resmi' => '2026-03-02', 'bas' => '2026-03-02', 'sira' => 'oto'];
$d['kisiler'][] = ['id' => 'm2', 'ad' => 'Yeni Başlayan', 'resmi' => '2026-03-16', 'bas' => '2026-03-16', 'sira' => 'oto'];
$bir = or_birlesik($d, $pd, $bugun);
assert_true(count(array_filter($bir, fn($k) => $k['ad'] === 'Yeni Başlayan')) === 1, 'Aynı ad iki kez listelenmez');
assert_true(array_values(array_filter($bir, fn($k) => $k['ad'] === 'Yeni Başlayan'))[0]['id'] === 'm2', 'Elle kayıt geçerli');
assert_true(count(array_filter($bir, fn($k) => $k['ad'] === 'Elle Eklenen')) === 1, 'Elle eklenen korunur');
assert_true(empty(array_values(array_filter($bir, fn($k) => $k['ad'] === 'Elle Eklenen'))[0]['oto']), 'Elle eklenen otomatik işaretli değil');
$d['kisiler'] = [];

// Çıkarma ve geri alma, sıra sabitleme
$d['haric'] = ['p-' . $yeni];
assert_true(!in_array('Yeni Başlayan', array_column(or_birlesik($d, $pd, $bugun), 'ad'), true), 'Çıkarılan kişi listeye girmez');
$hepsi = or_oto_adaylar($d, $pd, $bugun);
assert_true(array_values(array_filter($hepsi, fn($o) => $o['ad'] === 'Yeni Başlayan'))[0]['haric'] === true, 'Çıkarılan yönetici panelinde "geri al" için görünür');
$d['haric'] = [];
$d['oto_ayar']['p-' . $yeni]['sira'] = 'AEO';
$pl2 = planla(or_birlesik($d, $pd, $bugun));
assert_true(or_benim($pl2, $bugun, 'Yeni Başlayan', $yeni)['kod'] === 'E', 'Sabitlenen sıra uygulanır');
assert_true(array_values(array_filter($pl2, fn($k) => $k['id'] === 'p-' . $yeni))[0]['hesap'] === 'AEO', 'Sıra AEO olarak sabitlendi');

// Başlangıç tarihi değişince plan ona uyar
foreach ($pd['asistanlar'] as &$a) if ($a['id'] === $yeni) $a['baslangic'] = '2026-03-16';
unset($a);
$pl3 = planla(or_birlesik(['kisiler' => []], $pd, $bugun));
assert_true(or_benim($pl3, $bugun, 'Yeni Başlayan', $yeni)['hafta'] === 1, 'Puantaj başlangıcı değişince oryantasyon ona göre kayar');
// Hafta ortasında başlayan: 1. hafta bir sonraki Pazartesi; resmi başlangıç aynen kalır; Pazartesi başlayan o gün başlar
$d2 = pt_bos_veri();
foreach ([['Çarşamba Başlayan', '2026-03-11'], ['Pazartesi Başlayan', '2026-03-09'], ['Pazar Başlayan', '2026-03-15']] as [$an, $ab]) {
    $kid = pt_kisi_bul_veya_ekle($d2, $an);
    foreach ($d2['asistanlar'] as &$q) if ($q['id'] === $kid) { $q['baslangic'] = $ab; $q['durum'] = 'aktif'; }
    unset($q);
}
$hz = []; foreach (or_oto_adaylar(['kisiler' => []], $d2, $bugun) as $o) $hz[$o['ad']] = $o;
assert_true($hz['Çarşamba Başlayan']['bas'] === '2026-03-16' && $hz['Çarşamba Başlayan']['resmi'] === '2026-03-11', 'Çarşamba başlayanın programı sonraki Pazartesi, resmi tarih değişmez');
assert_true($hz['Pazartesi Başlayan']['bas'] === '2026-03-09' && $hz['Pazar Başlayan']['bas'] === '2026-03-16', 'Pazartesi aynı gün, Pazar ertesi Pazartesi');
foreach ($hz as $o) assert_true(date('N', strtotime($o['bas'])) == 1, 'Tüm otomatik programlar Pazartesi başlar: ' . $o['ad']);
echo "Oryantasyon otomatik liste testleri geçti.\n";
