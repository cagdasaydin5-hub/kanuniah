<?php
// Oryantasyon: yeni başlayan asistanların ilk 4 haftası ve oryantasyon sunumları (giriş gerekli).
//   Bloklar: Evde Sağlık + GETAT (2 hafta), Obezite Polikliniği (1 hafta), Aşı ve Aile Hekimliği Polikliniği (1 hafta).
//   Sıra kişiye göre otomatik seçilir: bir poliklinikte aynı gün en fazla POL_SINIR kişi.
//   Yönetici bir kişinin sırasını elle de sabitleyebilir; sabit sıralar önce yerleşir, otomatikler başlangıç tarihine göre dizilir.
// Veri depoda değil, sunucuda durur: egitim/arsiv/.oryantasyon.json. Sunumlar: egitim/arsiv/Oryantasyon/.
if (!defined('PT_TEST_MOD')) {
    require __DIR__ . '/ortak.php';
    giris_sart();
    arsiv_hazirla();
}

const OR_JSON = ARSIV . '/.oryantasyon.json';
const OR_KLASOR = 'Oryantasyon';
const POL_SINIR = 2;
const BLOK = [
    'E' => ['ad' => 'Evde Sağlık + GETAT', 'hafta' => 2, 'sinir' => 0],
    'O' => ['ad' => 'Obezite Polikliniği', 'hafta' => 1, 'sinir' => POL_SINIR],
    'A' => ['ad' => 'Aşı ve Aile Hekimliği Polikliniği', 'hafta' => 1, 'sinir' => POL_SINIR],
];
const SIRALAR = ['EOA', 'EAO', 'OEA', 'AEO', 'OAE', 'AOE']; // ilki varsayılan

if (!defined('PT_TEST_MOD') && !is_dir(tam_yol(OR_KLASOR))) @mkdir(tam_yol(OR_KLASOR), 0755, true);

