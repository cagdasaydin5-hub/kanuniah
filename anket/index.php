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
            if ($r[0] === 'tamam') { oturum_ac($r[1]); header('Location: ' . (profil_eksik($r[1]) ? 'profil.php' : './')); exit; }
            if ($r[0] === 'dogrulanmadi') {
                $_SESSION['bekleyen'] = $r[1]['id'];
                $hata = 'E-posta adresiniz henüz doğrulanmadı. Gelen kutunuzdaki (gerekirse istenmeyen klasöründeki) bağlantıya tıklayın.';
            } elseif ($r[0] === 'kilitli') {
                $hata = 'Çok sayıda hatalı deneme. ' . $r[1] . ' dakika sonra yeniden deneyin ya da şifrenizi yenileyin.';
            }
        } elseif ($k !== '') {
            $u = kanuni_giris($k, $s);
            if ($u) { oturum_ac($u); header('Location: ' . (profil_eksik($u) ? 'profil.php' : './')); exit; }
        }
        if ($hata === '') { sleep(1); $hata = 'E-posta (ya da Kanuni kullanıcı adı) veya şifre hatalı.'; }
    }
}

$u = ben();
if ($u) {
    if (profil_eksik($u)) { header('Location: profil.php'); exit; }
    $yil = asistanlik_yili($u['baslangic'] ?? '');
    $rozet = ($u['kaynak'] ?? '') === 'kanuni' ? '<span class="rozet">Kanuni EAH hesabı</span>'
           : (kurumsal_eposta($u['eposta'] ?? '') ? '<span class="rozet">Kurumsal e-posta</span>' : '');
    $kim = e($u['ad']) . ' ' . $rozet . '<br><span class="muted">' . e($u['kurum']) . ' · ' . e($u['il'])
         . ($yil ? ' · ' . $yil . '. yıl asistan' : '') . '</span>';
    sayfa('Anketler', '
<div class="page-head"><div class="eyebrow">Aile hekimliği asistanları</div><h1>Anketler</h1>
<p class="lede">' . $kim . '</p>
<p class="chips"><a class="chip" href="profil.php">Profil</a> <a class="chip" href="./?cikis=1">Çıkış</a></p></div>
<p class="callout">Henüz yayında anket yok.</p>');
}

$tekrar = !empty($_SESSION['bekleyen']) && $hata !== '' && str_contains($hata, 'doğrulanmadı')
    ? '<button type="submit" name="islem" value="tekrar" class="chip" formnovalidate>Doğrulama e-postasını yeniden gönder</button>' : '';
sayfa('Giriş', '
<form class="giris" method="post" action="./" autocomplete="on">
  <div class="eyebrow">Aile hekimliği asistanları</div>
  <h1>Anketler</h1>
  <p class="sub">Anket açmak ve doldurmak için giriş yapın.</p>
  ' . kutu_hata($hata) . kutu_tamam($bilgi) . csrf_alan() . '
  <label>E-posta<input name="k" type="text" autocomplete="username" autocapitalize="none" required autofocus></label>
  <label>Şifre<input name="s" type="password" autocomplete="current-password" required></label>
  <button type="submit" class="btn">Giriş yap</button>
  ' . $tekrar . '
  <p class="sub" style="font-size:14px">Kanuni EAH asistanları Eğitim kullanıcı adı ve şifresiyle girer.</p>
  <p class="sub" style="font-size:14px"><a href="kayit.php">Hesap aç</a> · <a href="sifre.php">Şifremi unuttum</a></p>
</form>');
