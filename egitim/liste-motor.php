<?php
// Asistan listesi: satırları kurar, erişimi kayda yazar, .xlsx üretir (ZipArchive; ek kütüphane yok).
// Veri (TC, telefon) yalnızca .htpuantaj.php içinde durur; bu dosya doğrudan açılamaz (.htaccess).
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'liste-motor.php') { http_response_code(403); exit; }

// Bugün hangi birimde? Önce bugünü kapsayan rotasyon / Eğitim ASM ataması, yoksa asistanın profildeki beyanı.
// Çalışma listesinde (egitim/arsiv/.calisma.json) bugün ya da en yakın önceki günde yazan birim adı ("İnönü ASM-1"); yoksa ''.
function li_calisma() { $f = ARSIV . '/.calisma.json'; return is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: null) : null; }
function li_calisma_birim($cl, $ad, $bugun) {
    $gunler = $cl['gunler'] ?? [];
    krsort($gunler);
    foreach ($gunler as $t => $birimler) {
        if ($t > $bugun) continue;
        foreach ($birimler as $b => $adlar) foreach ((array)$adlar as $x) if (li_ayni_kisi($ad, $x)) return preg_replace('/#\d+$/', '', $b);
        return '';   // en yakın önceki gün bakıldı; kişi o gün yoksa (izin vb.) rotasyon/profil kaydına dönülür
    }
    return '';
}
function li_birim($d, $a, $bugun, $cl = null) {
    if ($cl && ($b = li_calisma_birim($cl, (string)$a['ad'], $bugun)) !== '') return $b;
    foreach ($d['rotasyonlar'] as $r) {
        if (($r['kisi_id'] ?? '') !== $a['id']) continue;
        $bit = ($r['elle_bitis'] ?? '') !== '' ? $r['elle_bitis'] : ($r['plan_bitis'] ?? '');
        if (($r['bas'] ?? '') !== '' && $r['bas'] <= $bugun && $bit >= $bugun) return pt_rotasyon_kisa_ad($r['bolum']);
    }
    foreach ($d['asm_atama'] as $m) {
        if (($m['kisi_id'] ?? '') !== $a['id']) continue;
        if (($m['bas'] ?? '') !== '' && $m['bas'] <= $bugun && (($m['bitis'] ?? '') === '' || $m['bitis'] >= $bugun)) return 'Eğitim ASM';   // ASM adı/numarası listede gösterilmez
    }
    $p = $a['profil'] ?? [];
    $n = $p['nerede'] ?? '';
    if ($n === 'rotasyon' && ($p['nerede_rot'] ?? '') !== '') return pt_rotasyon_kisa_ad($p['nerede_rot']);
    if ($n === 'asm') return 'Eğitim ASM';
    if ($n === 'klinik') return 'Klinik';
    return '';
}

// Aktif asistanlar: [ad, tc, telefon (gösterim), başlangıç (gg.aa.yyyy), birim]
// $hesaplar (tum_ek_hesaplar): telefon hesapta tutulur; puantaj kaydı olmayan asistan ve SAHU hesapları da listeye girer (puantaja girmeden).
function li_satirlar($d, $bugun = null, $idli = false, $hesaplar = []) {
    $bugun = $bugun ?? date('Y-m-d');
    $s = [];
    $hes = array_filter($hesaplar, fn($h) => in_array($h['yetki'], ['asistan', 'puantaj', 'basasistan', 'sahu'], true) && $h['isim'] !== '');
    $kullanilan = [];
    $cl = li_calisma();
    foreach ($d['asistanlar'] as $a) {
        $h = null;
        foreach ($hes as $x) if (strcasecmp($x['ad'], (string)($a['kullanici'] ?? '')) === 0 || li_ayni_kisi($x['isim'], (string)$a['ad'])) { $h = $x; break; }
        if ($h) $kullanilan[$h['ad']] = true;
        if (($a['durum'] ?? 'aktif') === 'ayrildi') continue;
        $tel = $a['profil']['telefon'] ?? '';
        if ($tel === '' && $h) $tel = $h['tel'] ?? '';
        $s[] = [(string)$a['ad'], (string)($a['tc'] ?? ''), $tel !== '' ? pt_telefon_goster($tel) : '',
                pt_tarih_tr($a['baslangic'] ?? ''), li_birim($d, $a, $bugun, $cl)] + ($idli ? [5 => (string)$a['id']] : []);
    }
    foreach ($hes as $ad => $h) {
        if (empty($kullanilan[$h['ad']])) $s[] = [$h['isim'], '', ($h['tel'] ?? '') !== '' ? pt_telefon_goster($h['tel']) : '', '', $h['yetki'] === 'sahu' ? (($h['birim'] ?? '') !== '' ? $h['birim'] : 'SAHU') : ''] + ($idli ? [5 => ''] : []);
    }
    usort($s, fn($x, $y) => strcoll($x[0], $y[0]));
    return $s;
}