function or_oku() { $d = is_file(OR_JSON) ? json_decode(file_get_contents(OR_JSON), true) : null; return is_array($d) ? $d + ['kisiler' => []] : ['kisiler' => []]; }
function or_yaz($d) { $d['guncelleme'] = time(); return file_put_contents(OR_JSON, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false; }
function gun_ekle($ymd, $n) { return date('Y-m-d', strtotime(sprintf("%s %+d day", $ymd, $n))); }

// Bir sıranın bloklarını tarihleriyle çıkar: [[kod, bas, son(dahil)], …]
function bloklar($bas, $sira) {
    $out = []; $t = $bas;
    foreach (str_split($sira) as $k) { $n = BLOK[$k]['hafta'] * 7; $out[] = [$k, $t, gun_ekle($t, $n - 1)]; $t = gun_ekle($t, $n); }
    return $out;
}
// Aynı sırayı hafta hafta açar: [[kod, hafta başı, hafta sonu(dahil)], …] (2 haftalık blok iki satır olur)
function hafta_hafta($bas, $sira) {
    $out = [];
    foreach (bloklar($bas, $sira) as [$k, $b, $s]) {
        for ($t = $b; $t <= $s; $t = gun_ekle($t, 7)) $out[] = [$k, $t, min($s, gun_ekle($t, 6))];
    }
    return $out;
}
// Sınırlı birimlerde gün gün doluluk; $ekle verilirse sayar, yoksa aşımı döndürür.
function asim(&$dol, $bl, $ekle = false) {
    $a = 0;
    foreach ($bl as [$k, $b, $s]) {
        if (!BLOK[$k]['sinir']) continue;
        for ($t = $b; $t <= $s; $t = gun_ekle($t, 1)) {
            if (date('N', strtotime($t)) > 5) continue; // hafta sonu sayılmaz
            if ($ekle) $dol[$k][$t] = ($dol[$k][$t] ?? 0) + 1;
            else $a += max(0, ($dol[$k][$t] ?? 0) + 1 - BLOK[$k]['sinir']);
        }
    }
    return $a;
}
// Herkesin sırasını hesapla: sabitler önce, otomatikler başlangıç tarihine göre ilk uyan sırayı alır.
function planla($kisiler) {
    usort($kisiler, function ($x, $y) { return [$x['bas'], $x['ad']] <=> [$y['bas'], $y['ad']]; });
    $dol = [];
    foreach ($kisiler as &$k) if ($k['sira'] !== 'oto') { $k['hesap'] = $k['sira']; $k['asim'] = asim($dol, bloklar($k['bas'], $k['sira'])); asim($dol, bloklar($k['bas'], $k['sira']), true); }
    unset($k);
    foreach ($kisiler as &$k) {
        if ($k['sira'] !== 'oto') continue;
        $en = null;
        foreach (SIRALAR as $s) { $a = asim($dol, bloklar($k['bas'], $s)); if ($en === null || $a < $en[1]) $en = [$s, $a]; if ($a === 0) break; }
        $k['hesap'] = $en[0]; $k['asim'] = $en[1];
        asim($dol, bloklar($k['bas'], $en[0]), true);
    }
    unset($k);
    return $kisiler;
}
// İş günü sonu: blok hafta sonunda biterse önceki Cuma
function is_sonu($ymd) { while (date('N', strtotime($ymd)) > 5) $ymd = gun_ekle($ymd, -1); return $ymd; }
function t($ymd) { return tarih(strtotime($ymd)); }
function hafta_basi($ymd) { return gun_ekle($ymd, 1 - (int)date('N', strtotime($ymd))); }
function kisa_aralik($bas, $son) {
    $ay = ['', 'Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
    $t1 = strtotime($bas); $t2 = strtotime($son);
    $g1 = date('j', $t1); $a1 = $ay[(int)date('n', $t1)]; $y1 = date('Y', $t1);
    $g2 = date('j', $t2); $a2 = $ay[(int)date('n', $t2)]; $y2 = date('Y', $t2);
    if ($y1 === $y2 && $a1 === $a2) return "$g1 – $g2 $a2 $y2";
    if ($y1 === $y2) return "$g1 $a1 – $g2 $a2 $y2";
    return "$g1 $a1 $y1 – $g2 $a2 $y2";
}

// Hangi hafta kimler nerede: takvim haftaları (Pzt–Cuma) bazında özet
function haftalik_ozet($plan, $bugun) {
    if (!$plan) return [];
    $ilk = null; $son = null; $blokHarita = [];
    foreach ($plan as $i => $k) {
        $bl = bloklar($k['bas'], $k['hesap']);
        $blokHarita[$i] = $bl;
        foreach ($bl as [, $b, $s]) {
            if ($ilk === null || $b < $ilk) $ilk = $b;
            if ($son === null || $s > $son) $son = $s;
        }
    }
    $out = [];
    for ($pzt = hafta_basi($ilk); $pzt <= $son; $pzt = gun_ekle($pzt, 7)) {
        $cum = gun_ekle($pzt, 4);
        $pzr = gun_ekle($pzt, 6);
        $birimler = ['E' => [], 'O' => [], 'A' => []];
        foreach ($plan as $i => $k) {
            foreach ($blokHarita[$i] as [$kod, $b, $s]) {
                if (max($b, $pzt) <= min($s, $cum) && !in_array($k['ad'], $birimler[$kod], true)) {
                    $birimler[$kod][] = $k['ad'];
                }
            }
        }
        if (!$birimler['E'] && !$birimler['O'] && !$birimler['A']) continue;
        $durum = ($pzt <= $bugun && $bugun <= $pzr) ? 'simdi' : ($pzr < $bugun ? 'gecmis' : 'gelecek');
        $out[] = [
            'pzt' => $pzt,
            'cum' => $cum,
            'aralik' => kisa_aralik($pzt, $cum),
            'durum' => $durum,
            'birimler' => $birimler,
        ];
    }
    return $out;
}

// ---- Excel (.xlsx) çıktısı (eklentisiz, saf PHP OOXML) ----
function xlsx_xml($s) { return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function xlsx_col($i) {
    $c = '';
    for ($n = $i; $n >= 0; $n = intdiv($n, 26) - 1) $c = chr(65 + ($n % 26)) . $c;
    return $c;
}
function xlsx_sheet($baslik, $alt, $kolonlar, $satirlar) {
    $son = xlsx_col(count($kolonlar) - 1);
    $cols = '';
    foreach ($kolonlar as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . '<cols>' . $cols . '</cols><sheetData>'
        . '<row r="1" ht="24" customHeight="1"><c r="A1" t="inlineStr" s="1"><is><t>' . xlsx_xml($baslik) . '</t></is></c></row>'
        . '<row r="2" ht="18" customHeight="1"><c r="A2" t="inlineStr" s="2"><is><t>' . xlsx_xml($alt) . '</t></is></c></row>'
        . '<row r="3" ht="8" customHeight="1"/>';
    $r = 4;
    foreach ($satirlar as $sat) {
        $st = $sat['s'];
        $xml .= '<row r="' . $r . '"' . ($r === 4 ? ' ht="24" customHeight="1"' : '') . '>';
        foreach ($sat['v'] as $i => $val) {
            $ref = xlsx_col($i) . $r;
            $xml .= '<c r="' . $ref . '" t="inlineStr" s="' . $st . '"><is><t xml:space="preserve">' . xlsx_xml($val) . '</t></is></c>';
        }
        $xml .= '</row>';
        $r++;
    }
    $xml .= '</sheetData>'
        . '<mergeCells count="2"><mergeCell ref="A1:' . $son . '1"/><mergeCell ref="A2:' . $son . '2"/></mergeCells>'
        . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';
    return $xml;
}
function xlsx_zip($dosyalar) {
    $body = ''; $cd = ''; $off = 0; $cnt = 0;
    foreach ($dosyalar as $ad => $veri) {
        $crc = crc32($veri); $len = strlen($veri); $nlen = strlen($ad);
        $lh = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0, $crc, $len, $len, $nlen, 0) . $ad;
        $body .= $lh . $veri;
        $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0, $crc, $len, $len, $nlen, 0, 0, 0, 0, 0, $off) . $ad;
        $off += strlen($lh) + $len;
        $cnt++;
    }
    $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $cnt, $cnt, strlen($cd), $off, 0);
    return $body . $cd . $eocd;
}
function or_excel_uret($plan, $haftalar, $bugun) {
    $alt = 'Oluşturulma: ' . t($bugun);
    $durumAd = ['simdi' => 'Bu hafta', 'gelecek' => 'Planlandı', 'gecmis' => 'Tamamlandı'];

    // Sayfa 1: Haftalık Özet
    $hSatir = [['s' => 3, 'v' => ['Hafta', 'Durum', BLOK['E']['ad'], BLOK['O']['ad'], BLOK['A']['ad']]]];
    foreach ($haftalar as $h) {
        $st = $h['durum'] === 'simdi' ? 4 : ($h['durum'] === 'gecmis' ? 5 : 0);
        $hSatir[] = ['s' => $st, 'v' => [
            $h['aralik'],
            $durumAd[$h['durum']],
            $h['birimler']['E'] ? implode("\n", $h['birimler']['E']) : '—',
            $h['birimler']['O'] ? implode("\n", $h['birimler']['O']) : '—',
            $h['birimler']['A'] ? implode("\n", $h['birimler']['A']) : '—',
        ]];
    }
    $s1 = xlsx_sheet('Trabzon Kanuni EAH Aile Hekimliği — Oryantasyon Haftalık Özet', $alt, [26, 14, 32, 32, 36], $hSatir);

    // Sayfa 2: Kişi Bazlı Program
    $kSatir = [['s' => 3, 'v' => ['Ad Soyad', 'Resmi Başlangıç', 'Oryantasyon Başlangıcı', '1. Hafta', '2. Hafta', '3. Hafta', '4. Hafta', 'Durum']]];
    $aktif = []; $tamam = [];
    foreach ($plan as $k) {
        $bl = bloklar($k['bas'], $k['hesap']);
        $son = is_sonu(end($bl)[2]);
        $bitti = $son < $bugun;
        $huc = [];
        foreach (hafta_hafta($k['bas'], $k['hesap']) as [$kod, $b, $s]) $huc[] = BLOK[$kod]['ad'] . "\n" . kisa_aralik($b, is_sonu($s));
        $row = ['s' => $bitti ? 5 : 0, 'v' => [
            $k['ad'],
            t($k['resmi'] ?? $k['bas']),
            t($k['bas']),
            $huc[0] ?? '',
            $huc[1] ?? '',
            $huc[2] ?? '',
            $huc[3] ?? '',
            $bitti ? 'Tamamlandı' : 'Devam ediyor',
        ]];
        if ($bitti) $tamam[] = $row; else $aktif[] = $row;
    }
    foreach (array_merge($aktif, array_reverse($tamam)) as $r) $kSatir[] = $r;
    $s2 = xlsx_sheet('Trabzon Kanuni EAH Aile Hekimliği — Oryantasyon Kişi Bazlı Program', $alt, [24, 22, 22, 28, 28, 28, 28, 14], $kSatir);

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4">'
        . '<font><sz val="11"/><color rgb="FF1A1A1A"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="13"/><color rgb="FF1E4D3B"/><name val="Calibri"/></font>'
        . '<font><i/><sz val="10"/><color rgb="FF666666"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FF1E4D3B"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="4">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFE3EFEA"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F7F4"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>'
        . '<left style="thin"><color rgb="FFD6D1C7"/></left>'
        . '<right style="thin"><color rgb="FFD6D1C7"/></right>'
        . '<top style="thin"><color rgb="FFD6D1C7"/></top>'
        . '<bottom style="thin"><color rgb="FFD6D1C7"/></bottom>'
        . '<diagonal/>'
        . '</border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="6">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    return xlsx_zip([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="Haftalık Özet" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Kişi Bazlı Program" sheetId="2" r:id="rId2"/>'
            . '</sheets>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $s1,
        'xl/worksheets/sheet2.xml' => $s2,
    ]);
}
if (defined('PT_TEST_MOD')) return;

