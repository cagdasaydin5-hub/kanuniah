<?php
// Anket bölümü giriş sayfası. Oturum açıksa anketler sayfası, değilse giriş formu.
// Giriş: e-posta + şifre (kayıtlı üye) ya da Kanuni EAH Eğitim kullanıcı adı + şifre.
require __DIR__ . '/ortak.php';

if (isset($_GET['cikis'])) { oturum_kapat(); header('Location: ./'); exit; }

$hata = ''; $bilgi = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (($_POST['islem'] ?? '') === 'tekrar') {
        // Doğrulanmamış hesaba doğrulama e-postasını yeniden gönder (giriş denemesinde şifresi doğru çıkmış hesap).
        $u = is_string($_SESSION['bekleyen'] ?? null) ? uye_al($_SESSION['bekleyen']) : null;
        if ($u && empty($u['dogrulandi'])) {
            $g = dogrulama_gonder($u);
            $bilgi = $g === null ? 'Az önce e-posta gönderildi; birkaç dakika sonra yeniden deneyin.'
                   : ($g ? 'Doğrulama e-postası yeniden gönderildi.' : 'E-posta gönderilemedi; daha sonra yeniden deneyin.');
        }
    } else {
        $k = trim((string)($_POST['k'] ?? ''));
        $s = (string)($_POST['s'] ?? '');
        if (str_contains($k, '@')) {
            $r = uye_giris($k, $s);
            if ($r[0] === 'tamam') { oturum_ac($r[1]); header('Location: ' . (profil_eksik($r[1]) ? 'profil.php' : donus_al())); exit; }
            if ($r[0] === 'dogrulanmadi') {
                $_SESSION['bekleyen'] = $r[1]['id'];
                $hata = 'E-posta adresiniz henüz doğrulanmadı. Gelen kutunuzdaki (gerekirse istenmeyen klasöründeki) bağlantıya tıklayın.';
            } elseif ($r[0] === 'kilitli') {
                $hata = 'Çok sayıda hatalı deneme. ' . $r[1] . ' dakika sonra yeniden deneyin ya da şifrenizi yenileyin.';
            }
        } elseif ($k !== '') {
            $u = kanuni_giris($k, $s);
            if ($u) { oturum_ac($u); header('Location: ' . (profil_eksik($u) ? 'profil.php' : donus_al())); exit; }
        }
        if ($hata === '') { sleep(1); $hata = 'E-posta (ya da Kanuni kullanıcı adı) veya şifre hatalı.'; }
    }
}