// Erişim kaydı: kim, ne zaman, ne yaptı, kaç satır. TC/telefon yazılmaz.
function li_log($islem, $adet, $hedef = '') {
    $kim = (string)($_SESSION['kullanici'] ?? '');
    if ($kim === '') $kim = (string)(YETKI_ADLARI[hesap_yetki()] ?? hesap_yetki());
    pt_yaz(function (&$d) use ($islem, $adet, $kim, $hedef) {
        $d['liste_log'][] = ['zaman' => time(), 'kim' => $kim, 'yetki' => (string)hesap_yetki(), 'islem' => $islem, 'adet' => (int)$adet] + ($hedef !== '' ? ['hedef' => $hedef] : []);
        if (count($d['liste_log']) > 3000) $d['liste_log'] = array_slice($d['liste_log'], -3000);
    });
}

function li_xlsx($satirlar, $baslik) {
    $x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $harf = ['A', 'B', 'C', 'D', 'E'];
    $rows = '';
    foreach (array_merge([$baslik], $satirlar) as $i => $r) {
        $rows .= '<row r="' . ($i + 1) . '">';
        foreach ($r as $j => $v) {
            $rows .= '<c r="' . $harf[$j] . ($i + 1) . '" t="inlineStr"' . ($i === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
        }
        $rows .= '</row>';
    }
    $dosyalar = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Asistan listesi" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="1" width="30" customWidth="1"/><col min="2" max="3" width="16" customWidth="1"/><col min="4" max="4" width="16" customWidth="1"/><col min="5" max="5" width="32" customWidth="1"/></cols><sheetData>' . $rows . '</sheetData></worksheet>',
    ];
    $tmp = tempnam(sys_get_temp_dir(), 'asl');
    $z = new ZipArchive();
    if ($z->open($tmp, ZipArchive::OVERWRITE) !== true) return null;
    foreach ($dosyalar as $ad => $icerik) $z->addFromString($ad, $icerik);
    $z->close();
    $ikili = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $ikili;
}

// ---- Asistan ekleme (hesaplar.php › Hesap ekle) ----
// GG.AA.YYYY (ya da GG/AA/YYYY, YYYY-AA-GG) → YYYY-AA-GG; geçersizse ''.
function li_tarih_coz($s) {
    $s = trim((string)$s);
    if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $s, $m)) $s = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    return pt_tarih_gecerli($s) ? $s : '';
}

// Her satırı doğrular: ['ok' => bool, 'hata' => [..], 'ad', 'baslangic', 'tc', 'tel', 'birim'].
// Geçersiz tarih/TC/telefon, kayıtlı ya da listede tekrar eden TC ve kayıtlı/tekrar eden ad satırı eklenmez.
// $bosOlabilir: tek hesap açarken tarih, T.C. ve telefon boş bırakılabilir (asistan ilk girişte profil formunda doldurur);
// girilen alan yine de doğrulanır.
function li_dogrula($satirlar, $d, $bosOlabilir = false) {
    $tcVar = []; $adVar = [];
    foreach ($d['asistanlar'] as $a) {
        if (($a['tc'] ?? '') !== '') $tcVar[$a['tc']] = true;
        $adVar[kat_katla($a['ad'] ?? '')] = true;
    }
    $sonuc = [];
    foreach ($satirlar as $s) {
        $hata = [];
        $ad = ad_bas(preg_replace('/\s+/u', ' ', (string)$s['ad']));
        if (count(preg_split('/\s+/u', $ad, -1, PREG_SPLIT_NO_EMPTY)) < 2) $hata[] = 'Ad ve soyad girin';
        $bosTarih = $bosOlabilir && trim((string)$s['tarih']) === '';
        $bosTc = $bosOlabilir && trim((string)$s['tc']) === '';
        $bosTel = $bosOlabilir && trim((string)$s['tel']) === '';
        $bas = $bosTarih ? '' : li_tarih_coz($s['tarih']);
        if ($bas === '' && !$bosTarih) $hata[] = 'Başlangıç tarihi geçersiz (GG.AA.YYYY)';
        $tc = $bosTc ? '' : pt_tc_norm($s['tc']);
        if ($bosTc) { /* asistan profilde girecek */ }
        elseif (!pt_tc_gecerli($tc)) $hata[] = 'T.C. kimlik no geçersiz';
        elseif (isset($tcVar[$tc])) $hata[] = 'Bu T.C. zaten kayıtlı';
        $tel = $bosTel ? '' : pt_telefon_norm($s['tel']);
        if ($tel === '' && !$bosTel) $hata[] = 'Telefon geçersiz (5xx xxx xx xx)';
        $birim = (string)($s['birim'] ?? '');
        if ($birim !== '' && !in_array($birim, PT_ASM_BIRIMLER, true)) $hata[] = 'Birim geçersiz';
        $ak = kat_katla($ad);
        if (trim($ak) !== '' && isset($adVar[$ak])) $hata[] = 'Bu ad zaten kayıtlı';
        if (!$hata) { if ($tc !== '') $tcVar[$tc] = true; $adVar[$ak] = true; }
        $sonuc[] = ['no' => $s['no'], 'ok' => !$hata, 'hata' => $hata, 'ad' => $ad, 'baslangic' => $bas, 'tc' => $tc, 'tel' => $tel, 'birim' => $birim];
    }
    return $sonuc;
}