$mesaj = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && rol() === 'yonetici') {
    csrf_dogrula();
    $d = or_oku();
    $is = $_POST['is'] ?? '';
    if ($is === 'ekle') {
        $ad = trim(preg_replace('/\s+/u', ' ', $_POST['ad'] ?? ''));
        $resmi = $_POST['resmi'] ?? '';
        $bas = $_POST['bas'] ?? '';
        $sira = in_array($_POST['sira'] ?? '', SIRALAR, true) ? $_POST['sira'] : 'oto';
        if ($ad === '' || mb_strlen($ad) > 80) $mesaj = 'Ad girin.';
        elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $resmi) || !strtotime($resmi)) $mesaj = 'Resmi başlangıç tarihini seçin.';
        elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas) || !strtotime($bas)) $mesaj = 'Oryantasyon başlangıç tarihini seçin.';
        else { $d['kisiler'][] = ['id' => bin2hex(random_bytes(4)), 'ad' => $ad, 'resmi' => $resmi, 'bas' => $bas, 'sira' => $sira]; $mesaj = or_yaz($d) ? "$ad eklendi." : 'Kaydedilemedi.'; }
    } elseif ($is === 'sira' || $is === 'sil') {
        $id = $_POST['id'] ?? '';
        foreach ($d['kisiler'] as $i => $k) if ($k['id'] === $id) {
            if ($is === 'sil') { unset($d['kisiler'][$i]); $d['kisiler'] = array_values($d['kisiler']); $mesaj = "{$k['ad']} programdan çıkarıldı."; }
            else {
                if (isset($_POST['sira'])) {
                    $s = $_POST['sira'];
                    $d['kisiler'][$i]['sira'] = in_array($s, SIRALAR, true) ? $s : 'oto';
                }
                if (isset($_POST['resmi'])) {
                    $resmi = $_POST['resmi'];
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $resmi) && strtotime($resmi)) $d['kisiler'][$i]['resmi'] = $resmi;
                }
                $mesaj = "{$k['ad']} için kaydedildi.";
            }
            if (!or_yaz($d)) $mesaj = 'Kaydedilemedi.';
        }
    } elseif ($is === 'dosya_sil') {
        $f = basename((string)($_POST['f'] ?? ''));
        $yol = tam_yol(OR_KLASOR) . "/$f";
        if ($f === '' || $f[0] === '.' || !is_file($yol)) $mesaj = 'Dosya bulunamadı.';
        else {
            $cop = date('Ymd-His') . '.' . rtrim(strtr(base64_encode(OR_KLASOR . "/$f"), '+/', '-_'), '=');
            $mesaj = @rename($yol, COP . "/$cop") ? "Çöpe taşındı: $f (Dosya yönetimindeki çöp kutusundan geri alınabilir.)" : 'Silinemedi.';
        }
    } elseif ($is === 'yukle') {
        $f = $_FILES['f'] ?? null; $ok = 0; $red = [];
        foreach ((array)($f['name'] ?? []) as $i => $ad) {
            $temiz = ad_temizle(preg_replace('/[^\p{L}\p{N} ._\-(),;]+/u', ' ', $ad));
            if ($f['error'][$i] !== UPLOAD_ERR_OK) { $red[] = "$ad (boyut sınırı ya da yükleme hatası)"; continue; }
            if (!$temiz || !izinli_dosya($temiz)) { $red[] = "$ad (izin verilmeyen tür)"; continue; }
            $hedef = tam_yol(OR_KLASOR) . "/$temiz";
            for ($n = 2; is_file($hedef); $n++) $hedef = tam_yol(OR_KLASOR) . '/' . preg_replace('/(\.[^.]+)$/', " ($n)$1", $temiz);
            if (move_uploaded_file($f['tmp_name'][$i], $hedef)) $ok++; else $red[] = $ad;
        }
        $mesaj = "Yüklenen sunum: $ok" . ($red ? '. Yüklenemeyen: ' . implode(', ', $red) : '');
    }
}

