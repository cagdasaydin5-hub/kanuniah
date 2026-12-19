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

echo "anket: tüm testler geçti\n";