// Puantaj kaydı: başlangıç tarihi, TC ve telefon. Profil formu bunları hazır gösterir; form yine de bir kez doldurulur (tarih yok).
function li_kayit_ekle(&$d, $r, $kullanici) {
    $kid = pt_kisi_bul_veya_ekle($d, $r['ad'], $r['tc']);
    if (!$kid) return false;
    foreach ($d['asistanlar'] as &$a) {
        if ($a['id'] !== $kid) continue;
        $a['kullanici'] = $kullanici;
        if ($r['tc'] !== '') $a['tc'] = $r['tc'];
        if ($r['baslangic'] !== '') $a['baslangic'] = $r['baslangic'];
        $a['durum'] = 'aktif';
        $p = ($r['tel'] !== '' ? ['telefon' => $r['tel']] : []) + ($r['birim'] !== '' ? ['asm_birim' => $r['birim']] : []);
        if ($p) $a['profil'] = $p;
        break;
    }
    unset($a);
    return true;
}

// Karışmayan harf/rakamlardan geçici şifre (0/O, 1/l/I yok); ilk girişte değiştirilmek zorundadır.
function li_gecici_sifre($uzun = 8) {
    $k = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $uzun; $i++) $s .= $k[random_int(0, strlen($k) - 1)];
    return $s;
}

// Profil erişimi: herkesinkini görenler (admin, başasistan, hoca) ya da asistanın yalnızca kendisi.
function li_profil_yetkisi($herkes, $benId, $hedefId) {
    return $hedefId !== '' && ($herkes || ($benId !== '' && $benId === $hedefId));
}

// İki ad aynı kişi mi? Unvan/sıra fark etmez; kısa yazım (Burcu A Yurtsever) uzun olanın içindeyse ve en az 2 sözcükse eşleşir.
function li_ayni_kisi($a, $b) {
    $x = array_values(array_filter(explode(' ', trim(kat_katla($a))))); $y = array_values(array_filter(explode(' ', trim(kat_katla($b)))));
    if (!$x || !$y) return false;
    [$k, $u] = count($x) <= count($y) ? [$x, $y] : [$y, $x];
    return count($k) >= 2 && !array_diff($k, $u);
}

// Bir asistanın sunumları: kütüphaneye eklenenler ve akademik programda planlananlar (eklendi mi?).
// Eşleşme sunan adına göredir (serbest metin); eşleşmeyen yazımlar "eklenmedi" görünebilir, bu yüzden sayfada not düşülür.
// $dizin: kütüphane kayıtları; $program: akademik program ['haftalar' => [[tarih, seminer[{ad,konu}], makale[], olgu[]]]].
function li_sunumlar($ad, $dizin, $program, $bugun = null) {
    $bugun = $bugun ?? date('Y-m-d');
    $eklenen = [];
    foreach ($dizin as $x) {
        if (!empty($x['presenter']) && li_ayni_kisi($ad, $x['presenter'])) $eklenen[] = ['tur' => (string)($x['type'] ?? ''), 'baslik' => (string)($x['title'] ?? ''), 'tarih' => (string)($x['date'] ?? '')];
    }
    $plan = [];
    foreach ($program['haftalar'] ?? [] as $h) {
        $t = (string)($h['tarih'] ?? '');
        $liste = [];
        foreach ($h['seminer'] ?? [] as $s) if (($s['ad'] ?? '') !== '') $liste[] = ['Seminer', $s['ad'], (string)($s['konu'] ?? '')];
        foreach ($h['makale'] ?? [] as $m) $liste[] = ['Makale Sunumu', $m, ''];
        foreach ($h['olgu'] ?? [] as $o) $liste[] = ['Olgu Sunumu', $o, ''];
        foreach ($liste as [$tur, $sunan, $konu]) {
            if (!li_ayni_kisi($ad, $sunan)) continue;
            $var = false;
            foreach ($eklenen as $e) {
                if ($e['tur'] === $tur && ($e['tarih'] === $t || ($konu !== '' && trim(kat_katla($e['baslik'])) === trim(kat_katla($konu))))) { $var = true; break; }
            }
            $plan[] = ['tur' => $tur, 'konu' => $konu, 'tarih' => $t, 'eklendi' => $var, 'gecmis' => $t !== '' && $t <= $bugun];
        }
    }
    return ['eklenen' => $eklenen, 'plan' => $plan];
}