$d = or_oku();
$plan = planla($d['kisiler']);
$bugun = date('Y-m-d');
$haftalar = haftalik_ozet($plan, $bugun);

if (isset($_GET['excel'])) {
    $xlsx = or_excel_uret($plan, $haftalar, $bugun);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="oryantasyon-' . $bugun . '.xlsx"');
    header('Content-Length: ' . strlen($xlsx));
    header('Cache-Control: no-store');
    echo $xlsx;
    exit;
}

$yon = rol() === 'yonetici';
$sec = function ($secili) {
    $h = '<option value="oto"' . ($secili === 'oto' ? ' selected' : '') . '>Otomatik</option>';
    foreach (SIRALAR as $s) $h .= '<option value="' . $s . '"' . ($secili === $s ? ' selected' : '') . '>' . e(implode(' → ', array_map(function ($k) { return BLOK[$k]['ad']; }, str_split($s)))) . '</option>';
    return $h;
};

$kisaBlok = ['E' => 'Evde Sağlık', 'O' => 'Obezite', 'A' => 'Aşı ve AH'];
$siraMenu = function ($id, $secili) use ($kisaBlok) {
    $secenekler = ['oto' => 'Otomatik (otomatik yerleştir)'];
    foreach (SIRALAR as $s) {
        $secenekler[$s] = implode(' → ', array_map(function ($k) use ($kisaBlok) { return $kisaBlok[$k]; }, str_split($s)));
    }
    $butonlar = '';
    foreach ($secenekler as $val => $et) {
        $aktif = $secili === $val;
        $butonlar .= '<button type="submit" name="sira" value="' . e($val) . '"' . ($aktif ? ' class="secili"' : '') . '>'
            . ($aktif ? '✓ ' : '') . e($et) . '</button>';
    }
    return '<details class="or-menu"><summary class="chip">Çalışacağı yer ▾</summary>'
        . '<form method="post" class="or-menu-ic"><input type="hidden" name="t" value="' . csrf() . '">'
        . '<input type="hidden" name="id" value="' . e($id) . '"><input type="hidden" name="is" value="sira">'
        . $butonlar . '</form></details>';
};

