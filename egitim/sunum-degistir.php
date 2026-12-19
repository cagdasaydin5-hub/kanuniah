<?php
// Sunumu değiştir: kütüphanedeki bir sunumun dosyasını yeni sürümüyle değiştirir (giriş gerekli).
//   sunum-degistir.php?p=<Tür klasörü>/<dosya>  → form
//   POST → yeni dosya aynı adla yazılır (uzantı değişirse yalnızca uzantı), dizin kaydı güncellenir.
// Silme yok: eski sürüm Çöp kutusuna taşınır; geri alma ve kalıcı silme yalnızca yöneticide (yonetim.php?cop=1).
// Asistan seminer, makale, olgu ve ASM sunumlarını değiştirebilir; hoca sunumları ve rehberler yalnızca yöneticide.
require __DIR__ . '/ortak.php';
require __DIR__ . '/sunum-oku.php';
giris_sart();
arsiv_hazirla();

const SD_KUTUP = ARSIV . '/Kütüphane';
const SD_JSON = SD_KUTUP . '/.kutuphane.json';
const SD_UZ = ['pptx', 'ppsx', 'pdf'];
$KLASORLER = rol() === 'yonetici'
    ? ['Seminerler', 'Makale Sunumları', 'Olgu Sunumları', 'ASM Sunumları', 'Hoca Sunumları', 'Rehberler']
    : ['Seminerler', 'Makale Sunumları', 'Olgu Sunumları', 'ASM Sunumları'];

$nfc = function ($s) { return class_exists('Normalizer') ? Normalizer::normalize($s, Normalizer::FORM_C) : $s; };
$p = $nfc(trim(str_replace('\\', '/', (string)($_POST['p'] ?? $_GET['p'] ?? '')), '/'));
$parca = explode('/', $p);
$gecerli = count($parca) === 2 && in_array($parca[0], $KLASORLER, true) && $parca[1] !== '' && $parca[1][0] !== '.'
    && strpos($p, '..') === false && in_array(uzanti($p), SD_UZ, true) && is_file(SD_KUTUP . "/$p");
if (!$gecerli) {
    http_response_code(404);
    sayfa('Sunumu değiştir', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › <a href="kutuphane.php">Materyal kütüphanesi</a> › Sunumu değiştir</div>
    <h1>Sunum bulunamadı</h1>
    <p class="lede">Değiştirmek istediğiniz sunumu kütüphaneden yeniden seçin.</p>
  </div>
  <p><a class="chip" href="kutuphane.php">‹ Materyal kütüphanesi</a></p>');
    exit;
}
$tam = SD_KUTUP . "/$p";

$dizin = is_file(SD_JSON) ? (json_decode(file_get_contents(SD_JSON), true) ?: []) : [];
$kayit = null; foreach ($dizin as $x) if ($nfc($x['path'] ?? '') === $p) { $kayit = $x; break; }
$baslik = $kayit['title'] ?? preg_replace('/\.[^.]*$/u', '', $parca[1]);

$hata = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $hata[] = 'Dosya sunucu sınırını aştı (' . ini_get('post_max_size') . '). Sunumu küçültün (görselleri sıkıştırın) ya da PDF olarak kaydedin.';
    } else {
        csrf_dogrula();
        $f = $_FILES['f'] ?? null; $okunan = null; $uz = '';
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $hata[] = 'Yeni sunum dosyasını seçin.';
        elseif ($f['error'] !== UPLOAD_ERR_OK) $hata[] = 'Dosya yüklenemedi (en çok ' . ini_get('upload_max_filesize') . '). Görselleri sıkıştırıp tekrar deneyin.';
        else {
            $uz = uzanti($f['name']);
            if (!in_array($uz, SD_UZ, true)) $hata[] = 'Yalnızca PowerPoint (.pptx, .ppsx) ya da PDF yüklenebilir.';
            else {
                try { $okunan = sunum_oku($f['tmp_name'], $uz); } catch (Throwable $e) { $hata[] = $e->getMessage(); }
            }
        }
        if ($okunan && sha1_file($f['tmp_name']) === sha1_file($tam)) $hata[] = 'Seçtiğiniz dosya kütüphanedekiyle aynı.';

        if ($okunan && !$hata) {
            $yeni = $parca[0] . '/' . preg_replace('/\.[^.]*$/u', '', $parca[1]) . ".$uz";
            if ($yeni !== $p && file_exists(SD_KUTUP . "/$yeni")) $hata[] = 'Bu adla başka bir dosya var; yöneticiye haber verin.';
        }

        if ($okunan && !$hata) {
            $kilit = fopen(SD_KUTUP . '/.kutuphane.lock', 'c');
            flock($kilit, LOCK_EX);
            $cop = COP . '/' . date('Ymd-His') . '.' . b64e("Kütüphane/$p");
            $tamam = false;
            if (@rename($tam, $cop)) {
                if (move_uploaded_file($f['tmp_name'], SD_KUTUP . "/$yeni")) {
                    $tamam = true;
                    $dizin = is_file(SD_JSON) ? (json_decode(file_get_contents(SD_JSON), true) ?: []) : [];
                    foreach ($dizin as &$x) {
                        if ($nfc($x['path'] ?? '') !== $p) continue;
                        $x['path'] = $yeni; $x['orig'] = son_ad($f['name']); $x['size'] = filesize(SD_KUTUP . "/$yeni");
                        $x['slides'] = $okunan['sayfa']; $x['keywords'] = anahtar_kelimeler($okunan['slaytlar']);
                        $x['sha1'] = sha1_file(SD_KUTUP . "/$yeni"); $x['updated'] = date('c'); $x['updated_by'] = rol();
                    }
                    unset($x);
                    @copy(SD_JSON, SD_KUTUP . '/.kutuphane.onceki.json');
                    $gec = SD_JSON . '.tmp';
                    if (file_put_contents($gec, json_encode($dizin, JSON_UNESCAPED_UNICODE)) !== false) @rename($gec, SD_JSON);
                } else {
                    @rename($cop, $tam);
                }
            }
            flock($kilit, LOCK_UN); fclose($kilit);
            if ($tamam) {
                $_SESSION['sd_tamam'] = $baslik;
                header('Location: sunum-degistir.php?tamam=1&p=' . rawurlencode($yeni));
                exit;
            }
            $hata[] = 'Dosya kaydedilemedi; yöneticiye haber verin.';
        }
    }
}

