<?php
// Oryantasyon planlama motoru: sıra/blok hesabı, haftalık özet, Excel ve puantajdan otomatik oryantasyon listesi.
// oryantasyon.php, index.php (ana sayfada asistanın kendi haftası) ve testler tarafından yüklenir; doğrudan açılamaz.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'oryantasyon-motor.php') { http_response_code(403); exit; }

const OR_JSON = ARSIV . '/.oryantasyon.json';
const OR_KLASOR = 'Oryantasyon';
const POL_SINIR = 2;
const BLOK = [
    'E' => ['ad' => 'Evde Sağlık + GETAT', 'hafta' => 2, 'sinir' => 0],
    'O' => ['ad' => 'Obezite Polikliniği', 'hafta' => 1, 'sinir' => POL_SINIR],
    'A' => ['ad' => 'Aşı ve Aile Hekimliği Polikliniği', 'hafta' => 1, 'sinir' => POL_SINIR],
];
const SIRALAR = ['EOA', 'EAO', 'OEA', 'AEO', 'OAE', 'AOE']; // ilki varsayılan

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

// ---- Puantajdan otomatik oryantasyon ----
// Puantaj kaydında başlangıç tarihi olan aktif asistan, başlangıçtan itibaren ilk 4 hafta (28 gün) oryantasyonda sayılır
// ve süre bitince kendiliğinden listeden (aktif tablodan) çıkar. Kaynak: profil formu, yeni asistan ekleme ya da hesaplar/puantaj.
// Elle eklenen kişiler (arsiv/.oryantasyon.json › kisiler) aynen korunur; aynı ad elle de varsa elle kayıt geçerlidir.
// Yönetici otomatik bir kişiyi 'haric' listesine alarak çıkarabilir (geri alınabilir); sırasını oto_ayar ile sabitleyebilir.
const OR_GUN = 28;                 // ilk 4 hafta
const OR_ONCE = 90;                // bitmiş otomatik kayıtlar "Tamamlananlar"da bu kadar gün görünür
const OR_ILERI = 60;               // başlangıcı bu kadar gün içinde olan gelecek asistanlar "Planlandı" olarak yerleşir

// Otomatik adaylar: [['id' => 'p-<puantaj id>', 'ad', 'resmi', 'bas', 'sira', 'oto' => true, 'haric' => bool], …]
function or_oto_adaylar($d, $pd, $bugun) {
    $haric = array_flip((array)($d['haric'] ?? []));
    $ayar = (array)($d['oto_ayar'] ?? []);
    $elle = [];
    foreach ($d['kisiler'] as $k) $elle[kat_katla($k['ad'] ?? '')] = true;
    $alt = gun_ekle($bugun, -(OR_GUN + OR_ONCE));
    $ust = gun_ekle($bugun, OR_ILERI);
    $out = [];
    foreach ($pd['asistanlar'] ?? [] as $a) {
        if (($a['durum'] ?? 'aktif') === 'ayrildi') continue;
        $resmi = (string)($a['baslangic'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $resmi) || !strtotime($resmi)) continue;
        // Program takvim haftasına oturur: hafta ortasında başlayanın 1. haftası, başlangıcından sonraki ilk Pazartesi'dir
        // (Pazartesi başlayan o gün başlar); böylece tüm kişilerin haftaları aynı tarihlere denk gelir.
        $bas = date('N', strtotime($resmi)) == 1 ? $resmi : gun_ekle($resmi, 8 - (int)date('N', strtotime($resmi)));
        // Yönetici oryantasyon başlangıcını elle değiştirdiyse o geçerli (boşaltılırsa yeniden hesaplanır)
        $elleBas = (string)($ayar['p-' . $a['id']]['bas'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $elleBas) && strtotime($elleBas)) $bas = $elleBas;
        if ($bas < $alt || $bas > $ust) continue;
        if (isset($elle[kat_katla($a['ad'] ?? '')])) continue;
        $id = 'p-' . $a['id'];
        $sira = (string)($ayar[$id]['sira'] ?? 'oto');
        $out[] = ['id' => $id, 'ad' => (string)$a['ad'], 'resmi' => $resmi, 'bas' => $bas, 'bas_elle' => $elleBas !== '' && $bas === $elleBas, 'sira' => in_array($sira, SIRALAR, true) ? $sira : 'oto',
                  'oto' => true, 'haric' => isset($haric[$id])];
    }
    return $out;
}
// Elle + otomatik (hariç tutulanlar dışında) birleşik kişi listesi; planla() buna uygulanır.
function or_birlesik($d, $pd, $bugun) {
    $k = $d['kisiler'];
    foreach (or_oto_adaylar($d, $pd, $bugun) as $o) if (!$o['haric']) $k[] = $o;
    return $k;
}
// Oturumdaki asistanın kendi oryantasyonu: ['durum' => 'simdi'|'gelecek'|'bitti', 'hafta' => 1..4, 'kod', 'ad', 'aralik', 'bas', 'bitis'] ya da null.
function or_benim($plan, $bugun, $ad, $kullaniciId = '') {
    $hedef = kat_katla($ad);
    foreach ($plan as $k) {
        if (!(($kullaniciId !== '' && ($k['id'] ?? '') === 'p-' . $kullaniciId) || ($hedef !== '  ' && kat_katla($k['ad']) === $hedef))) continue;
        $hh = hafta_hafta($k['bas'], $k['hesap']);
        $bitis = is_sonu(end($hh)[2]);
        if ($bugun < $k['bas']) return ['durum' => 'gelecek', 'bas' => $k['bas'], 'bitis' => $bitis, 'oto' => !empty($k['oto'])];
        foreach ($hh as $i => [$kod, $b, $s]) {
            if ($bugun >= $b && $bugun <= $s) return ['durum' => 'simdi', 'hafta' => $i + 1, 'kod' => $kod, 'ad' => BLOK[$kod]['ad'], 'aralik' => kisa_aralik($b, is_sonu($s)), 'bas' => $k['bas'], 'bitis' => $bitis, 'oto' => !empty($k['oto'])];
        }
        return ['durum' => 'bitti', 'bas' => $k['bas'], 'bitis' => $bitis, 'oto' => !empty($k['oto'])];
    }
    return null;
}