// Kişi bazlı program satırları
$suren = ''; $biten = ''; $uyari = [];
foreach ($plan as $k) {
    $bl = bloklar($k['bas'], $k['hesap']);
    $son = is_sonu(end($bl)[2]);
    $hucre = '';
    foreach (hafta_hafta($k['bas'], $k['hesap']) as $i => [$kod, $b, $s]) {
        $su = $b <= $bugun && $bugun <= $s;
        $metin = '<span class="ak-et">' . ($i + 1) . '. hafta</span>' . e(BLOK[$kod]['ad']) . '<br><small class="muted">' . e(t($b)) . ' – ' . e(t(is_sonu($s))) . '</small>';
        $hucre .= '<td>' . ($su ? "<b>$metin</b>" : $metin) . '</td>';
    }
    if ($k['asim']) $uyari[] = $k['ad'];
    $resmi_t = $k['resmi'] ?? $k['bas'];
    $resmiHucre = $yon
        ? '<td><div>' . e(t($resmi_t)) . '</div><form method="post" class="or-tarih-form"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="id" value="' . e($k['id']) . '"><input type="hidden" name="is" value="sira"><input type="date" name="resmi" value="' . e($resmi_t) . '" aria-label="Resmi başlangıç tarihini değiştir" onchange="this.form.submit()"></form></td>'
        : '<td>' . e(t($resmi_t)) . '</td>';
    $islem = $yon
        ? '<td class="or-islem">' . $siraMenu($k['id'], $k['sira']) . '</td>'
          . '<td class="or-sil"><form method="post"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="id" value="' . e($k['id']) . '"><button class="chip sil" name="is" value="sil" onclick="return confirm(\'' . e(addslashes($k['ad'])) . ' programdan çıkarılsın mı?\')">Sil</button></form></td>'
        : '';
    $satir = '<tr' . ($son < $bugun ? ' class="done"' : '') . '><td><b>' . e($k['ad']) . '</b>' . ($k['asim'] ? ' <small class="or-uyari">(poliklinik sınırı aşılıyor)</small>' : '') . '</td>' . $resmiHucre . $hucre . $islem . '</tr>';
    if ($son < $bugun) $biten = $satir . $biten; else $suren .= $satir;
}
$bas = '<thead><tr><th>Ad</th><th>Resmi başlangıç</th><th>1. hafta</th><th>2. hafta</th><th>3. hafta</th><th>4. hafta</th>' . ($yon ? '<th>Sıra</th><th></th>' : '') . '</tr></thead>';
$tablo = $suren !== '' ? '<div class="tablewrap or-progwrap"><table class="asi">' . $bas . '<tbody>' . $suren . '</tbody></table></div>' : '<p class="empty">Şu an oryantasyonda kimse yok.</p>';
$eski = $biten !== '' ? '<details class="kat"><summary><b>Tamamlananlar</b></summary><div class="tablewrap or-progwrap"><table class="asi">' . $bas . '<tbody>' . $biten . '</tbody></table></div></details>' : '';

