<?php
// Anket hesabı: kayıt denetimi, üye dosyası, e-posta doğrulama, giriş kilidi, Kanuni hesabıyla giriş.
// Veri ve sahte Kanuni hesap dosyaları geçici klasöre yazılır, test sonunda silinir.
$gecici = sys_get_temp_dir() . '/anket_test_' . bin2hex(random_bytes(4));
mkdir($gecici . '/egitim', 0700, true);
define('ANKET_VERI', $gecici);
define('ANKET_EGITIM', $gecici . '/egitim');
define('ANKET_POSTA_TEST', true);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require dirname(__DIR__) . '/anket/ortak.php';
register_shutdown_function(function () use ($gecici) { exec('rm -rf ' . escapeshellarg($gecici)); });
function ok($c, $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

$form = ['ad' => 'Ayşe  Yılmaz', 'eposta' => ' Ayse@Ornek.edu.tr ', 'sifre' => 'Gizli-Sifre-1', 'sifre2' => 'Gizli-Sifre-1',
         'kurum' => 'Örnek EAH', 'kurum_turu' => 'Eğitim ve araştırma hastanesi', 'il' => 'Trabzon',
         'baslangic' => '2025-03', 'beyan' => '1', 'aydinlatma' => '1'];
[$h, $t] = kayit_denetle($form);
ok($h === [], 'Geçerli form hatasız: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
ok($t['ad'] === 'Ayşe Yılmaz' && $t['eposta'] === 'ayse@ornek.edu.tr', 'Ad ve e-posta temizlenir');
foreach ([['ad', 'Ayşe'], ['eposta', 'yok'], ['sifre2', 'baska'], ['il', 'Atlantis'], ['kurum_turu', 'Klinik'],
          ['baslangic', '2099-01'], ['baslangic', '2025-13'], ['beyan', ''], ['aydinlatma', '']] as [$alan, $deger]) {
    [$h] = kayit_denetle([$alan => $deger] + $form);
    ok($h !== [], "Hatalı $alan reddedilir");
}
ok(count(ILLER) === 81 && count(array_unique(ILLER)) === 81, '81 il');
ok(kurumsal_eposta('a@saglik.gov.tr') && kurumsal_eposta('a@ktu.edu.tr') && kurumsal_eposta('a@x.saglik.gov.tr'), 'Kurumsal e-posta tanınır');
ok(!kurumsal_eposta('a@gmail.com') && !kurumsal_eposta('a@edu.tr.com') && !kurumsal_eposta('a@notsaglik.gov.tr'), 'Kurumsal olmayan tanınmaz');
ok(asistanlik_yili('2025-03', '2025-03') === 1 && asistanlik_yili('2025-03', '2026-02') === 1 && asistanlik_yili('2025-03', '2026-03') === 2, 'Asistanlık yılı');
ok(asistanlik_yili('2026-05', '2026-03') === null, 'Gelecekteki başlangıç yıl vermez');

// Kayıt ve e-posta benzersizliği
$u = uye_ekle($t + ['kaynak' => 'kayit', 'hash' => password_hash($form['sifre'], PASSWORD_DEFAULT), 'kayit' => time()]);
ok(is_array($u) && preg_match('/^[a-f0-9]{12}$/', $u['id']), 'Üye eklenir');
ok(uye_ekle(['eposta' => 'ayse@ornek.edu.tr']) === false, 'Aynı e-posta ikinci kez eklenmez');
ok(uye_eposta_ile('AYSE@ornek.edu.tr')['id'] === $u['id'], 'E-postayla bulunur (büyük/küçük harf)');
ok(strpos(file_get_contents(UYE_DOSYA), "<?php exit; ?>\n") === 0, 'Üye dosyası PHP olarak çalıştırılınca boş döner');

// Doğrulanmadan giriş yok; doğrulama bağlantısı
ok(uye_giris('ayse@ornek.edu.tr', 'Gizli-Sifre-1')[0] === 'dogrulanmadi', 'Doğrulanmamış hesap giremez');
ok(dogrulama_gonder($u) === true && count($GLOBALS['anket_giden']) === 1, 'Doğrulama e-postası gider');
ok(dogrulama_gonder(uye_al($u['id'])) === null, 'İkinci e-posta hemen gitmez');
preg_match('/u=([a-f0-9]{12})&k=([a-f0-9]{64})/', $GLOBALS['anket_giden'][0][2], $m);
ok($m && $m[1] === $u['id'], 'Bağlantıda üye ve belirteç var');
ok(!belirtec_dogru(uye_al($u['id']), 'dogrula', str_repeat('a', 64)), 'Yanlış belirteç reddedilir');
ok(belirtec_dogru(uye_al($u['id']), 'dogrula', $m[2]), 'Doğru belirteç kabul edilir');
uye_guncelle($u['id'], ['dogrula_son' => time() - 1]);
ok(!belirtec_dogru(uye_al($u['id']), 'dogrula', $m[2]), 'Süresi dolan belirteç reddedilir');
uye_guncelle($u['id'], ['dogrulandi' => time(), 'dogrula_ozet' => null, 'dogrula_son' => null]);
ok(!array_key_exists('dogrula_ozet', uye_al($u['id'])), 'null alanı siler');
$r = uye_giris('ayse@ornek.edu.tr', 'Gizli-Sifre-1');
ok($r[0] === 'tamam' && !profil_eksik($r[1]), 'Doğrulanan hesap girer, profil tam');

// Yanlış şifre kilidi
for ($i = 0; $i < GIRIS_DENEME; $i++) ok(uye_giris('ayse@ornek.edu.tr', 'yanlis-sifre')[0] === 'hatali', 'Yanlış şifre');
ok(uye_giris('ayse@ornek.edu.tr', 'Gizli-Sifre-1')[0] === 'kilitli', GIRIS_DENEME . ' yanlıştan sonra doğru şifre de kilitli');
uye_guncelle($u['id'], ['kilit' => time() - 1]);
ok(uye_giris('ayse@ornek.edu.tr', 'Gizli-Sifre-1')[0] === 'tamam', 'Kilit süresi bitince girer');

// Kanuni hesabıyla giriş (sahte egitim hesap dosyaları)
$yaz = function ($f, $d) { file_put_contents(ANKET_EGITIM . '/' . $f, "<?php\nreturn " . var_export($d, true) . ";\n"); };
$yaz('.htasistanlar.php', ['mehmet.k' => ['hash' => password_hash('Kanuni-1', PASSWORD_DEFAULT), 'yetki' => 'asistan', 'isim' => 'Mehmet Kaya', 'ilk' => false]]);
$yaz('.htyoneticiler.php', ['hoca.b' => ['hash' => password_hash('Hoca-1', PASSWORD_DEFAULT), 'yetki' => 'hoca', 'isim' => 'Ali Hoca', 'ilk' => false]]);
$yaz('.htsifre.php', ['kullanici' => 'asistan', 'hash' => password_hash('Ortak-1', PASSWORD_DEFAULT)]);
ok(kanuni_giris('mehmet.k', 'yanlis') === null, 'Kanuni: yanlış şifre');
ok(kanuni_giris('asistan', 'Ortak-1') === null, 'Ortak asistan hesabı giremez');
$k = kanuni_giris('Mehmet.K', 'Kanuni-1');
ok($k && $k['kaynak'] === 'kanuni' && $k['ad'] === 'Mehmet Kaya' && $k['il'] === 'Trabzon', 'Kanuni hesabı üye kaydı açar');
ok(profil_eksik($k), 'Kanuni asistanından asistanlık başlangıcı istenir');
uye_guncelle($k['id'], ['baslangic' => '2024-09']);
ok(kanuni_giris('mehmet.k', 'Kanuni-1')['baslangic'] === '2024-09', 'İkinci girişte aynı kayıt');
ok(!profil_eksik(kanuni_giris('hoca.b', 'Hoca-1')), 'Hocadan başlangıç istenmez');
ok(uye_giris('mehmet.k@x', 'Kanuni-1')[0] === 'hatali', 'E-postasız Kanuni kaydı e-postayla eşleşmez');

// Şifre yenileme e-postası yalnızca kayıtlı üyeye
$GLOBALS['anket_giden'] = [];
uye_guncelle($u['id'], ['posta_t' => null]);
ok(sifirlama_gonder(uye_al($u['id'])) === true && str_contains($GLOBALS['anket_giden'][0][2], '/anket/sifre.php?u='), 'Şifre yenileme bağlantısı');

// ---- Anketler ----
$taslak = ['baslik' => 'Tükenmişlik anketi', 'aciklama' => "Kısa bir anket.\r\nTeşekkürler.", 'yillar' => ['1', '2'], 'kurum_turleri' => [], 'iller' => ['Trabzon', 'Atlantis'],
    'bitis' => '', 'sorular' => json_encode([
        ['tur' => 'tek', 'metin' => 'Cinsiyet', 'zorunlu' => true, 'secenekler' => ['Kadın', 'Erkek', 'Kadın', ' ']],
        ['tur' => 'coklu', 'metin' => 'Hangi rotasyonlar?', 'secenekler' => ['Dahiliye', 'Pediatri', 'Kadın doğum']],
        ['tur' => 'olcek', 'metin' => 'Ne kadar yorgunsunuz?', 'zorunlu' => true, 'sol' => 'Hiç', 'sag' => 'Çok'],
        ['tur' => 'sayi', 'metin' => 'Haftalık nöbet sayısı'],
        ['tur' => 'uzun', 'metin' => 'Eklemek istedikleriniz'],
    ], JSON_UNESCAPED_UNICODE)];
[$h, $t] = anket_denetle($taslak);
ok($h === [], 'Geçerli anket hatasız: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
ok($t['sorular'][0]['secenekler'] === ['Kadın', 'Erkek'] && $t['sorular'][0]['id'] === 's1', 'Seçenekler tekilleşir, boşlar atılır');
ok($t['hedef']['iller'] === ['Trabzon'] && $t['hedef']['yillar'] === [1, 2] && $t['aciklama'] === "Kısa bir anket.\nTeşekkürler.", 'Hedef ve açıklama temizlenir');
[$h] = anket_denetle(['sorular' => '[]'] + $taslak); ok(isset($h['sorular']), 'Sorusuz anket reddedilir');
[$h] = anket_denetle(['sorular' => json_encode([['tur' => 'tek', 'metin' => 'Tek seçenekli', 'secenekler' => ['A']]])] + $taslak); ok(isset($h['sorular']), 'Tek seçenekli soru reddedilir');
[$h] = anket_denetle(['sorular' => json_encode([['tur' => 'yok', 'metin' => 'Tür yok']])] + $taslak); ok(isset($h['sorular']), 'Bilinmeyen tür reddedilir');
[$h] = anket_denetle(['bitis' => '2000-01-01'] + $taslak); ok(isset($h['bitis']), 'Geçmiş son gün reddedilir');
[$h, $t2] = anket_denetle(['yillar' => [1, 2, 3, 4]] + $taslak); ok($t2['hedef']['yillar'] === [], 'Bütün yıllar seçiliyse kısıt yok');

$an = anket_ekle($t + ['sahip' => $u['id'], 'durum' => 'yayinda', 'olusturma' => time(), 'yanit' => 0]);
ok(anket_gecerli_id($an['id']) && anket_al($an['id'])['baslik'] === 'Tükenmişlik anketi', 'Anket eklenir');
ok(strpos(file_get_contents(ANKET_DOSYA), "<?php exit; ?>\n") === 0, 'Anket dosyası PHP olarak çalıştırılınca boş döner');
ok(anket_al('../../etc') === null, 'Geçersiz kimlik reddedilir');

// Hedefleme: Ayşe 2025-03 başladı, Trabzon, EAH
$ayse = uye_al($u['id']);
$yil = asistanlik_yili($ayse['baslangic']);
ok(in_array($yil, [1, 2], true), 'Ayşe 1. ya da 2. yılda');
ok(hedef_disi($ayse, $an) === null && doldurabilir($ayse, $an), 'Hedef kitledeki asistan doldurabilir');
ok(hedef_disi(['il' => 'Rize'] + $ayse, $an) !== null, 'Başka ildeki asistan dışarıda');
ok(hedef_disi(['baslangic' => '2015-01'] + $ayse, $an) !== null, '4. yıl ve üstü bu ankette dışarıda');
ok(hedef_disi(uye_al(kanuni_uye_id('hoca.b')), $an) !== null, 'Hoca doldurmaz');
ok(!doldurabilir($ayse, ['durum' => 'onayda'] + $an) && !doldurabilir($ayse, ['bitis' => '2000-01-01'] + $an), 'Onaydaki ya da süresi dolan doldurulamaz');

// Yanıt denetimi
[$h] = yanit_denetle($an, []); ok(isset($h['s1'], $h['s3']) && !isset($h['s2']), 'Zorunlu sorular boş bırakılamaz');
[$h] = yanit_denetle($an, ['s1' => 'Diğer', 's3' => '7']); ok(isset($h['s1']) && isset($h['s3']), 'Seçenek dışı ve ölçek dışı değer reddedilir');
[$h, $y] = yanit_denetle($an, ['s1' => 'Kadın', 's2' => ['Pediatri', 'Uydurma'], 's3' => '4', 's4' => '2,5', 's5' => '  ']);
ok($h === [] && $y === ['s1' => 'Kadın', 's2' => ['Pediatri'], 's3' => 4, 's4' => 2.5], 'Yanıt temizlenir: ' . json_encode($y, JSON_UNESCAPED_UNICODE));
[$h] = yanit_denetle($an, ['s1' => 'Kadın', 's3' => '3', 's4' => 'iki']); ok(isset($h['s4']), 'Sayı olmayan reddedilir');

// Kaydetme: bir kez, kimliksiz
ok(yanit_kaydet($u['id'], $an, $y) === true, 'Yanıt kaydedilir');
ok(yanit_kaydet($u['id'], $an, $y) === 'dolduruldu', 'İkinci kez doldurulamaz');
ok(doldurdu_mu(uye_al($u['id']), $an['id']) && !doldurabilir(uye_al($u['id']), anket_al($an['id'])), 'Üyede doldurdu işareti');
$ham = file_get_contents(yanit_yolu($an['id']));
ok(strpos($ham, "<?php exit; ?>\n") === 0 && strpos($ham, $u['id']) === false && strpos($ham, 'ayse') === false, 'Yanıt dosyasında kimlik yok');
ok((int)anket_al($an['id'])['yanit'] === 1, 'Yanıt sayısı artar');
for ($i = 0; $i < 5; $i++) {
    $x = uye_ekle(['eposta' => "a$i@x.tr", 'ad' => "Asistan $i"]);
    ok(yanit_kaydet($x['id'], $an, ['s1' => $i % 2 ? 'Erkek' : 'Kadın', 's3' => $i + 1, 's4' => $i, 's5' => "not $i"]) === true, "Yanıt $i");
}
$kap = anket_ekle(['durum' => 'kapali', 'sahip' => $u['id'], 'sorular' => $an['sorular'], 'hedef' => [], 'bitis' => '']);
ok(yanit_kaydet($u['id'], $kap, $y) === 'kapali', 'Kapalı ankete yanıt yazılmaz');

$yn = yanitlar($an['id']);
ok(count($yn) === 6, '6 yanıt');
$oz = sonuc_ozet($an, $yn);
ok($oz['s1']['sayim'] === ['Kadın' => 4, 'Erkek' => 2], 'Tek seçim sayımı');
ok($oz['s2']['n'] === 1 && $oz['s2']['sayim']['Pediatri'] === 1, 'Çoklu seçim sayımı');
ok(abs($oz['s3']['ort'] - (4 + 1 + 2 + 3 + 4 + 5) / 6) < 1e-9 && $oz['s3']['sayim'][4] === 2, 'Ölçek ortalaması');
ok($oz['s4']['ortanca'] == 2.25 && $oz['s4']['enaz'] == 0 && $oz['s4']['encok'] == 4, 'Sayı özeti');
ok(count($oz['s5']['metinler']) === 5, 'Metin yanıtları');
$csv = sonuc_csv($an, $yn);
ok(strpos($csv, "\xEF\xBB\xBF") === 0 && substr_count($csv, "\n") === 7 && str_contains($csv, 'Hangi rotasyonlar?') && str_contains($csv, '2,5'), 'CSV');
ok(!str_contains(sonuc_csv($an, [['s5' => '=HYPERLINK("x")']]), ';=HYP'), 'CSV formül saldırısı etkisiz');

// Yetki
ok(anket_yetkili($ayse, $an) && !anket_yetkili(uye_al(kanuni_uye_id('mehmet.k')), $an), 'Sonuçları yalnızca sahibi görür');
ok(anket_yetkili(['id' => 'x', 'kanuni_yetki' => 'admin'], $an), 'Site yöneticisi görür');
ok(site_yoneticisi(uye_al(kanuni_uye_id('hoca.b'))), 'Hoca anket yöneticisi');
ok(!site_yoneticisi(uye_al(kanuni_uye_id('mehmet.k'))) && !site_yoneticisi($ayse), 'Asistan yönetici değil');
$yaz('.htyoneticiler.php', ['KanuniAdmin' => ['hash' => password_hash('Adm-1', PASSWORD_DEFAULT), 'yetki' => 'basasistan', 'isim' => '', 'ilk' => false]]);
$ka = kanuni_giris('kanuniadmin', 'Adm-1');
ok($ka && site_yoneticisi($ka) && asistan_degil($ka) && !profil_eksik($ka), 'Kanuniadmin hesabı yönetici, asistan sayılmaz');
ok(str_contains(soru_alanlari($an, ['s1' => 'Erkek'], ['s3' => 'Bu soru zorunlu.']), 'value="Erkek" checked'), 'Form önceki yanıtı korur');
anket_sil($an['id']);
ok(anket_al($an['id']) === null && !is_file(yanit_yolu($an['id'])), 'Silinen anketin yanıtları da silinir');

// Google Form aktarma (sayfadaki FB_PUBLIC_LOAD_DATA_ yapısıyla örnek)
$fb = [null, ["Asistanlara kısa anket.", [
    [101, "Cinsiyet", null, 2, [[1001, [["Kadın"], ["Erkek"], ["", null, null, null, 1]], 1]]],
    [102, "Hangi rotasyonlar?", null, 4, [[1002, [["Dahiliye"], ["Pediatri"]], 0]]],
    [103, "Yorgunluk", "Son bir ay", 5, [[1003, [["1"], ["2"], ["3"], ["4"], ["5"]], 1, ["Hiç", "Çok"]]]],
    [104, "Memnuniyet", null, 5, [[1004, [["0"], ["1"], ["2"], ["3"], ["4"], ["5"], ["6"], ["7"], ["8"], ["9"], ["10"]], 0, ["", ""]]]],
    [105, "Bölüm 2", null, 8, null],
    [106, "Görüşleriniz", null, 1, [[1006, null, 0]]],
    [107, "Nöbet tablosu", null, 7, [[1007, [["Pzt"]], 0]]],
    [108, "Belge yükleyin", null, 13, [[1008, null, 0]]],
    [109, "Doğum tarihi", null, 9, [[1009, null, 0]]],
    [110, "Kurum", null, 3, [[1010, [["EAH"], ["Üniversite"]], 1]]],
], null, null, null, null, null, null, "Tükenmişlik Anketi"], "/forms", "Tükenmişlik Anketi (Yanıtlar)"];
$html = '<html><script>var FB_PUBLIC_LOAD_DATA_ = ' . json_encode($fb, JSON_UNESCAPED_UNICODE) . ';</script></html>';
[$g, $atlanan] = google_form_coz($html);
ok(is_array($g) && $g['baslik'] === 'Tükenmişlik Anketi' && $g['aciklama'] === 'Asistanlara kısa anket.', 'Google Form başlık ve açıklama');
ok(count($g['sorular']) === 7 && $atlanan === ['Nöbet tablosu', 'Belge yükleyin'], 'Tablo ve dosya atlanır, bölüm başlığı soru sayılmaz: ' . json_encode($atlanan, JSON_UNESCAPED_UNICODE));
ok($g['sorular'][0] === ['metin' => 'Cinsiyet', 'zorunlu' => true, 'tur' => 'tek', 'secenekler' => ['Kadın', 'Erkek', 'Diğer']], '"Diğer" seçeneği');
ok($g['sorular'][2]['tur'] === 'olcek' && $g['sorular'][2]['sol'] === 'Hiç' && $g['sorular'][2]['metin'] === 'Yorgunluk (Son bir ay)', '1–5 ölçek');
ok($g['sorular'][3]['tur'] === 'tek' && count($g['sorular'][3]['secenekler']) === 11, '0–10 ölçek tek seçime döner');
ok($g['sorular'][5]['tur'] === 'kisa' && $g['sorular'][6]['tur'] === 'tek', 'Tarih kısa metin, açılır liste tek seçim');
[$h] = anket_denetle(['baslik' => $g['baslik'], 'aciklama' => $g['aciklama'], 'sorular' => json_encode($g['sorular'], JSON_UNESCAPED_UNICODE)]);
ok($h === [], 'Aktarılan anket denetimden geçer: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
ok(google_form_coz('<html>giriş</html>')[0] === null, 'Sorusu okunamayan sayfa hata verir');
ok(google_form_adresi_gecerli('https://forms.gle/abc') && google_form_adresi_gecerli('https://docs.google.com/forms/d/e/x/viewform'), 'Google Form adresleri');
ok(!google_form_adresi_gecerli('http://docs.google.com/forms/x') && !google_form_adresi_gecerli('https://docs.google.com/document/d/x')
   && !google_form_adresi_gecerli('https://evil.com/forms/x') && !google_form_adresi_gecerli('https://docs.google.com.evil.com/forms/x'), 'Başka adresler reddedilir');
ok(google_form_getir('https://127.0.0.1/forms/')[0] === null, 'Yerel adrese istek atılmaz');

// Hesapsız (herkese açık) anket
[$h, $th] = anket_denetle(['erisim' => 'herkes'] + $taslak);
ok($h === [] && $th['erisim'] === 'herkes' && $th['hedef']['iller'] === [], 'Herkese açık ankette hedef kitle uygulanmaz');
ok(anket_denetle($taslak)[1]['erisim'] === 'uye', 'Varsayılan: hesabı olan asistanlar');
$ah = anket_ekle($th + ['sahip' => $u['id'], 'durum' => 'yayinda', 'yanit' => 0]);
ok(herkese_acik($ah) && hedef_disi(uye_al(kanuni_uye_id('hoca.b')), $ah) === null && hedef_disi(['il' => 'Rize'] + $ayse, $ah) === null, 'Herkes doldurabilir');
ok(yanit_kaydet(null, $ah, ['s1' => 'Kadın', 's3' => 3]) === true && yanit_kaydet(null, $ah, ['s1' => 'Erkek', 's3' => 2]) === true, 'Hesapsız yanıt kaydedilir');
ok(count(yanitlar($ah['id'])) === 2 && (int)anket_al($ah['id'])['yanit'] === 2, 'Hesapsız yanıtlar sayılır');
ok(!in_array($ah['id'], cerez_doldu(), true), 'Çerez başta boş');
cerez_doldu_ekle($ah['id']); ok(in_array($ah['id'], cerez_doldu(), true), 'Çereze eklenir');
$_COOKIE[DOLDU_CEREZ] = 'x.' . $ah['id'] . '.<script>'; ok(cerez_doldu() === [$ah['id']], 'Çerezdeki geçersiz değerler atılır');
ok(str_contains(hedef_ozet($ah), 'hesap gerekmez'), 'Hedef özeti');

// Kişiye özel tek kullanımlık bağlantılar
[$h, $td] = anket_denetle(['erisim' => 'davet'] + $taslak);
ok($h === [] && $td['erisim'] === 'davet' && $td['hedef']['yillar'] === [], 'Davetli ankette hedef kitle yok');
$ad = anket_ekle($td + ['sahip' => $u['id'], 'durum' => 'yayinda', 'yanit' => 0]);
ok(davetli($ad) && herkese_acik($ad) && !doldurabilir($ayse, $ad), 'Davetli anket listede görünmez');
$kodlar = davet_uret($ad['id'], 3);
ok(count($kodlar) === 3 && davet_gecerli_kod($kodlar[0]), '3 bağlantı üretilir');
$ad = anket_al($ad['id']);
ok(davet_durumu($ad, $kodlar[0]) === 'bos' && davet_durumu($ad, 'ffffffffffff') === 'yok' && davet_durumu($ad, '../x') === 'yok', 'Bağlantı durumu');
ok(davet_kullan($ad['id'], $kodlar[0]) === true && davet_kullan($ad['id'], $kodlar[0]) === false, 'Bağlantı bir kez kullanılır');
ok(davet_durumu(anket_al($ad['id']), $kodlar[0]) === 'kullanildi' && davet_durumu(anket_al($ad['id']), $kodlar[1]) === 'bos', 'Diğer bağlantılar etkilenmez');
ok(str_contains(davet_adresi($ad, $kodlar[1]), 'doldur.php?a=' . $ad['id'] . '&d=' . $kodlar[1]), 'Bağlantı adresi');
ok(count(davet_uret($ad['id'], 9999)) === 500 && count(anket_al($ad['id'])['davetler']) === 503, 'Tek seferde en çok 500');

// Paylaşılan bağlantıdan girişe dönüş
$_SERVER['SCRIPT_FILENAME'] = '/x/doldur.php'; $_GET['a'] = 'abcdef0123';
donus_kaydet(); ok(donus_al() === 'doldur.php?a=abcdef0123' && donus_al() === './', 'Girişten sonra paylaşılan ankete dönülür, bir kez');
$_GET['a'] = '../evil'; donus_kaydet(); ok(donus_al() === './', 'Geçersiz dönüş adresi kaydedilmez');
$_SESSION['donus'] = 'https://evil.com/'; ok(donus_al() === './', 'Dış adrese dönülmez');
$_SERVER['SCRIPT_FILENAME'] = __FILE__; unset($_GET['a']);
ok(anket_paylas_adresi(['id' => 'abcdef0123']) === 'https://kanuniah.tr/anket/doldur.php?a=abcdef0123', 'Paylaşma adresi');

echo "anket: tüm testler geçti\n";
