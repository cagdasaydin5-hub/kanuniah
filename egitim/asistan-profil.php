<?php
// Asistan profili: bir asistan hakkında puantaj, profil formu, rotasyon, izin, sunum ve (yetkiliyse) tez özeti tek sayfada.
// Erişim: admin, başasistan ve hoca herkesinkini; bireysel asistan yalnızca kendisininkini görür (liste-motor.php: li_profil_yetkisi).
// Yalnızca okur; hiçbir veriyi değiştirmez. Başkasının profilini açmak erişim kaydına yazılır (kim, ne zaman, hedef kimlik; TC/telefon yazılmaz).
require __DIR__ . '/ortak.php';
require_once __DIR__ . '/puantaj-motor.php';
require_once __DIR__ . '/liste-motor.php';
require_once __DIR__ . '/tez-motor.php';
giris_sart();
header('Cache-Control: private, no-store');

$d = pt_oku();
$ben = asistan_sayilir() ? pt_oturum_kisisi($d) : null;
$id = (string)($_GET['id'] ?? '');
if ($id === '' && $ben) $id = (string)$ben['id'];
if (!li_profil_yetkisi(asistan_profil_herkes(), (string)($ben['id'] ?? ''), $id)) { http_response_code(403); exit('Bu profili görme yetkiniz yok.'); }
$a = null;
foreach ($d['asistanlar'] as $x) if ((string)$x['id'] === $id) { $a = $x; break; }
if (!$a) { http_response_code(404); exit('Asistan bulunamadı.'); }
$kendi = $ben && (string)$ben['id'] === $id;
if (!$kendi) li_log('profil görüntüledi', 1, $id);

$bugun = date('Y-m-d');
$tr = fn($t) => $t !== '' && $t !== null ? pt_tarih_tr($t) : '—';
$yok = '<span class="muted">—</span>';
$p = $a['profil'] ?? [];
$birim = li_birim($d, $a, $bugun, li_calisma());
$bas = (string)($a['baslangic'] ?? '');
$bitis = tz_egitim_bitis($bas);
$tel = ($p['telefon'] ?? '') !== '' ? pt_telefon_goster($p['telefon']) : '';

$satir = fn($k, $v) => '<tr><th scope="row">' . e($k) . '</th><td>' . ($v !== '' ? e($v) : $yok) . '</td></tr>';
$kimlik = '<table class="asi"><tbody>'
    . $satir('Ad soyad', (string)$a['ad'])
    . $satir('Kullanıcı adı', (string)($a['kullanici'] ?? ''))
    . $satir('T.C. kimlik no', (string)($a['tc'] ?? ''))
    . $satir('Telefon', $tel)
    . $satir('Şu an bulunduğu yer', $birim)
    . $satir('Başlangıç tarihi', $bas !== '' ? pt_tarih_tr($bas) : '')
    . $satir('Planlanan bitiş (36 ay)', $bitis !== '' ? pt_tarih_tr($bitis) : '')
    . $satir('Durum', ($a['durum'] ?? 'aktif') === 'ayrildi' ? 'Ayrıldı' : 'Aktif')
    . '</tbody></table>';

// Rotasyonlar
$il = pt_kisi_ilerleme($d, $bugun)[$id] ?? null;
$durumAd = ['tamam' => 'Tamamlandı', 'aktif' => 'Şu an', 'planli' => 'Planlı', 'bekliyor' => 'Henüz yok'];
$rotHtml = '';
if ($il) {
    foreach ($il['rotasyonlar'] as $kod => $rd) {
        $tarih = [];
        foreach ($rd['kayitlar'] as $k) $tarih[] = pt_tarih_tr($k['bas']) . ' – ' . pt_tarih_tr($k['bitis']);
        $rotHtml .= '<tr><td>' . e(PT_ROTASYONLAR[$kod]['ad']) . '</td><td>' . (int)$rd['hedef_ay'] . ' ay</td><td>' . e($durumAd[$rd['durum']] ?? $rd['durum'])
            . '</td><td>' . ($tarih ? e(implode('; ', $tarih)) : '—') . '</td></tr>';
    }
    foreach ($il['diger_rot'] as $k) {
        $rotHtml .= '<tr><td>' . e((string)($k['bolum'] ?? 'Diğer')) . '</td><td>—</td><td>Diğer</td><td>' . e(pt_tarih_tr($k['bas']) . ' – ' . pt_tarih_tr($k['bitis'])) . '</td></tr>';
    }
}
$rotOzet = $il ? $il['tamam_sayi'] . ' / ' . count(PT_ROTASYONLAR) . ' zorunlu rotasyon tamam · ' . (int)$il['asm_gun'] . ' gün Eğitim ASM' : '';

// İzinler
$izHtml = '';
foreach ($d['izinler'] as $iz) {
    if (($iz['kisi_id'] ?? '') !== $id) continue;
    $izHtml .= '<tr><td>' . e(PT_IZIN_KODLARI[$iz['kod']] ?? (string)$iz['kod']) . '</td><td>' . e(pt_tarih_tr($iz['bas']) . ' – ' . pt_tarih_tr($iz['bitis']))
        . '</td><td>' . (($iz['durum'] ?? 'onayli') === 'onayli' ? 'Onaylı' : 'Bekliyor') . '</td></tr>';
}

