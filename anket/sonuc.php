<?php
// Anket sonuçları (sahibi ve site yöneticisi): soru soru özet ve CSV indirme (sonuc.php?a=<id>&csv=1).
// SONUC_ENAZ yanıt gelmeden hiçbir şey gösterilmez; az yanıtta kimin ne dediği tahmin edilebilir.
require __DIR__ . '/ortak.php';
$u = giris_sart();
$a = anket_al((string)($_GET['a'] ?? ''));
if (!$a || !anket_yetkili($u, $a) || !in_array($a['durum'] ?? '', ['yayinda', 'kapali'], true)) {
    http_response_code(404); sayfa('Bulunamadı', '<p class="callout">Anket bulunamadı.</p><p><a href="./">Anketler</a></p>');
}
$yanitlar = yanitlar($a['id']);
$n = count($yanitlar);
$ust = '<div class="page-head"><div class="eyebrow"><a href="./">Anketler</a> · <a href="anket.php?a=' . e($a['id']) . '">Anket</a></div>'
     . '<h1>' . e($a['baslik']) . '</h1><p class="lede">' . $n . ' yanıt · ' . e(durum_etiketi($a)) . '</p></div>';
if ($n < SONUC_ENAZ)
    sayfa('Sonuçlar', $ust . '<p class="callout">Sonuçlar en az ' . SONUC_ENAZ . ' yanıt geldiğinde görünür. Böylece az yanıtta kimin ne dediği tahmin edilemez.</p>');

if (isset($_GET['csv'])) {
    $ad = preg_replace('/[^a-z0-9]+/', '-', kucuk(strtr($a['baslik'], ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u'])));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="anket-' . trim(substr($ad, 0, 50), '-') . '.csv"');
    header('Cache-Control: no-store');
    echo sonuc_csv($a, $yanitlar);
    exit;
}

$sayi = function ($x) { return $x === null ? '—' : str_replace('.', ',', (string)round($x, 2)); };
$cubuk = function ($sayim, $toplam) {
    $h = '<table class="sonuc-tablo">';
    foreach ($sayim as $k => $v) {
        $y = $toplam ? round($v * 100 / $toplam) : 0;
        $h .= '<tr><td>' . e($k) . '</td><td class="cubuk"><span style="width:' . $y . '%"></span></td><td class="mono">' . $v . ' (%' . $y . ')</td></tr>';
    }
    return $h . '</table>';
};
$oz = sonuc_ozet($a, $yanitlar);
$govde = '';
foreach ($a['sorular'] as $i => $s) {
    $o = $oz[$s['id']];
    $govde .= '<section class="sonuc-soru"><h2>' . ($i + 1) . '. ' . e($s['metin']) . '</h2><p class="muted">' . e(SORU_TURLERI[$s['tur']]) . ' · ' . $o['n'] . ' yanıt</p>';
    if ($s['tur'] === 'tek') $govde .= $cubuk($o['sayim'], $o['n']);
    elseif ($s['tur'] === 'coklu') $govde .= $cubuk($o['sayim'], $o['n']) . '<p class="muted">Yüzdeler bu soruyu yanıtlayanlara göre; toplam %100\'ü geçebilir.</p>';
    elseif ($s['tur'] === 'olcek') {
        $etiket = [];
        foreach ($o['sayim'] as $k => $v) $etiket[$k . ($k === 1 && $s['sol'] !== '' ? ' · ' . $s['sol'] : '') . ($k === 5 && $s['sag'] !== '' ? ' · ' . $s['sag'] : '')] = $v;
        $govde .= $cubuk($etiket, $o['n']) . '<p>Ortalama: <b>' . $sayi($o['ort']) . '</b></p>';
    } elseif ($s['tur'] === 'sayi')
        $govde .= '<p>Ortalama <b>' . $sayi($o['ort']) . '</b> · ortanca <b>' . $sayi($o['ortanca']) . '</b> · en az ' . $sayi($o['enaz']) . ' · en çok ' . $sayi($o['encok']) . '</p>';
    else {
        $m = $o['metinler'];
        $govde .= $m ? '<ul class="metin-yanitlar">' . implode('', array_map(function ($x) { return '<li>' . nl2br(e($x)) . '</li>'; }, $m)) . '</ul>' : '';
    }
    $govde .= '</section>';
}
sayfa('Sonuçlar', $ust . '<p class="chips"><a class="chip" href="sonuc.php?a=' . e($a['id']) . '&amp;csv=1">CSV indir</a></p>' . $govde);