$u = ben();
if ($u) {
    if (profil_eksik($u)) { header('Location: profil.php'); exit; }
    $yil = asistan_degil($u) ? null : asistanlik_yili($u['baslangic'] ?? '');
    $rozet = site_yoneticisi($u) ? '<span class="rozet">Anket yöneticisi</span>' : (($u['kaynak'] ?? '') === 'kanuni' ? '<span class="rozet">Kanuni EAH hesabı</span>'
           : (kurumsal_eposta($u['eposta'] ?? '') ? '<span class="rozet">Kurumsal e-posta</span>' : ''));
    $kim = e($u['ad']) . ' ' . $rozet . '<br><span class="muted">' . e($u['kurum']) . ' · ' . e($u['il'])
         . ($yil ? ' · ' . $yil . '. yıl asistan' : '') . '</span>';
    $tum = anketler();
    uasort($tum, function ($x, $y) { return ($y['yayin'] ?? $y['olusturma'] ?? 0) <=> ($x['yayin'] ?? $x['olusturma'] ?? 0); });
    $sahip_adi = function ($a) { $s = uye_al($a['sahip'] ?? ''); return $s ? $s['ad'] . ' · ' . $s['kurum'] : ''; };

    // Doldurulabilecekler
    $acik = array_filter($tum, function ($a) use ($u) { return doldurabilir($u, $a); });
    $liste = '';
    foreach ($acik as $a)
        $liste .= '<li><a href="doldur.php?a=' . e($a['id']) . '"><b>' . e($a['baslik']) . '</b></a><br><span class="muted">'
            . e($sahip_adi($a)) . ' · ' . count($a['sorular']) . ' soru'
            . (($a['bitis'] ?? '') !== '' ? ' · son gün ' . e(tarih_tr($a['bitis'])) : '') . '</span></li>';
    $doldurulan = count(array_filter($u['doldurdu'] ?? [], function ($id) use ($tum) { return isset($tum[$id]); }));
    if (asistan_degil($u)) $bolum1 = '<p class="callout">Anketleri asistanlar doldurur. Siz anket açabilir, onay sırasını yönetebilirsiniz.</p>';
    else $bolum1 = '<h2>Doldurabileceğiniz anketler</h2>'
        . ($liste !== '' ? '<ul class="anket-liste">' . $liste . '</ul>' : '<p class="callout">Şu an size uygun, doldurmadığınız anket yok.</p>')
        . ($doldurulan ? '<p class="muted">Doldurduğunuz anket: ' . $doldurulan . '</p>' : '');

    // Kendi anketleri
    $benim = array_filter($tum, function ($a) use ($u) { return anket_sahibi($u, $a); });
    $bolum2 = '<h2>Anketlerim</h2><p><a class="btn-kucuk" href="olustur.php">Yeni anket</a></p>'
        . ($benim ? anket_tablosu($benim, $u) : '<p class="muted">Henüz anket açmadınız. Açtığınız anket yönetici onayından sonra hedef kitlenize görünür.</p>');

    // Anket yöneticisi (ana yönetici, hocalar, Kanuniadmin): onay sırası ve diğer anketler
    $bolum3 = '';
    if (site_yoneticisi($u)) {
        $sira = array_filter($tum, function ($a) { return ($a['durum'] ?? '') === 'onayda'; });
        uasort($sira, function ($x, $y) { return ($x['gonderim'] ?? 0) <=> ($y['gonderim'] ?? 0); });
        $diger = array_filter($tum, function ($a) use ($u) { return !anket_sahibi($u, $a) && in_array($a['durum'] ?? '', ['yayinda', 'kapali'], true); });
        $bolum3 = '<h2>Onay bekleyenler</h2>' . ($sira ? anket_tablosu($sira, $u, $sahip_adi) : '<p class="muted">Onay bekleyen anket yok.</p>')
            . ($diger ? '<h2>Diğer anketler</h2>' . anket_tablosu($diger, $u, $sahip_adi) : '');
    }
    sayfa('Anketler', '
<div class="page-head"><div class="eyebrow">Aile hekimliği asistanları</div><h1>Anketler</h1>
<p class="lede">' . $kim . '</p>
<p class="chips"><a class="chip" href="kilavuz.php">Kullanma kılavuzu</a> <a class="chip" href="profil.php">Profil</a> <a class="chip" href="./?cikis=1">Çıkış</a></p></div>
' . kutu_tamam(flas_al()) . '<div class="anket-bolum">' . $bolum1 . $bolum2 . $bolum3 . '</div>');
}

$tekrar = !empty($_SESSION['bekleyen']) && $hata !== '' && str_contains($hata, 'doğrulanmadı')
    ? '<button type="submit" name="islem" value="tekrar" class="chip" formnovalidate>Doğrulama e-postasını yeniden gönder</button>' : '';
sayfa('Giriş', '
<form class="giris" method="post" action="./" autocomplete="on">
  <div class="eyebrow">Aile hekimliği asistanları</div>
  <h1>Anketler</h1>
  <p class="sub">' . (!empty($_SESSION['donus']) ? 'Size gönderilen anketi doldurmak için giriş yapın ya da hesap açın; ardından anket açılır.' : 'Anket açmak ve doldurmak için giriş yapın.') . '</p>
  ' . kutu_hata($hata) . kutu_tamam($bilgi) . csrf_alan() . '
  <label>E-posta<input name="k" type="text" autocomplete="username" autocapitalize="none" required autofocus></label>
  <label>Şifre<input name="s" type="password" autocomplete="current-password" required></label>
  <button type="submit" class="btn">Giriş yap</button>
  ' . $tekrar . '
  <p class="sub" style="font-size:14px">Kanuni EAH asistanları Eğitim kullanıcı adı ve şifresiyle girer.</p>
  <p class="sub" style="font-size:14px"><a href="kayit.php">Hesap aç</a> · <a href="sifre.php">Şifremi unuttum</a></p>
  <p class="sub" style="font-size:14px"><a href="kilavuz.php">Kullanma kılavuzu</a></p>
</form>');