// Haftalık özet satırları (hangi hafta kimler nerede)
$hSatirOlustur = function ($h) {
    $cls = $h['durum'] === 'simdi' ? ' class="siradaki"' : ($h['durum'] === 'gecmis' ? ' class="gecmis"' : '');
    $etiket = $h['durum'] === 'simdi' ? ' <span class="or-etiket">Bu hafta</span>' : '';
    $tds = '<td class="ak-t"><b>' . e($h['aralik']) . '</b>' . $etiket . '</td>';
    foreach (['E', 'O', 'A'] as $kod) {
        $liste = $h['birimler'][$kod];
        $sinirAsimi = BLOK[$kod]['sinir'] > 0 && count($liste) > BLOK[$kod]['sinir'];
        $ic = $liste ? e(implode(', ', $liste)) . ($sinirAsimi ? ' <small class="or-uyari">(sınır aşımı)</small>' : '') : '<span class="muted">—</span>';
        $tds .= '<td data-k="' . e(BLOK[$kod]['ad']) . '"' . (!$liste ? ' class="bos"' : '') . '>' . $ic . '</td>';
    }
    return '<tr' . $cls . '>' . $tds . '</tr>';
};
$hAktif = ''; $hGecmis = ''; $hGecmisSayi = 0;
foreach ($haftalar as $h) {
    if ($h['durum'] === 'gecmis') { $hGecmis = $hSatirOlustur($h) . $hGecmis; $hGecmisSayi++; }
    else $hAktif .= $hSatirOlustur($h);
}
$hBas = '<thead><tr><th>Hafta</th><th>' . e(BLOK['E']['ad']) . '</th><th>' . e(BLOK['O']['ad']) . '</th><th>' . e(BLOK['A']['ad']) . '</th></tr></thead>';
$haftaTablo = $hAktif !== ''
    ? '<div class="tablewrap"><table class="asi ak or-hafta">' . $hBas . '<tbody>' . $hAktif . '</tbody></table></div>'
    : '<p class="empty">Önümüzdeki haftalar için planlanmış oryantasyon yok.</p>';
