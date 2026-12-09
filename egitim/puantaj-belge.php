<?php
// Üç resmi aylık belgenin eklentisiz (saf PHP OOXML) üretimi:
//   1) bolum_xlsx    -> SÇ. LS.03 Bölüm Puantaj Listesi (.xlsx)
//   2) rotasyon_docx -> Aile Hekimliği Asistan Zorunlu Rotasyon Mutemet Listesi (.docx)
//   3) rotasyon_xlsx -> Zorunlu Rotasyon Mutemet Listesi (.xlsx)
//   4) asm_xlsx      -> Eğitim ASM Personelleri Çalışma Bildirim Formu (2 sayfalı .xlsx)
// Yalnızca puantaj.php üzerinden çağrılır (.htaccess ile doğrudan erişime kapalı).
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'puantaj-belge.php') { http_response_code(403); exit; }

function pb_xml($s) { return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }

function pb_col($i) {
    $c = '';
    for ($n = (int)$i; $n >= 0; $n = intdiv($n, 26) - 1) $c = chr(65 + ($n % 26)) . $c;
    return $c;
}

function pb_zip($dosyalar) {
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

function pb_hucre_str($colIdx, $rowNo, $val, $stil = 0) {
    $ref = pb_col($colIdx) . $rowNo;
    return '<c r="' . $ref . '" t="inlineStr" s="' . $stil . '"><is><t xml:space="preserve">' . pb_xml($val) . '</t></is></c>';
}

function pb_hucre_num($colIdx, $rowNo, $num, $stil = 0, $formul = '') {
    $ref = pb_col($colIdx) . $rowNo;
    $v = rtrim(rtrim(number_format((float)$num, 2, '.', ''), '0'), '.');
    if ($v === '' || $v === '-0') $v = '0';
    $fXml = $formul !== '' ? '<f>' . pb_xml($formul) . '</f>' : '';
    return '<c r="' . $ref . '" s="' . $stil . '">' . $fXml . '<v>' . $v . '</v></c>';
}

function pb_hucre_bos($colIdx, $rowNo, $stil = 0) {
    return '<c r="' . pb_col($colIdx) . $rowNo . '" s="' . $stil . '"/>';
}

// Ortak Excel stil tablosu:
// 0: Normal kenarlıklı sola hizalı (9pt)
// 1: Normal kenarlıklı ortalı (9pt)
// 2: Kalın büyük başlık ortalı kenarlıklı (12pt)
// 3: Tablo sütun başlığı kalın ortalı gri dolgulu kenarlıklı (9pt, kaydırmalı)
// 4: Hafta sonu / resmi tatil gri dolgulu ortalı kenarlıklı (9pt)
// 5: Eğitim ASM / vurgu açık yeşil dolgulu ortalı kenarlıklı (9pt)
// 6: İzin kodu açık sarı dolgulu kalın ortalı kenarlıklı (9pt)
// 7: Alt bilgi küçük kenarlıksız sola hizalı (8.5pt, kaydırmalı)
// 8: İmza alanı kalın ortalı kenarlıksız (10pt)
// 9: Üst form bilgi kutusu kalın ortalı kenarlıklı (9pt)
function pb_xlsx_styles() {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="5">'
        . '<font><sz val="9"/><color rgb="FF111111"/><name val="Arial"/></font>'
        . '<font><b/><sz val="12"/><color rgb="FF111111"/><name val="Arial"/></font>'
        . '<font><b/><sz val="9"/><color rgb="FF111111"/><name val="Arial"/></font>'
        . '<font><sz val="8.5"/><color rgb="FF222222"/><name val="Arial"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FF111111"/><name val="Arial"/></font>'
        . '</fonts>'
        . '<fills count="6">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEAEAEA"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEAF4EE"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF4CC"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>'
        . '<left style="thin"><color rgb="FF666666"/></left>'
        . '<right style="thin"><color rgb="FF666666"/></right>'
        . '<top style="thin"><color rgb="FF666666"/></top>'
        . '<bottom style="thin"><color rgb="FF666666"/></bottom>'
        . '<diagonal/>'
        . '</border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="10">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="4" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="5" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" applyFont="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

function pb_xlsx_paketle($sayfalar) {
    // $sayfalar = [['ad' => 'Sayfa Adı', 'xml' => '<worksheet ...>'], ...]
    $ctOverrides = '';
    $wbSheets = '';
    $wbRels = '';
    $zipDosyalar = [
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => pb_xlsx_styles(),
    ];
    foreach ($sayfalar as $i => $sh) {
        $n = $i + 1;
        $ctOverrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wbSheets .= '<sheet name="' . pb_xml($sh['ad']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $wbRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        $zipDosyalar["xl/worksheets/sheet$n.xml"] = $sh['xml'];
    }
    $styleRid = count($sayfalar) + 1;
    $wbRels .= '<Relationship Id="rId' . $styleRid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $zipDosyalar['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . $ctOverrides
        . '</Types>';
    $zipDosyalar['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $wbSheets . '</sheets></workbook>';
    $zipDosyalar['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels . '</Relationships>';

    return pb_zip($zipDosyalar);
}

// Birleştirilmiş hücre aralığındaki tüm hücrelere kenarlık yazmak için yardımcı
function pb_aralik_doldur(&$satirHuc, $r, $c1, $c2, $ilkXml, $stil = 1) {
    $satirHuc[$c1] = $ilkXml;
    for ($c = $c1 + 1; $c <= $c2; $c++) $satirHuc[$c] = pb_hucre_bos($c, $r, $stil);
}

// =========================================================================
// 1) BÖLÜM PUANTAJ LİSTESİ (SÇ. LS.03) — .xlsx
// =========================================================================
function pb_bolum_puantaj_xlsx($hesap) {
    $G = $hesap['gun_sayisi'];
    $vardiyalar = [
        '08 12', '08 13', '08 13:30', '08 14:30', '08 15', '08 16', '08 17', '08 18', '08 20', '08 21',
        '08 22', '08 23', '08 24', '08 08', '09 13', '09 16', '10 17', '10 22', '12 16', '14 21',
        '14 22', '15 22', '16 24', '16 08', '16 18', '16 20', '17 20', '20 08', '24 08',
    ];
    $cGer = 4 + $G;                 // 31 günde 35 (AJ), 30 günde 34 (AI)
    $cVarBas = $cGer + 1;           // 31 günde 36 (AK)
    $c0816 = $cVarBas + 5;          // 31 günde 41 (AP), 30 günde 40 (AO)
    $c0817 = $cVarBas + 6;          // 31 günde 42 (AQ), 30 günde 41 (AP)
    $cTopSaat = $cVarBas + count($vardiyalar); // 31 günde 65 (BN), 30 günde 64 (BM)
    $cFazla = $cTopSaat + 1;        // 31 günde 66 (BO), 30 günde 65 (BN)
    $sonCol = pb_col($cFazla);

    // Sütun genişlikleri
    $cols = '<col min="1" max="1" width="6" customWidth="1"/>'
        . '<col min="2" max="2" width="16" customWidth="1"/>'
        . '<col min="3" max="3" width="14" customWidth="1"/>'
        . '<col min="4" max="4" width="15" customWidth="1"/>'
        . '<col min="5" max="' . (4 + $G) . '" width="5.2" customWidth="1"/>'
        . '<col min="' . ($cGer + 1) . '" max="' . ($cGer + 1) . '" width="11" customWidth="1"/>'
        . '<col min="' . ($cVarBas + 1) . '" max="' . ($cVarBas + count($vardiyalar)) . '" width="5.5" customWidth="1"/>'
        . '<col min="' . ($cTopSaat + 1) . '" max="' . ($cFazla + 1) . '" width="11" customWidth="1"/>';

    $merges = [];
    $rowsXml = '';

    // Satır 1: Başlık
    $h1 = [];
    pb_aralik_doldur($h1, 1, 0, 1, pb_hucre_str(0, 1, '', 9), 9);
    pb_aralik_doldur($h1, 1, 2, $cFazla, pb_hucre_str(2, 1, 'ÇALIŞMA  LİSTESİ', 2), 2);
    $merges[] = 'A1:B1';
    $merges[] = 'C1:' . $sonCol . '1';
    ksort($h1);
    $rowsXml .= '<row r="1" ht="24" customHeight="1">' . implode('', $h1) . '</row>';

    // Satır 2: Doküman künyesi
    $h2 = [];
    for ($c = 0; $c <= $cFazla; $c++) $h2[$c] = pb_hucre_bos($c, 2, 9);
    $ust2 = [
        [0, 2, 'DOKÜMAN KODU'], [3, 6, 'SÇ. LS.03'], [7, 14, 'YAYIN TARİHİ'], [15, 19, '06.01.2021'],
        [20, 26, 'REVİZYON TARİHİ'], [27, $cGer - 1, '02.09.2025'], [$cGer, $cGer + 6, 'REVİZYON NO'],
        [$cGer + 7, $cFazla - 11, ''], [$cFazla - 10, $cFazla - 3, 'SAYFA NO'], [$cFazla - 2, $cFazla, '1/1'],
    ];
    foreach ($ust2 as [$a, $b, $metin]) {
        pb_aralik_doldur($h2, 2, $a, $b, pb_hucre_str($a, 2, $metin, 9), 9);
        if ($b > $a) $merges[] = pb_col($a) . '2:' . pb_col($b) . '2';
    }
    ksort($h2);
    $rowsXml .= '<row r="2" ht="18" customHeight="1">' . implode('', $h2) . '</row>';

    // Satır 3: Liste türü kutucukları
    $h3 = [];
    pb_aralik_doldur($h3, 3, 0, 14, pb_hucre_str(0, 3, '☐ FAZLA MESAİ (NÖBET) ÇALIŞMA LİSTESİ', 9), 9);
    pb_aralik_doldur($h3, 3, 15, 41, pb_hucre_str(15, 3, '☐ İCAP ÇALIŞMA LİSTESİ', 9), 9);
    pb_aralik_doldur($h3, 3, 42, $cFazla, pb_hucre_str(42, 3, '☐ MESAİ DIŞI ÇALIŞMA LİSTESİ', 9), 9);
    $merges[] = 'A3:O3'; $merges[] = 'P3:AP3'; $merges[] = 'AQ3:' . $sonCol . '3';
    ksort($h3);
    $rowsXml .= '<row r="3" ht="18" customHeight="1">' . implode('', $h3) . '</row>';

    // Satır 4: Birim adı, hizmet sınıfı, yıl, ay
    $h4 = [];
    for ($c = 0; $c <= $cFazla; $c++) $h4[$c] = pb_hucre_bos($c, 4, 9);
    $ust4 = [
        [0, 1, 'BİRİM ADI'], [2, 14, 'AİLE HEKİMLİĞİ ASİSTAN'], [15, 19, 'HİZMET SINIFI'], [20, $cGer - 1, 'SAĞLIK HİZMETLERİ'],
        [$cGer, $cGer + 6, 'YIL'], [$cGer + 7, $cFazla - 11, (string)$hesap['yil']], [$cFazla - 10, $cFazla, $hesap['ay_ad']],
    ];
    foreach ($ust4 as [$a, $b, $metin]) {
        pb_aralik_doldur($h4, 4, $a, $b, pb_hucre_str($a, 4, $metin, 9), 9);
        if ($b > $a) $merges[] = pb_col($a) . '4:' . pb_col($b) . '4';
    }
    ksort($h4);
    $rowsXml .= '<row r="4" ht="19" customHeight="1">' . implode('', $h4) . '</row>';

    // Satır 5 ve 6: Tablo sütun başlıkları
    $h5 = []; $h6 = [];
    $h5[0] = pb_hucre_str(0, 5, 'SIRA NO', 3); $h6[0] = pb_hucre_bos(0, 6, 3); $merges[] = 'A5:A6';
    $h5[1] = pb_hucre_str(1, 5, 'ADI SOYADI', 3); $h5[2] = pb_hucre_bos(2, 5, 3);
    $h6[1] = pb_hucre_bos(1, 6, 3); $h6[2] = pb_hucre_bos(2, 6, 3); $merges[] = 'B5:C6';
    $h5[3] = pb_hucre_str(3, 5, 'KADROSU', 3); $h6[3] = pb_hucre_bos(3, 6, 3); $merges[] = 'D5:D6';

    for ($g = 1; $g <= $G; $g++) {
        $c = 3 + $g;
        $h5[$c] = pb_hucre_num($c, 5, $g, 3);
        $h6[$c] = pb_hucre_bos($c, 6, 3);
        $merges[] = pb_col($c) . '5:' . pb_col($c) . '6';
    }
    $h5[$cGer] = pb_hucre_str($cGer, 5, 'Çalışılması Gereken Saat', 3);
    $h6[$cGer] = pb_hucre_bos($cGer, 6, 3);
    $merges[] = pb_col($cGer) . '5:' . pb_col($cGer) . '6';

    foreach ($vardiyalar as $vi => $vAd) {
        $c = $cVarBas + $vi;
        $h5[$c] = pb_hucre_str($c, 5, $vAd, 3);
        $h6[$c] = pb_hucre_str($c, 6, 'Çalışma Saati', 3);
    }
    $h5[$cTopSaat] = pb_hucre_str($cTopSaat, 5, 'Toplam Çalışılan Saat', 3);
    $h6[$cTopSaat] = pb_hucre_bos($cTopSaat, 6, 3);
    $merges[] = pb_col($cTopSaat) . '5:' . pb_col($cTopSaat) . '6';

    $h5[$cFazla] = pb_hucre_str($cFazla, 5, 'Toplam Fazla Mesai', 3);
    $h6[$cFazla] = pb_hucre_bos($cFazla, 6, 3);
    $merges[] = pb_col($cFazla) . '5:' . pb_col($cFazla) . '6';

    ksort($h5); ksort($h6);
    $rowsXml .= '<row r="5" ht="20" customHeight="1">' . implode('', $h5) . '</row>';
    $rowsXml .= '<row r="6" ht="20" customHeight="1">' . implode('', $h6) . '</row>';

    // Kişi satırları (Satır 7..)
    $r = 7;
    foreach ($hesap['bolum'] as $idx => $bs) {
        $sat = [];
        $sat[0] = pb_hucre_num(0, $r, $idx + 1, 1);
        $sat[1] = pb_hucre_str(1, $r, pt_tr_buyuk($bs['kisi']['ad']), 0);
        $sat[2] = pb_hucre_bos(2, $r, 0);
        $merges[] = "B$r:C$r";
        $sat[3] = pb_hucre_str(3, $r, 'ASİSTAN HEKİM', 1);

        for ($g = 1; $g <= $G; $g++) {
            $c = 3 + $g;
            $ymd = sprintf('%04d-%02d-%02d', $hesap['yil'], $hesap['ay'], $g);
            $gd = $hesap['gun_durumlari'][$ymd];
            $val = $bs['gunler'][$g] ?? '';
            $stil = ($gd === 'haftasonu' || $gd === 'tam') ? 4 : (isset(PT_IZIN_KODLARI[$val]) ? 6 : ($val === '08 17' ? 5 : 1));
            $sat[$c] = $val === '' ? pb_hucre_bos($c, $r, $stil) : pb_hucre_str($c, $r, $val, $stil);
        }

        $sat[$cGer] = pb_hucre_num($cGer, $r, $bs['gereken_saat'], 1);
        foreach ($vardiyalar as $vi => $vAd) {
            $c = $cVarBas + $vi;
            $gunSay = $c === $c0816 ? $bs['gun_0816'] : ($c === $c0817 ? $bs['gun_0817'] : 0);
            $sat[$c] = pb_hucre_num($c, $r, $gunSay, 1);
        }
        $formul = '(' . pb_col($c0816) . $r . '+' . pb_col($c0817) . $r . ')*8';
        $sat[$cTopSaat] = pb_hucre_num($cTopSaat, $r, $bs['toplam_saat'], 1, $formul);
        $sat[$cFazla] = pb_hucre_num($cFazla, $r, 0, 1);

        ksort($sat);
        $rowsXml .= '<row r="' . $r . '" ht="17" customHeight="1">' . implode('', $sat) . '</row>';
        $r++;
    }

    // Alt kısaltma ve Eğitim ASM öğle molası açıklaması
    $sayiYazi = [1 => 'bir', 'iki', 'üç', 'dört', 'beş', 'altı', 'yedi', 'sekiz', 'dokuz', 'on'];
    $asmSayi = $hesap['asm_ust_sayi'];
    $asmNot = $asmSayi > 0
        ? '   -İlk ' . ($sayiYazi[$asmSayi] ?? $asmSayi) . ' satırda yazılı personeller Aile Sağlığı Merkezi’nde görevli olup 12.00-13.00 arasında 1 saat öğle molası yapmaktadır.-'
        : '';
    $altAciklama = 'Y.İ:Yıllık İzin   E.İ:Eğitim İzni   D.İ:Doğum İzni   Ö.İ:Ölüm İzni   R:Rapor   N.İ:Nikah İzni   G.G:Geçici Görev   R.İ:Resmi İzin   Ş.İ:Şua İzni   İ.İ:İdari İzin   Ü.İ:Ücretsiz İzin   B.İ:Babalık İzni   RFK.İ:Refakat İzni' . $asmNot;

    $rowsXml .= '<row r="' . $r . '" ht="22" customHeight="1">' . pb_hucre_str(0, $r, $altAciklama, 7) . '</row>';
    $merges[] = "A$r:{$sonCol}$r";
    $r++;

    // İmza başlık satırı
    $rowsXml .= '<row r="' . $r . '" ht="20" customHeight="1">'
        . pb_hucre_str(0, $r, 'AY', 8)
        . pb_hucre_str(18, $r, 'KONTROL EDEN', 8)
        . pb_hucre_str(41, $r, 'ONAYLAYAN', 8)
        . '</row>';
    $merges[] = "A$r:R$r";
    $merges[] = "S$r:AO$r";
    $merges[] = "AP$r:{$sonCol}$r";

    $mergeXml = '<mergeCells count="' . count($merges) . '">';
    foreach ($merges as $m) $mergeXml .= '<mergeCell ref="' . $m . '"/>';
    $mergeXml .= '</mergeCells>';

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<sheetViews><sheetView workbookViewId="0"><pane xSplit="4" ySplit="6" topLeftCell="E7" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="17"/>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . $mergeXml
        . '<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    return pb_xlsx_paketle([['ad' => 'Puantaj Listesi', 'xml' => $sheetXml]]);
}

// =========================================================================
// 2) ZORUNLU ROTASYON MUTEMET LİSTESİ — .docx ve .xlsx
// =========================================================================
function pb_docx_hucre($metinler, $genislik, $sec = []) {
    $gridSpan = !empty($sec['span']) ? '<w:gridSpan w:val="' . (int)$sec['span'] . '"/>' : '';
    $vMerge = isset($sec['vmerge']) ? ($sec['vmerge'] === 'restart' ? '<w:vMerge w:val="restart"/>' : '<w:vMerge/>') : '';
    $shd = !empty($sec['gri']) ? '<w:shd w:val="clear" w:color="auto" w:fill="EDEDED"/>' : '';
    $kenar = !empty($sec['kenarsiz'])
        ? '<w:tcBorders><w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/></w:tcBorders>'
        : '';
    $hiza = $sec['hiza'] ?? 'center';
    $kalin = !empty($sec['kalin']);
    $boyut = (int)($sec['boyut'] ?? 20); // yarım punto: 20 = 10pt

    $pXml = '';
    foreach ((array)$metinler as $satir) {
        $rPr = '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>'
            . ($kalin ? '<w:b/>' : '')
            . '<w:sz w:val="' . $boyut . '"/><w:szCs w:val="' . $boyut . '"/>';
        $pXml .= '<w:p><w:pPr><w:spacing w:before="40" w:after="40" w:line="240" w:lineRule="auto"/><w:jc w:val="' . $hiza . '"/></w:pPr>'
            . ($satir !== '' ? '<w:r><w:rPr>' . $rPr . '</w:rPr><w:t xml:space="preserve">' . pb_xml($satir) . '</w:t></w:r>' : '')
            . '</w:p>';
    }
    if ($pXml === '') $pXml = '<w:p/>';

    return '<w:tc><w:tcPr><w:tcW w:w="' . (int)$genislik . '" w:type="dxa"/>' . $gridSpan . $vMerge . $kenar . $shd
        . '<w:vAlign w:val="center"/></w:tcPr>' . $pXml . '</w:tc>';
}

function pb_rotasyon_docx($hesap, $imzalar) {
    // 6 sütun (A4 dikey: toplam 9600 dxa)
    $w = [600, 2500, 1200, 2900, 1200, 1200];
    $toplamW = array_sum($w);
    $ayYil = sprintf('%02d/%04d', $hesap['ay'], $hesap['yil']);

    $trs = '';
    // Satır 1: Ana başlık
    $trs .= '<w:tr>' . pb_docx_hucre(['AİLE HEKİMLİĞİ ASİSTAN ZORUNLU ROTASYON LİSTESİ'], $toplamW, ['span' => 6, 'kalin' => true, 'boyut' => 22, 'gri' => true]) . '</w:tr>';
    // Satır 2: Klinik Adı | Ay/Yıl
    $trs .= '<w:tr>'
        . pb_docx_hucre(['Klinik Adı: Aile Hekimliği'], $w[0] + $w[1] + $w[2], ['span' => 3, 'kalin' => true, 'hiza' => 'left'])
        . pb_docx_hucre(["Ay/Yıl: $ayYil"], $w[3] + $w[4] + $w[5], ['span' => 3, 'kalin' => true, 'hiza' => 'right'])
        . '</w:tr>';
    // Satır 3 ve 4: Çift katlı başlık
    $trs .= '<w:tr>'
        . pb_docx_hucre(['No'], $w[0], ['vmerge' => 'restart', 'kalin' => true, 'gri' => true])
        . pb_docx_hucre(['Adı/Soyadı'], $w[1], ['vmerge' => 'restart', 'kalin' => true, 'gri' => true])
        . pb_docx_hucre(['Unvanı'], $w[2], ['vmerge' => 'restart', 'kalin' => true, 'gri' => true])
        . pb_docx_hucre(['ROTASYON'], $w[3] + $w[4] + $w[5], ['span' => 3, 'kalin' => true, 'gri' => true])
        . '</w:tr>';
    $trs .= '<w:tr>'
        . pb_docx_hucre([''], $w[0], ['vmerge' => 'continue', 'gri' => true])
        . pb_docx_hucre([''], $w[1], ['vmerge' => 'continue', 'gri' => true])
        . pb_docx_hucre([''], $w[2], ['vmerge' => 'continue', 'gri' => true])
        . pb_docx_hucre(['Rotasyona gittiği bölüm'], $w[3], ['kalin' => true, 'gri' => true])
        . pb_docx_hucre(['Başlayış tarihi'], $w[4], ['kalin' => true, 'gri' => true])
        . pb_docx_hucre(['Bitiş tarihi'], $w[5], ['kalin' => true, 'gri' => true])
        . '</w:tr>';

    // Veri satırları
    foreach ($hesap['rotasyon'] as $idx => $rs) {
        $trs .= '<w:tr>'
            . pb_docx_hucre([(string)($idx + 1)], $w[0], ['boyut' => 19])
            . pb_docx_hucre([$rs['ad_soyad']], $w[1], ['hiza' => 'left', 'boyut' => 19])
            . pb_docx_hucre([$rs['unvan']], $w[2], ['boyut' => 19])
            . pb_docx_hucre([$rs['bolum_resmi']], $w[3], ['hiza' => 'left', 'boyut' => 18])
            . pb_docx_hucre([pt_tarih_tr($rs['ay_bas'])], $w[4], ['boyut' => 19])
            . pb_docx_hucre([pt_tarih_tr($rs['ay_bit'])], $w[5], ['boyut' => 19])
            . '</w:tr>';
    }

    // Alt imza satırları
    $hazAd = $imzalar['rotasyon_hazirlayan_ad'] ?? 'Uzm. Dr. Mehmet VATANSEVER';
    $hazUnvan = $imzalar['rotasyon_hazirlayan_unvan'] ?? 'SBÜ TRABZON KANUNİ EAH AİLE HEKİMLİĞİ ABD İDARÎ SORUMLUSU';
    $trs .= '<w:tr>'
        . pb_docx_hucre(['', 'HAZIRLAYAN'], $w[0] + $w[1], ['span' => 2, 'kalin' => true, 'boyut' => 19, 'kenarsiz' => true])
        . pb_docx_hucre(['', 'KONTROL EDEN'], $w[2] + $w[3], ['span' => 2, 'kalin' => true, 'boyut' => 19, 'kenarsiz' => true])
        . pb_docx_hucre(['', 'ONAYLAYAN'], $w[4] + $w[5], ['span' => 2, 'kalin' => true, 'boyut' => 19, 'kenarsiz' => true])
        . '</w:tr>';
    $trs .= '<w:tr>'
        . pb_docx_hucre([$hazAd, $hazUnvan, '', ''], $w[0] + $w[1], ['span' => 2, 'boyut' => 17, 'kenarsiz' => true])
        . pb_docx_hucre(['', '', ''], $w[2] + $w[3], ['span' => 2, 'boyut' => 17, 'kenarsiz' => true])
        . pb_docx_hucre(['', '', ''], $w[4] + $w[5], ['span' => 2, 'boyut' => 17, 'kenarsiz' => true])
        . '</w:tr>';

    $gridCols = '';
    foreach ($w as $gw) $gridCols .= '<w:gridCol w:w="' . $gw . '"/>';

    $docXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>'
        . '<w:tbl>'
        . '<w:tblPr>'
        . '<w:tblW w:w="' . $toplamW . '" w:type="dxa"/>'
        . '<w:jc w:val="center"/>'
        . '<w:tblBorders>'
        . '<w:top w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
        . '<w:left w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
        . '<w:bottom w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
        . '<w:right w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
        . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
        . '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
        . '</w:tblBorders>'
        . '<w:tblCellMar><w:top w:w="40" w:type="dxa"/><w:left w:w="90" w:type="dxa"/><w:bottom w:w="40" w:type="dxa"/><w:right w:w="90" w:type="dxa"/></w:tblCellMar>'
        . '</w:tblPr>'
        . '<w:tblGrid>' . $gridCols . '</w:tblGrid>'
        . $trs
        . '</w:tbl>'
        . '<w:p/>'
        . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="850" w:right="900" w:bottom="850" w:left="900" w:header="450" w:footer="450" w:gutter="0"/></w:sectPr>'
        . '</w:body></w:document>';

    return pb_zip([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>',
        'word/document.xml' => $docXml,
    ]);
}

function pb_rotasyon_xlsx($hesap, $imzalar) {
    $ayYil = sprintf('%02d/%04d', $hesap['ay'], $hesap['yil']);
    $cols = '<col min="1" max="1" width="6" customWidth="1"/>'
        . '<col min="2" max="2" width="28" customWidth="1"/>'
        . '<col min="3" max="3" width="14" customWidth="1"/>'
        . '<col min="4" max="4" width="42" customWidth="1"/>'
        . '<col min="5" max="6" width="15" customWidth="1"/>';

    $merges = ['A1:F1', 'A2:C2', 'D2:F2', 'A3:A4', 'B3:B4', 'C3:C4', 'D3:F3'];
    $rowsXml = '';

    $r1 = []; pb_aralik_doldur($r1, 1, 0, 5, pb_hucre_str(0, 1, 'AİLE HEKİMLİĞİ ASİSTAN ZORUNLU ROTASYON LİSTESİ', 2), 2);
    $rowsXml .= '<row r="1" ht="24" customHeight="1">' . implode('', $r1) . '</row>';

    $r2 = [];
    pb_aralik_doldur($r2, 2, 0, 2, pb_hucre_str(0, 2, 'Klinik Adı: Aile Hekimliği', 9), 9);
    pb_aralik_doldur($r2, 2, 3, 5, pb_hucre_str(3, 2, "Ay/Yıl: $ayYil", 9), 9);
    $rowsXml .= '<row r="2" ht="20" customHeight="1">' . implode('', $r2) . '</row>';

    $r3 = [
        0 => pb_hucre_str(0, 3, 'No', 3),
        1 => pb_hucre_str(1, 3, 'Adı/Soyadı', 3),
        2 => pb_hucre_str(2, 3, 'Unvanı', 3),
    ];
    pb_aralik_doldur($r3, 3, 3, 5, pb_hucre_str(3, 3, 'ROTASYON', 3), 3);
    $rowsXml .= '<row r="3" ht="19" customHeight="1">' . implode('', $r3) . '</row>';

    $r4 = [
        pb_hucre_bos(0, 4, 3), pb_hucre_bos(1, 4, 3), pb_hucre_bos(2, 4, 3),
        pb_hucre_str(3, 4, 'Rotasyona gittiği bölüm', 3),
        pb_hucre_str(4, 4, 'Başlayış tarihi', 3),
        pb_hucre_str(5, 4, 'Bitiş tarihi', 3),
    ];
    $rowsXml .= '<row r="4" ht="19" customHeight="1">' . implode('', $r4) . '</row>';

    $r = 5;
    foreach ($hesap['rotasyon'] as $idx => $rs) {
        $rowsXml .= '<row r="' . $r . '" ht="18" customHeight="1">'
            . pb_hucre_num(0, $r, $idx + 1, 1)
            . pb_hucre_str(1, $r, $rs['ad_soyad'], 0)
            . pb_hucre_str(2, $r, $rs['unvan'], 1)
            . pb_hucre_str(3, $r, $rs['bolum_resmi'], 0)
            . pb_hucre_str(4, $r, pt_tarih_tr($rs['ay_bas']), 1)
            . pb_hucre_str(5, $r, pt_tarih_tr($rs['ay_bit']), 1)
            . '</row>';
        $r++;
    }
    $r++;
    $rowsXml .= '<row r="' . $r . '" ht="20" customHeight="1">'
        . pb_hucre_str(0, $r, 'HAZIRLAYAN', 8)
        . pb_hucre_str(2, $r, 'KONTROL EDEN', 8)
        . pb_hucre_str(4, $r, 'ONAYLAYAN', 8)
        . '</row>';
    $merges[] = "A$r:B$r"; $merges[] = "C$r:D$r"; $merges[] = "E$r:F$r";
    $r++;
    $haz = ($imzalar['rotasyon_hazirlayan_ad'] ?? '') . "\n" . ($imzalar['rotasyon_hazirlayan_unvan'] ?? '');
    $rowsXml .= '<row r="' . $r . '" ht="36" customHeight="1">' . pb_hucre_str(0, $r, trim($haz), 8) . '</row>';
    $merges[] = "A$r:B$r";

    $mergeXml = '<mergeCells count="' . count($merges) . '">';
    foreach ($merges as $m) $mergeXml .= '<mergeCell ref="' . $m . '"/>';
    $mergeXml .= '</mergeCells>';

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . $mergeXml
        . '<pageSetup orientation="portrait" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    return pb_xlsx_paketle([['ad' => 'Zorunlu Rotasyon', 'xml' => $sheetXml]]);
}

// =========================================================================
// 3) EĞİTİM ASM PERSONELLERİ ÇALIŞMA BİLDİRİM FORMU (2 Sayfalı .xlsx)
// =========================================================================
function pb_asm_xlsx($hesap, $imzalar) {
    $G = $hesap['gun_sayisi'];
    $yilAy = sprintf('%04d/%02d', $hesap['yil'], $hesap['ay']);
    $sorumluBaslik = $imzalar['asm_sorumlu_baslik'] ?? 'Ceyhun YURTSEVER';
    $solImza = $imzalar['asm_sorumlu_imza'] ?? 'Başasistan Uzm. Dr. Ceyhun YURTSEVER';
    $sagImza = $imzalar['asm_onay_imza'] ?? 'Dr.Öğr. Üyesi Volkan ATASOY';

    // --- SAYFA 1: Eğitim Sorumlusu ---
    // Sütun B (idx 1) = Çalışma Bilgileri, C.. (idx 2..1+$G) = günler 1..$G
    $sonCol1 = pb_col(1 + $G);
    $cols1 = '<col min="1" max="1" width="3" customWidth="1"/>'
        . '<col min="2" max="2" width="18" customWidth="1"/>'
        . '<col min="3" max="' . (2 + $G) . '" width="4.8" customWidth="1"/>';
    $m1 = ["B1:{$sonCol1}1", "B2:{$sonCol1}2"];
    $r1Xml = '';

    $s1r1 = []; pb_aralik_doldur($s1r1, 1, 1, 1 + $G, pb_hucre_str(1, 1, "$yilAy Kanuni Eğitim Araştırma Hastanesi", 2), 2);
    $r1Xml .= '<row r="1" ht="22" customHeight="1">' . implode('', $s1r1) . '</row>';

    $s1r2 = []; pb_aralik_doldur($s1r2, 2, 1, 1 + $G, pb_hucre_str(1, 2, "15-17-18-19-20-73-121-122 Nolu Eğitim Asm Birimleri Sorumlusu $sorumluBaslik Çalışma Bildirim Formu", 9), 9);
    $r1Xml .= '<row r="2" ht="20" customHeight="1">' . implode('', $s1r2) . '</row>';

    $s1r4 = [1 => pb_hucre_str(1, 4, 'Çalışma Bilgileri', 3)];
    for ($g = 1; $g <= $G; $g++) $s1r4[1 + $g] = pb_hucre_num(1 + $g, 4, $g, 3);
    $r1Xml .= '<row r="4" ht="19" customHeight="1">' . implode('', $s1r4) . '</row>';

    foreach (PT_ASM_SAATLER as $si => $saatEt) {
        $rn = 5 + $si;
        $sat = [1 => pb_hucre_str(1, $rn, $saatEt, 1)];
        for ($g = 1; $g <= $G; $g++) {
            $ymd = sprintf('%04d-%02d-%02d', $hesap['yil'], $hesap['ay'], $g);
            $gd = $hesap['gun_durumlari'][$ymd];
            $stil = ($gd === 'haftasonu' || $gd === 'tam') ? 4 : 1;
            $val = $hesap['sorumlu'][$g][$si] ?? '';
            $sat[1 + $g] = $val === '' ? pb_hucre_bos(1 + $g, $rn, $stil) : pb_hucre_str(1 + $g, $rn, $val, $stil);
        }
        $r1Xml .= '<row r="' . $rn . '" ht="18" customHeight="1">' . implode('', $sat) . '</row>';
    }
    $r1Xml .= '<row r="14" ht="24" customHeight="1">'
        . pb_hucre_str(4, 14, $solImza, 8)
        . pb_hucre_str(22, 14, $sagImza, 8)
        . '</row>';
    $m1[] = 'E14:L14';
    $m1[] = 'W14:' . pb_col(min(1 + $G, 29)) . '14';

    $m1Xml = '<mergeCells count="' . count($m1) . '">';
    foreach ($m1 as $m) $m1Xml .= '<mergeCell ref="' . $m . '"/>';
    $m1Xml .= '</mergeCells>';

    $sheet1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<cols>' . $cols1 . '</cols>'
        . '<sheetData>' . $r1Xml . '</sheetData>'
        . $m1Xml
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="1"/>'
        . '</worksheet>';

    // --- SAYFA 2: Asistan-Hemşire ---
    // Sütun B..J (idx 1..9)
    $cols2 = '<col min="1" max="1" width="3" customWidth="1"/>'
        . '<col min="2" max="2" width="6" customWidth="1"/>'
        . '<col min="3" max="3" width="16" customWidth="1"/>'
        . '<col min="4" max="5" width="18" customWidth="1"/>'
        . '<col min="6" max="6" width="12" customWidth="1"/>'
        . '<col min="7" max="7" width="16" customWidth="1"/>'
        . '<col min="8" max="9" width="16" customWidth="1"/>'
        . '<col min="10" max="10" width="16" customWidth="1"/>';
    $m2 = ['B1:J1', 'B2:J2', 'B3:B4', 'C3:C4', 'D3:D4', 'E3:E4', 'F3:F4', 'G3:G4', 'H3:H4', 'I3:I4', 'J3:J4'];
    $r2Xml = '';

    $s2r1 = []; pb_aralik_doldur($s2r1, 1, 1, 9, pb_hucre_str(1, 1, "$yilAy KANUNİ EĞİTİM ARAŞTIRMA HASTANESİ EĞİTİM ASM PERSONELLERİ ÇALIŞMA BİLDİRİM FORMU", 2), 2);
    $r2Xml .= '<row r="1" ht="24" customHeight="1">' . implode('', $s2r1) . '</row>';

    $s2r2 = []; pb_aralik_doldur($s2r2, 2, 1, 9, pb_hucre_str(1, 2, '', 9), 9);
    $r2Xml .= '<row r="2" ht="8" customHeight="1">' . implode('', $s2r2) . '</row>';

    $basliklar2 = [1 => 'S.N.', 'T.C. Kimlik No', 'Adı', 'Soyadı', 'Ünvanı', 'Birim Adı', 'Görevlendirme Başlangıç Tarihi', 'Görevlendirme Bitiş Tarihi', 'Eğitim Asm Toplam Çalışılan Gün'];
    $s2r3 = []; $s2r4 = [];
    foreach ($basliklar2 as $ci => $et) {
        $s2r3[$ci] = pb_hucre_str($ci, 3, $et, 3);
        $s2r4[$ci] = pb_hucre_bos($ci, 4, 3);
    }
    $r2Xml .= '<row r="3" ht="20" customHeight="1">' . implode('', $s2r3) . '</row>';
    $r2Xml .= '<row r="4" ht="20" customHeight="1">' . implode('', $s2r4) . '</row>';

    $r = 5;
    foreach ($hesap['asm'] as $idx => $as) {
        $r2Xml .= '<row r="' . $r . '" ht="19" customHeight="1">'
            . pb_hucre_num(1, $r, $idx + 1, 1)
            . pb_hucre_str(2, $r, $as['tc'], 1)
            . pb_hucre_str(3, $r, $as['adi'], 0)
            . pb_hucre_str(4, $r, $as['soyadi'], 0)
            . pb_hucre_str(5, $r, $as['unvan'], 1)
            . pb_hucre_str(6, $r, $as['birim'], 1)
            . pb_hucre_str(7, $r, pt_tarih_tr($as['bas']), 1)
            . pb_hucre_str(8, $r, pt_tarih_tr($as['bitis']), 1)
            . pb_hucre_num(9, $r, $as['gun'], 1)
            . '</row>';
        $r++;
    }
    $r++;
    $altNot = 'Eğitim Aile Sağlığı Birimlerinde Aile Hekimliği Sözleşmeli çalışanları veya İl Sağlık Müdürlüğünce görevlendirilen personeller hizmet vermektedir.';
    $r2Xml .= '<row r="' . $r . '" ht="22" customHeight="1">' . pb_hucre_str(1, $r, $altNot, 7) . '</row>';
    $m2[] = "B$r:J$r";
    $r += 2;
    $r2Xml .= '<row r="' . $r . '" ht="24" customHeight="1">'
        . pb_hucre_str(2, $r, $solImza, 8)
        . pb_hucre_str(7, $r, $sagImza, 8)
        . '</row>';
    $m2[] = "C$r:E$r";
    $m2[] = "H$r:J$r";

    $m2Xml = '<mergeCells count="' . count($m2) . '">';
    foreach ($m2 as $m) $m2Xml .= '<mergeCell ref="' . $m . '"/>';
    $m2Xml .= '</mergeCells>';

    $sheet2Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<cols>' . $cols2 . '</cols>'
        . '<sheetData>' . $r2Xml . '</sheetData>'
        . $m2Xml
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="1"/>'
        . '</worksheet>';

    return pb_xlsx_paketle([
        ['ad' => 'Eğitim Sorumlusu', 'xml' => $sheet1Xml],
        ['ad' => 'Asistan-Hemşire',  'xml' => $sheet2Xml],
    ]);
}

if (!defined('PT_TEST_MOD')) {
    // ---- İNDİRME ÇIKTISI ----
    $belgeTuru = $_GET['belge'] ?? '';
    $dBelge = pt_oku();
    $hesapBelge = pt_ay_hesapla($dBelge, $ym);
    $dosyaAy = $hesapBelge['ay_ad'] . '_' . $hesapBelge['yil'];

    if ($belgeTuru === 'bolum_xlsx') {
        $icerik = pb_bolum_puantaj_xlsx($hesapBelge);
        $ad = "{$dosyaAy}_BOLUM_PUANTAJ.xlsx";
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    } elseif ($belgeTuru === 'rotasyon_docx') {
        $icerik = pb_rotasyon_docx($hesapBelge, $dBelge['imzalar']);
        $ad = "{$dosyaAy}_ROTASYON_MUTEMET.docx";
        $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    } elseif ($belgeTuru === 'rotasyon_xlsx') {
        $icerik = pb_rotasyon_xlsx($hesapBelge, $dBelge['imzalar']);
        $ad = "{$dosyaAy}_ROTASYON_MUTEMET.xlsx";
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    } elseif ($belgeTuru === 'asm_xlsx') {
        $icerik = pb_asm_xlsx($hesapBelge, $dBelge['imzalar']);
        $ad = "EGITIM_ASM_{$dosyaAy}.xlsx";
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    } else {
        http_response_code(400);
        exit('Geçersiz belge türü.');
    }

    $asciiAd = strtr($ad, ['Ç' => 'C', 'Ğ' => 'G', 'İ' => 'I', 'Ö' => 'O', 'Ş' => 'S', 'Ü' => 'U', 'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u']);
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $asciiAd . '"; filename*=UTF-8\'\'' . rawurlencode($ad));
    header('Content-Length: ' . strlen($icerik));
    header('Cache-Control: private, no-store');
    echo $icerik;
    exit;
}