// Uyum eğitiminden sonra Evde Sağlık'ta geçen ilk dönem: resmi başlangıçtan bu kadar ay (oryantasyon.php "Kısaca işleyiş").
const OR_ESH_AY = 4;
function ay_ekle($ymd, $n) { return date('Y-m-d', strtotime(sprintf('%s %+d month', $ymd, $n))); }

// Oturumdaki asistanın oryantasyon sayfasında en üstte göreceği programı:
//   ['haftalar' => [[no, blok adı, baş, son, durum gecmis|simdi|gelecek], …] (planda yoksa boş),
//    'esh' => [baş, son, durum] ya da null, 'resmi' => resmi başlangıç ya da '', 'durum' => simdi|gelecek|bitti|yok]
// Planda olmayan (4 haftası çoktan bitmiş) kişi için yalnızca puantajdaki başlangıçtan Evde Sağlık dönemi çıkarılır.
function or_kisisel($plan, $bugun, $ad, $kisi = null) {
    $kid = (string)($kisi['id'] ?? '');
    $hedef = kat_katla($ad);
    $k = null;
    foreach ($plan as $x) {
        if (($kid !== '' && ($x['id'] ?? '') === 'p-' . $kid) || ($hedef !== '  ' && kat_katla($x['ad']) === $hedef)) { $k = $x; break; }
    }
    $resmi = (string)($k['resmi'] ?? ($kisi['baslangic'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $resmi)) $resmi = '';
    $durum = function ($b, $s) use ($bugun) { return $s < $bugun ? 'gecmis' : ($b <= $bugun ? 'simdi' : 'gelecek'); };
    $haftalar = [];
    $orSon = '';
    if ($k) {
        foreach (hafta_hafta($k['bas'], $k['hesap']) as $i => [$kod, $b, $s]) {
            $haftalar[] = [$i + 1, BLOK[$kod]['ad'], $b, is_sonu($s), $durum($b, $s)];
            $orSon = $s;
        }
    } elseif ($resmi !== '') {
        $orSon = gun_ekle($resmi, OR_GUN - 1);
    }
    $esh = null;
    if ($resmi !== '') {
        $eb = gun_ekle($orSon, 1);
        while (date('N', strtotime($eb)) > 5) $eb = gun_ekle($eb, 1);
        $es = gun_ekle(ay_ekle($resmi, OR_ESH_AY), -1);
        if ($eb <= $es) $esh = [$eb, is_sonu($es), $durum($eb, $es)];
    }
    if (!$k && !$esh) return ['haftalar' => [], 'esh' => null, 'resmi' => $resmi, 'durum' => 'yok'];
    $ilk = $haftalar ? $haftalar[0][2] : ($esh[0] ?? $bugun);
    $son = $esh ? $esh[1] : ($haftalar ? end($haftalar)[3] : $bugun);
    return ['haftalar' => $haftalar, 'esh' => $esh, 'resmi' => $resmi,
            'durum' => $bugun < $ilk ? 'gelecek' : ($bugun > $son ? 'bitti' : 'simdi')];
}