$haftaGecmis = $hGecmis !== ''
    ? '<details class="kat"><summary><b>Geçmiş haftalar</b><span class="c">' . $hGecmisSayi . ' hafta</span></summary><div class="tablewrap"><table class="asi ak or-hafta">' . $hBas . '<tbody>' . $hGecmis . '</tbody></table></div></details>'
    : '';
$excelBtn = $plan ? '<a class="chip" href="?excel=1">Excel indir (.xlsx)</a>' : '';

// Sunumlar (üstte, Kısaca işleyiş ile aynı kutuda)
[, $dosyalar] = listele(OR_KLASOR);
$sun = '';
foreach ($dosyalar as $f) {
    $r = OR_KLASOR . "/$f";
    $sun .= '<tr><td><a href="dosyalar.php?d=' . rawurlencode($r) . '">' . e(preg_replace('/\.[^.]+$/', '', $f)) . '</a></td><td class="mono">' . e(strtoupper(uzanti($f))) . ' · ' . boyut(filesize(tam_yol($r))) . '</td><td><a href="dosyalar.php?d=' . rawurlencode($r) . '&amp;indir=1">indir</a>' . ($yon ? ' <form method="post" style="display:inline"><input type="hidden" name="t" value="' . csrf() . '"><input type="hidden" name="f" value="' . e($f) . '"><button class="chip" name="is" value="dosya_sil" onclick="return confirm(\'' . e(addslashes($f)) . ' silinsin mi? Çöp kutusundan geri alınabilir.\')">sil</button></form>' : '') . '</td></tr>';
}
$sun = $sun !== '' ? '<div class="tablewrap"><table class="asi dosya"><tbody>' . $sun . '</tbody></table></div>' : '<p class="empty">Henüz sunum eklenmedi.</p>';
$sunSayi = count($dosyalar);
$ustOzet = 'Ders, mesai, birimler, izin' . ($sunSayi ? ' · ' . $sunSayi . ' sunum' : '');

