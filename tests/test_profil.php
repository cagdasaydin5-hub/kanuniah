<?php
// Asistan profil formu (pt_profil_*) birim testleri. Yalnızca sentetik veri; gerçek dosyalara yazmaz.
define('PT_TEST_MOD', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$egitim = dirname(__DIR__) . '/egitim';
require $egitim . '/ortak.php';
require $egitim . '/puantaj-motor.php';

function ok($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
function form($bas, $rot = [], $nerede = 'klinik', $ek = []) {
    $g = ['baslangic' => $bas, 'rot' => [], 'nerede' => $nerede, 'nerede_rot' => '', 'nerede_asm' => ''];
    $g = $ek + $g;
    foreach ($rot as $kod => [$tam, $b, $e]) $g['rot'][$kod] = ['tam' => $tam, 'bas' => $b, 'bit' => $e];
    return $g;
}
$bugun = '2026-12-09'; $zaman = strtotime('2026-12-09 14:00');

// 1) Kayıt yoksa isimle açılır, kullanici alanıyla bağlanır; rotasyon kaynağı/giren/zaman tutulur
$d = pt_bos_veri();
[$t, $m] = pt_profil_kaydet($d, 'damla', 'Damla Deneme', form('2025-03-01', ['acil' => [true, '2025-09-01', '2025-09-30'], 'cocuk' => [true, '2025-05-01', '2025-08-31']]), $zaman, $bugun);
ok($t, "ilk kayıt başarılı olmalı: $m");
ok(count($d['asistanlar']) === 1 && $d['asistanlar'][0]['kullanici'] === 'damla' && $d['asistanlar'][0]['baslangic'] === '2025-03-01', 'asistan kaydı kullanici ve baslangic ile açılmalı');
ok($d['asistanlar'][0]['profil']['giren'] === 'damla' && $d['asistanlar'][0]['profil']['zaman'] === $zaman, 'kimin girdiği ve zaman tutulmalı');
ok(count($d['rotasyonlar']) === 2 && $d['rotasyonlar'][0]['kaynak'] === 'profil' && $d['rotasyonlar'][0]['giren'] === 'damla', 'rotasyon kayıtları profil kaynaklı olmalı');
ok(pt_profil_dolu_mu($d, 'DAMLA') && !pt_profil_dolu_mu($d, 'baska'), 'profil dolu eşleşmesi kullanici alanından (büyük/küçük harf duyarsız) yapılmalı');

// 2) Güncelleme: işareti kaldırılan kendi kaydı silinir, çoğalma olmaz, önceki başlangıç saklanır
[$t] = pt_profil_kaydet($d, 'damla', 'Damla Deneme', form('2025-04-01', ['acil' => [true, '2025-09-01', '2025-09-30']]), $zaman + 60, $bugun);
ok($t && count($d['asistanlar']) === 1 && count($d['rotasyonlar']) === 1 && $d['rotasyonlar'][0]['bolum'] === 'acil', 'ikinci kayıt çoğaltmamalı, kaldırılan kendi rotasyonunu silmeli');
ok($d['asistanlar'][0]['profil']['onceki_baslangic'] === '2025-03-01', 'değişen başlangıcın önceki değeri saklanmalı');

// 3) Puantaj sorumlusunun kaydına dokunulmaz (ne güncellenir ne silinir)
$kid = $d['asistanlar'][0]['id'];
$d['rotasyonlar'][] = ['id' => 'x1', 'kisi_id' => $kid, 'bolum' => 'kardiyoloji', 'bas' => '2025-11-01', 'plan_bitis' => '2025-11-30', 'elle_bitis' => '', 'not' => ''];
[$t, $m] = pt_profil_kaydet($d, 'damla', 'Damla Deneme', form('2025-04-01', ['kardiyoloji' => [true, '2025-10-01', '2025-10-31']]), $zaman, $bugun);
$kar = array_values(array_filter($d['rotasyonlar'], function ($r) { return $r['bolum'] === 'kardiyoloji'; }));
ok($t && count($kar) === 1 && $kar[0]['id'] === 'x1' && $kar[0]['bas'] === '2025-11-01' && !isset($kar[0]['kaynak']), 'puantaj kaydı değişmemeli');
ok(strpos($m, 'Kardiyoloji') !== false, 'atlanan rotasyon mesajda belirtilmeli');
[$t] = pt_profil_kaydet($d, 'damla', 'Damla Deneme', form('2025-04-01', []), $zaman, $bugun);
ok(count(array_filter($d['rotasyonlar'], function ($r) { return $r['id'] === 'x1'; })) === 1, 'boş gönderim puantaj kaydını silmemeli');

// 4) Hatalı girişte veri aynen kalır
$once = json_encode($d);
foreach ([
    ['gelecek başlangıç', form('2027-01-01')],
    ['bitiş < başlangıç', form('2025-04-01', ['acil' => [true, '2025-09-30', '2025-09-01']])],
    ['rotasyon asistanlıktan önce', form('2025-04-01', ['acil' => [true, '2025-01-01', '2025-01-31']])],
    ['gelecek bitiş (tamamlandı)', form('2025-04-01', ['acil' => [true, '2026-12-01', '2027-01-31']])],
    ['geçersiz tarih', form('2025-02-30')],
    ['yer seçilmemiş', form('2025-04-01', [], '')],
    ['rotasyon seçilmemiş', form('2025-04-01', [], 'rotasyon')],
    ['hem tamam hem şu an', form('2025-04-01', ['acil' => [true, '2025-09-01', '2025-09-30']], 'rotasyon', ['nerede_rot' => 'acil'])],
] as [$ad, $g]) {
    [$t] = pt_profil_kaydet($d, 'damla', 'Damla Deneme', $g, $zaman, $bugun);
    ok(!$t && json_encode($d) === $once, "$ad: reddedilmeli ve veri değişmemeli");
}

// 5) Şu an rotasyonda: bitiş verilmezse bölümün süresinden hesaplanır
$d2 = pt_bos_veri();
[$t] = pt_profil_kaydet($d2, 'kaan', 'Kaan Deneme', form('2026-01-01', ['psikiyatri' => [false, '2026-12-01', '']], 'rotasyon', ['nerede_rot' => 'psikiyatri']), $zaman, $bugun);
ok($t && $d2['rotasyonlar'][0]['plan_bitis'] === '2027-01-31' && $d2['asistanlar'][0]['profil']['nerede_rot'] === 'psikiyatri', 'devam eden rotasyon 2 ay sürelik bitişle açılmalı');

// 6) Mevcut kayıt (kullanici boş, ad uyuşuyor) bağlanır, çoğalmaz; başka hesaba bağlıysa reddedilir
$d3 = pt_bos_veri();
$kid3 = pt_kisi_bul_veya_ekle($d3, 'Elif Ornek');
[$t] = pt_profil_kaydet($d3, 'elif', 'Elif Ornek', form('2025-06-01'), $zaman, $bugun);
ok($t && count($d3['asistanlar']) === 1 && $d3['asistanlar'][0]['id'] === $kid3 && $d3['asistanlar'][0]['kullanici'] === 'elif', 'var olan kayıt kullanici alanıyla bağlanmalı');
$d4 = pt_bos_veri(); pt_kisi_bul_veya_ekle($d4, 'Elif Ornek'); $d4['asistanlar'][0]['kullanici'] = 'baskaelif';
$once4 = json_encode($d4);
[$t] = pt_profil_kaydet($d4, 'elifornek', 'Elif Ornek', form('2025-06-01'), $zaman, $bugun);
ok(!$t && json_encode($d4) === $once4, 'başka hesaba bağlı kayıt bağlanmamalı');

// 7) İsimsiz hesap: yazılan ad zorunlu, mevcut bir kişinin adıyla kayıt açılamaz
$d5 = pt_bos_veri(); pt_kisi_bul_veya_ekle($d5, 'Mert Ornek');
[$t] = pt_profil_kaydet($d5, 'yeni', '', form('2025-06-01'), $zaman, $bugun);
ok(!$t, 'ad yoksa reddedilmeli');
[$t] = pt_profil_kaydet($d5, 'yeni', '', form('2025-06-01', [], 'klinik', ['ad' => 'mert ornek']), $zaman, $bugun);
ok(!$t && count($d5['asistanlar']) === 1, 'başkasının adıyla kayıt açılamamalı');
[$t] = pt_profil_kaydet($d5, 'yeni', '', form('2025-06-01', [], 'klinik', ['ad' => 'Ayse Yeni']), $zaman, $bugun);
ok($t && count($d5['asistanlar']) === 2 && $d5['asistanlar'][1]['ad'] === 'Ayse Yeni', 'yazılan adla yeni kayıt açılmalı');

// 8) Profil gerekli kapısı: yalnızca bireysel asistan hesabı
$_SESSION = ['ok' => 1, 'rol' => 'asistan', 'yetki' => 'ortak', 'ek' => false, 'kullanici' => 'ortak'];
ok(!asistan_profilli_hesap(), 'ortak hesap profil görmemeli');
foreach (['admin', 'basasistan', 'hoca', 'puantaj'] as $y) {
    $_SESSION = ['ok' => 1, 'rol' => in_array($y, ['admin', 'basasistan', 'hoca'], true) ? 'yonetici' : 'asistan', 'yetki' => $y, 'ek' => true, 'kullanici' => 'x'];
    ok(!asistan_profilli_hesap() && !profil_gerekli(), "$y hesabı profil görmemeli");
}
$_SESSION = ['ok' => 1, 'rol' => 'asistan', 'yetki' => 'asistan', 'ek' => true, 'kullanici' => 'x'];
ok(asistan_profilli_hesap(), 'bireysel asistan profil görmeli');

echo "Asistan profil testleri geçti.\n";