// Sunumlar
$dizin = is_file(ARSIV . '/Kütüphane/.kutuphane.json') ? (json_decode(file_get_contents(ARSIV . '/Kütüphane/.kutuphane.json'), true) ?: []) : [];
$program = is_file(ARSIV . '/.akademik.json') ? (json_decode(file_get_contents(ARSIV . '/.akademik.json'), true) ?: []) : [];
$su = li_sunumlar((string)$a['ad'], $dizin, $program, $bugun);
$planHtml = '';
foreach ($su['plan'] as $s) {
    $durum = $s['eklendi'] ? 'Eklendi' : ($s['gecmis'] ? 'Eklenmedi' : 'Bekliyor');
    $planHtml .= '<tr><td>' . e($tr($s['tarih'])) . '</td><td>' . e($s['tur']) . '</td><td>' . e($s['konu'] !== '' ? $s['konu'] : '—') . '</td><td><b>' . e($durum) . '</b></td></tr>';
}
$ekHtml = '';
foreach ($su['eklenen'] as $s) $ekHtml .= '<tr><td>' . e($tr($s['tarih'])) . '</td><td>' . e($s['tur']) . '</td><td>' . e($s['baslik']) . '</td></tr>';

// Tez: mevcut tez kuralı korunur, yalnızca erişimi olan (kendisi, danışman hoca, admin) görür
$tezHtml = '';
$kim = tz_kim($d);
$t = tz_tez(tz_oku(), $id);
if ($kim && tz_erisim($kim, $t, $id)) {
    $dnm = tz_hoca_hesaplari();
    $adlar = array_map(fn($k) => $dnm[$k] ?? $k, $t['danismanlar']);
    $tezHtml = '<table class="asi"><tbody>' . $satir('Konu', (string)$t['konu']) . $satir('Danışman(lar)', implode(', ', $adlar))
        . $satir('Teslim', $t['teslim'] !== '' ? pt_tarih_tr($t['teslim']) : '') . $satir('Sonuç', TZ_SONUCLAR[$t['sonuc']] ?? '') . '</tbody></table>'
        . '<p><a class="chip" href="tez.php' . ($kim['rol'] === 'asistan' ? '' : '?a=' . rawurlencode($id)) . '">Tez sayfası ›</a></p>';
} else {
    $tezHtml = '<p class="muted">Tez bilgisi yalnızca asistanın kendisine, danışman hocalarına ve admine açıktır.</p>';
}

$ts = (int)($p['tarih'] ?? 0);
$not = $ts > 100000 ? 'Profil formu son güncelleme: ' . date('d.m.Y', $ts) . '.' : ($p ? '' : 'Asistan profil formunu henüz doldurmamış.');
$tablo = fn($baslik, $kafa, $gov, $bos) => '<h2>' . e($baslik) . '</h2>' . ($gov !== '' ? '<div class="tablewrap"><table class="asi"><thead><tr><th>' . implode('</th><th>', array_map('e', $kafa)) . '</th></tr></thead><tbody>' . $gov . '</tbody></table></div>' : '<p class="muted">' . e($bos) . '</p>');

sayfa('Asistan profili: ' . $a['ad'], '
<style>.tablewrap{overflow-x:auto}.asi th[scope=row]{text-align:left;width:14em}</style>
<div class="page-head"><div class="eyebrow"><a href="./">Eğitim</a>' . (asistan_profil_herkes() ? ' › <a href="asistan-listesi.php">Asistan listesi</a>' : '') . ' › Profil</div>
  <h1>' . e($a['ad']) . '</h1>
  <p class="lede">Kişisel veri içerir; yalnızca asistanın kendisine, başasistana, hocalara ve admine açıktır.' . ($kendi ? '' : ' Bu sayfayı açmanız erişim kaydına yazıldı.') . ' ' . e($not) . '</p></div>
<h2>Kimlik ve iletişim</h2>' . $kimlik
 . $tablo('Rotasyonlar' . ($rotOzet !== '' ? ' — ' . $rotOzet : ''), ['Rotasyon', 'Süre', 'Durum', 'Tarihler'], $rotHtml, 'Rotasyon kaydı yok.')
 . $tablo('Akademik programdaki sunumları', ['Tarih', 'Tür', 'Konu', 'Durum'], $planHtml, 'Akademik programda adına sunum görünmüyor.')
 . $tablo('Kütüphaneye eklediği sunumlar', ['Tarih', 'Tür', 'Başlık'], $ekHtml, 'Henüz sunum eklememiş.')
 . '<p class="muted">Sunumlar sunan adına göre eşleştirilir; ad farklı yazılmışsa sunum "eklenmedi" görünebilir.</p>'
 . $tablo('İzinler ve raporlar', ['Tür', 'Tarih', 'Durum'], $izHtml, 'İzin kaydı yok.')
 . '<h2>Tez</h2>' . $tezHtml
 . '<p><a class="chip" href="' . (asistan_profil_herkes() ? 'asistan-listesi.php' : './') . '">‹ Geri</a></p>');