$form = '';
if ($yon) {
    $form = '<div class="yonetim-ust">'
        . '<form method="post"><input type="hidden" name="t" value="' . csrf() . '"><b>Yeni başlayan ekle</b>'
        . '<input name="ad" placeholder="Ad Soyad" required maxlength="80">'
        . '<label class="al">Resmi başlangıç<input type="date" name="resmi" required aria-label="Resmi başlangıç tarihi"></label>'
        . '<label class="al">Oryantasyon başlangıcı<input type="date" name="bas" required aria-label="Oryantasyon başlangıç tarihi"></label>'
        . '<select name="sira" aria-label="Sıra">' . $sec('oto') . '</select><button class="chip" name="is" value="ekle">Ekle</button>'
        . '<small>Resmi başlangıç asistanlığın başladığı tarihtir; oryantasyon programı farklı bir günde başlayabilir. Otomatik sırada bir poliklinikte aynı gün en fazla ' . POL_SINIR . ' kişi olur; sırayı elle de seçebilirsiniz.</small></form>'
        . '<form method="post" enctype="multipart/form-data"><input type="hidden" name="t" value="' . csrf() . '"><b>Sunum yükle</b>'
        . '<input type="file" name="f[]" multiple required><button class="chip" name="is" value="yukle">Yükle</button>'
        . '<small>Silmek ya da yeniden adlandırmak için <a href="yonetim.php?y=' . rawurlencode(OR_KLASOR) . '">klasörü yönetin</a>.</small></form></div>';
}
$kutu = $mesaj ? '<p class="callout" role="status">' . e($mesaj) . '</p>' : '';
$uy = $uyari && $yon ? '<p class="callout">Poliklinik sınırı aşılıyor: ' . e(implode(', ', $uyari)) . '. Başlangıç tarihini ya da sırayı değiştirin.</p>' : '';

sayfa('Oryantasyon', '
  <div class="page-head">
    <div class="eyebrow"><a href="./">Eğitim</a> › Oryantasyon</div>
    <h1>Oryantasyon</h1>
    <p class="lede">Kliniğe yeni başlayan asistanların 4 haftalık uyum eğitimi: 2 hafta Evde Sağlık ve GETAT, 1 hafta Obezite Polikliniği, 1 hafta Aşı ve Aile Hekimliği Polikliniği. Sıra kişiye göre değişir; bir poliklinikte aynı hafta en fazla 2 kişi olur.</p>
  </div>' . $kutu . $uy . '
  <details class="kat kural" open>
    <summary><b>Kısaca işleyiş ve sunumlar</b><span class="c">' . e($ustOzet) . '</span></summary>
    <div class="or-ust">
      <div class="kural-ic">
        <h3>Kısaca işleyiş</h3>
        <p><span class="ak-et">Ders</span> Salı 08.30, yemekhane yanındaki salon. Katılım zorunludur, yoklama alınır.</p>
        <p><span class="ak-et">Mesai</span> 08.00–08.30 başlar, 16.00\'da biter; bazı birimler 08.00\'de başlar. Öğle arası 12.00–13.00.</p>
        <p><span class="ak-et">Birimler</span> Evde Sağlık, YAŞAM ve GETAT: Kaşüstü, acilin karşısındaki konteynerler. Aşı, Aile Hekimliği ve Sigara Bırakma poliklinikleri: hastane zemin kat. Obezite Merkezi: Numune.</p>
        <p><span class="ak-et">Rotasyon</span> Uyum eğitiminden sonra çalışmaya Evde Sağlık\'ta başlanır; asistanlığın ilk 6 ayı burada geçer ve bu sürede rotasyon yazılmaz. Sonrasında rotasyonlar kıdem sırasına göre planlanır.</p>
        <p><span class="ak-et">İzin</span> Yıllık izin akademik takvim dışında (15 Haziran–15 Eylül), tek seferde ve en fazla 15 gün kullanılır.</p>
      </div>
      <div class="or-sunum">
        <h3>Oryantasyon sunumları</h3>
        ' . $sun . '
      </div>
    </div>
  </details>
  <div class="or-baslik"><h2>Haftalık özet</h2>' . $excelBtn . '</div>' . $haftaTablo . $haftaGecmis . '
  <h2>Kişi bazlı program</h2>' . $tablo . $eski . '
  <p class="ak-alt"><a class="chip" href="./">‹ Eğitim</a> <a class="chip" href="calisma.php">Çalışma listesi</a>' . ($excelBtn ? ' ' . $excelBtn : '') . '</p>
  ' . $form . '
  <script>document.addEventListener("click",function(e){document.querySelectorAll("details.or-menu[open]").forEach(function(d){if(!d.contains(e.target))d.open=false;});});</script>');
