<?php
// Akademik program: haftalık seminer, makale ve olgu sunumu takvimi (giriş gerekli).
//   akademik.php           → tablo (veri sayfaya gömülü)
//   akademik.php?indir=1   → yüklenen özgün Excel
//   #wa                    → telefon görme yetkisi olanlara sıradaki sunumlar için WhatsApp hatırlatma bağlantıları (whatsapp-motor.php)
//   POST is=yukle          → yönetici yeni Excel yükler; okunur, temizlenir, arsiv/.akademik.json'a yazılır
// Veri depoda değil, yalnızca sunucuda durur (egitim/arsiv/.akademik.json ve .akademik.xlsx).
require __DIR__ . '/ortak.php';
require __DIR__ . '/akademik-oku.php';
giris_sart();
arsiv_hazirla();

const AK_JSON = ARSIV . '/.akademik.json';
const AK_XLSX = ARSIV . '/.akademik.xlsx';

if (isset($_GET['indir'])) {
    if (!is_file(AK_XLSX)) { dur(404, 'Excel dosyası yok.'); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode('Akademik Program.xlsx'));
    header('Content-Length: ' . filesize(AK_XLSX));
    header('Cache-Control: private, no-store');
    readfile(AK_XLSX);
    exit;
}

$mesaj = ''; $uyari = []; $ul = '';
// WhatsApp hatırlatmalarında kişinin hitap adını kaydeder (ör. "Huriye Sena Şengül" → "Sena"). JSON döner.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['is'] ?? '') === 'hitap') {
    header('Content-Type: application/json; charset=utf-8');
    if (!asistan_listesi_yetkisi() || !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['t'] ?? ''))) { http_response_code(403); echo '{"ok":false}'; exit; }
    require_once __DIR__ . '/whatsapp-motor.php';
    echo json_encode(['ok' => wa_hitap_kaydet((string)($_POST['ad'] ?? ''), (string)($_POST['hitap'] ?? ''))]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && rol() === 'yonetici' && ($_POST['is'] ?? '') === 'yukle') {
    csrf_dogrula();
    $f = $_FILES['f'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) $mesaj = 'Dosya alınamadı.';
    elseif (uzanti($f['name']) !== 'xlsx') $mesaj = 'Yalnızca .xlsx dosyası yüklenebilir.';
    else {
        try {
            $d = akademik_oku($f['tmp_name']);
            $d['guncelleme'] = time();
            $d['kaynak'] = son_ad($f['name']);
            if (file_put_contents(AK_JSON, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX) === false || !move_uploaded_file($f['tmp_name'], AK_XLSX)) {
                $mesaj = 'Kaydedilemedi; sunucu yazma iznini kontrol edin.';
            } else {
                $mesaj = 'Program güncellendi: ' . count($d['haftalar']) . ' hafta.';
                $uyari = $d['uyari'];
            }
        } catch (Throwable $e) {
            $mesaj = 'Excel okunamadı: ' . $e->getMessage();
        }
    }
}

$veri = is_file(AK_JSON) ? file_get_contents(AK_JSON) : 'null';
// "Eklenmeyen sunumlar" için kütüphanedeki asistan sunumlarının kısa listesi (sunan, tür, tarih).
$kj = ARSIV . '/Kütüphane/.kutuphane.json';
$kut = [];
$ilk = ($veri !== 'null') ? (json_decode($veri, true)['haftalar'][0]['tarih'] ?? '') : '';
$ilk = $ilk ? date('Y-m-d', strtotime("$ilk -30 days")) : date('Y-m-d', strtotime('-1 year'));
foreach ((is_file($kj) ? (json_decode(file_get_contents($kj), true) ?: []) : []) as $x) {
    if (!in_array($x['type'] ?? '', ['Seminer', 'Makale Sunumu', 'Olgu Sunumu', 'Hoca Sunumu'], true)) continue;
    // Tarihsiz kayıtlar (elle eklenen eski dosyalar) yalnızca yılıyla gelir; aynı yılda aynı kişi + tür eşleşirse eklenmiş sayılır.
    $t = ($x['date'] ?? '') ?: substr((string)($x['added'] ?? ''), 0, 10);
    if ($t === '' && preg_match('/^\d{4}$/', (string)($x['year'] ?? ''))) $t = $x['year'];
    if ($t >= substr($ilk, 0, strlen($t))) $kut[] = [$x['presenter'] ?? '', $x['type'], $t, $x['path'] ?? '', $x['title'] ?? ''];
}
$gun = is_file(AK_JSON) ? (json_decode($veri, true)['guncelleme'] ?? 0) : 0;
$yon = '';
if (rol() === 'yonetici') {
    $ul = $uyari ? '<ul>' . implode('', array_map(function ($u) { return '<li>' . e($u) . '</li>'; }, $uyari)) . '</ul><small>Gerekirse Excel\'de düzeltip yeniden yükleyin.</small>' : '';
    $yon = '<div class="yonetim-ust"><form method="post" enctype="multipart/form-data"><input type="hidden" name="t" value="' . csrf() . '">'
        . '<b>Programı güncelle</b><input type="file" name="f" accept=".xlsx" required><button class="chip" name="is" value="yukle">Yükle</button>'
        . '<small>Kliniğin akademik program Excel\'i (.xlsx). Yüklenen dosya mevcut programın yerine geçer; ad yazımları ve bilinen yazım hataları kendiliğinden düzeltilir.</small></form></div>';
}
// WhatsApp hatırlatmaları: telefonları zaten görebilenlere (admin, başasistan, puantaj sorumlusu, hoca); diğerlerine numara gönderilmez.
$wa = '';
if (asistan_listesi_yetkisi() && $veri !== 'null') {
    require_once __DIR__ . '/puantaj-motor.php';
    require_once __DIR__ . '/liste-motor.php';
    require_once __DIR__ . '/whatsapp-motor.php';
    $waKisi = array_map(function ($s) { return [$s[0], $s[2]]; }, li_satirlar(pt_oku(), null, false, tum_ek_hesaplar()));
    $wa = wa_bolum(wa_liste(json_decode($veri, true), $waKisi, date('Y-m-d'), 4, wa_hitaplar()), csrf());
}
$kutu = $mesaj ? '<div class="callout" role="status"><p>' . e($mesaj) . '</p>' . $ul . '</div>' : '';