$kutu = '';
if (isset($_GET['tamam']) && isset($_SESSION['sd_tamam'])) {
    unset($_SESSION['sd_tamam']);
    $kutu = '<div class="callout" role="status"><p><b>Sunum güncellendi.</b> Kütüphanede ve akademik programda artık yeni dosya açılır.</p>'
        . '<p><a class="chip" href="kutuphane.php">Kütüphaneye dön</a></p></div>';
} elseif ($hata) {
    $kutu = '<div class="callout" role="alert"><p><b>Sunum değiştirilmedi.</b></p><ul>'
        . implode('', array_map(function ($u) { return '<li>' . e($u) . '</li>'; }, $hata)) . '</ul></div>';
}

$bilgi = array_filter([$kayit['presenter'] ?? '', !empty($kayit['advisor']) ? 'Danışman: ' . danisman_duzgun($kayit['advisor']) : '',
    $kayit['year'] ?? '', boyut(filesize($tam)), 'son değişiklik ' . tarih(filemtime($tam))]);
sayfa('Sunumu değiştir', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › <a href="kutuphane.php">Materyal kütüphanesi</a> › Sunumu değiştir</div>
    <h1>Sunumu değiştir</h1>
    <p class="lede">Sunumun güncel hâlini yükleyin. Kütüphanedeki kayıt ve bağlantılar aynı kalır, yalnızca dosya yenilenir.</p>
  </div>' . $kutu . '
  <article class="kitap">
    <a class="kitap-ad" href="dosyalar.php?d=' . rawurlencode("Kütüphane/$p") . '" target="_blank" rel="noopener">' . e($baslik) . '</a>
    <div class="meta"><span class="kitap-bilgi">' . e(implode(' · ', $bilgi)) . '</span></div>
  </article>
  <form method="post" enctype="multipart/form-data" class="sunum-form">
    <input type="hidden" name="t" value="' . csrf() . '">
    <input type="hidden" name="p" value="' . e($p) . '">
    <div class="fields col">
      <label class="fld">Yeni sunum dosyası <input type="file" name="f" accept=".pptx,.ppsx,.pdf" required>
        <small class="hint">PowerPoint ya da PDF · en çok ' . e(ini_get('upload_max_filesize')) . '</small></label>
    </div>
    <p><button class="chip" type="submit"><b>Değiştir</b></button></p>
  </form>
  <p><a class="chip" href="kutuphane.php">‹ Materyal kütüphanesi</a></p>');