sayfa('Akademik program', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Akademik program</div>
    <h1 id="ak-baslik">Akademik program</h1>
    <p class="lede" id="ak-ust"></p>
  </div>' . $kutu . '
  <section class="kat kural kural-acik" id="kurallar">
    <div class="kural-bas"><b>Sunum kuralları</b><span class="c">Süre, hazırlık, biçim</span></div>
    <div class="kural-ic">
      ' . metin('akademik.kurallar', '
      <p><span class="ak-et">Süre</span> Olgu 5 dk · Makale 10 dk · Seminer 25 dk</p>
      <p><span class="ak-et">Hazırlık</span> Sunum tarihinden en az 2 hafta önce danışman hocayla iletişime geçilir. Sunum en az 1 hafta önce, derste sunulabilecek şekilde tam hazır olur.</p>
      <p><span class="ak-et">Biçim</span> Başlık, punto ve düzen sunum boyunca tutarlı olur. Yazı tipi Times New Roman, satır aralığı 1,5. Kapak başlığı 36, başlıklar 24, metin 22–24, tablo içi 11–12 punto.</p>
      <p><a href="./?k=sablonlar">Sunum şablonları</a> bu biçimde hazırdır. Hocaların sene başı sunumları ve <a href="kutuphane.php">materyal kütüphanesi</a> örnek olarak kullanılabilir.</p>
      ', 'blok', 'Sunum kuralları') . '
      <p class="kural-form"><a class="chip" href="dl.php?d=Seminer-Degerlendirme-Formu.docx" download><b>Seminer değerlendirme formu</b> (.docx) · indir</a><span class="c">Trabzon Üniversitesi Tıp Fakültesi, Tıpta Uzmanlık Öğrencileri için; seminer sonrası doldurulur.</span></p>
    </div>
  </section>
  <div id="ak-sira"></div>' . $wa . '
  <div id="ak-eksik"></div>
  <div class="bar">
    <label class="search" for="q"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input id="q" type="search" placeholder="Konu ya da kişi: ör. diyabet, tiroid, Vatansever" autocomplete="off"></label>
    <div class="ak-filtre">
      <div class="chips" id="ak-donem" aria-label="Dönem"></div>
      <label class="ak-kisi">Kişi <select id="ak-kisi"><option value="">Herkes</option></select></label>
      <span class="count" id="count"></span>
    </div>
  </div>
  <div id="ak-gorev"></div>
  <div id="ak-tablo" class="ak-tablo"><p class="empty">' . ($veri === 'null' ? 'Program henüz yüklenmedi.' : 'Yükleniyor…') . '</p></div>
  <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a> <a class="chip" href="calisma.php">Çalışma listesi</a>' . (is_file(AK_XLSX) ? ' <a class="chip" href="akademik.php?indir=1">Excel\'i indir</a>' : '') . ($gun ? ' <span class="muted">Son güncelleme: ' . e(tarih($gun)) . '</span>' : '') . '</p>
  ' . $yon . '
  <script type="application/json" id="ak-veri">' . str_replace('</', '<\/', $veri) . '</script>
  <script type="application/json" id="ak-kutuphane">' . str_replace('</', '<\/', json_encode($kut, JSON_UNESCAPED_UNICODE)) . '</script>
  <script src="../assets/akademik.js" defer></script>');
