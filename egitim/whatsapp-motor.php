<?php
// Akademik program › WhatsApp hatırlatmaları: sıradaki toplantılarda sunum yapacaklara hazır mesajlı wa.me bağlantıları.
// Mesaj gönderilmez; bağlantı WhatsApp'ı ilgili numara ve hazır metinle açar, gönder tuşuna kişi kendisi basar.
// Telefonlar yalnızca sunucudaki asistan kayıtlarından (profil formu / hesap) okunur; depoda numara yoktur.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'whatsapp-motor.php') { http_response_code(403); exit; }

const WA_AY = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
const WA_GUN = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
const WA_TUR = ['seminer' => 'Seminer', 'makale' => 'Makale sunumu', 'olgu' => 'Olgu sunumu'];

// "2027-01-05" → "5 Ocak 2027 Salı" ($gun false ise gün adı yok)
function wa_tarih($iso, $gun = true) {
    $t = strtotime($iso . ' 12:00');
    if ($t === false) return (string)$iso;
    return (int)date('j', $t) . ' ' . WA_AY[(int)date('n', $t) - 1] . ' ' . date('Y', $t) . ($gun ? ' ' . WA_GUN[(int)date('w', $t)] : '');
}

// 05xxxxxxxxx → 905xxxxxxxxx (wa.me uluslararası biçim ister); geçersizse ''.
function wa_numara($tel) {
    $n = pt_telefon_norm($tel);
    return $n === '' ? '' : '90' . substr($n, 1);
}

// Programdaki ad → telefon (05xxxxxxxxx). $kisiler: [[ad, telefon], ...] (li_satirlar çıktısından).
// Eşleşme li_ayni_kisi ile (kısa adın tüm kelimeleri uzun adda); birden çok farklı numara eşleşirse '' döner (yanlış kişiye gitmesin).
function wa_telefon_bul($ad, $kisiler) {
    $bulunan = [];
    foreach ($kisiler as $k) {
        if (!li_ayni_kisi($ad, $k[0])) continue;
        $n = pt_telefon_norm($k[1]);
        $bulunan[$n] = true;
    }
    if (count($bulunan) !== 1) return ['', count($bulunan) > 1 ? 'coklu' : 'yok'];
    $n = array_key_first($bulunan);
    return $n === '' ? ['', 'telsiz'] : [$n, ''];
}

const WA_SITE = 'https://kanuniah.tr/egitim/';
const WA_KUTUP_TUR = ['seminer' => 'Seminer', 'makale' => 'Makale Sunumu', 'olgu' => 'Olgu Sunumu'];
const WA_KOD_HARF = ['seminer' => 's', 'makale' => 'm', 'olgu' => 'o'];
const WA_HITAP_JSON = ARSIV . '/.hitap.json';

// Kısa kod: toplantı tarihi + tür harfi + o türdeki sıra (ör. 20261229s1). sunum-ekle.php?s=... formu programdan doldurur.
function wa_kod($tarih, $tur, $sira) { return str_replace('-', '', $tarih) . WA_KOD_HARF[$tur] . $sira; }
// Kodu programdan çözer: ['tur','sunan','tarih','baslik','danisman'] (Sunum ekle formu alanları) ya da null.
function wa_kod_coz($kod, $program) {
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})([smo])([1-9]\d?)$/', (string)$kod, $m)) return null;
    $tarih = "$m[1]-$m[2]-$m[3]"; $tur = array_search($m[4], WA_KOD_HARF, true); $i = (int)$m[5] - 1;
    foreach ($program['haftalar'] ?? [] as $h) {
        if (($h['tarih'] ?? '') !== $tarih) continue;
        $liste = $tur === 'seminer' ? array_values(array_filter($h['seminer'] ?? [], fn($x) => ($x['ad'] ?? '') !== '')) : array_values($h[$tur] ?? []);
        if (!isset($liste[$i])) return null;
        $x = $liste[$i];
        $v = ['tur' => WA_KUTUP_TUR[$tur], 'sunan' => is_array($x) ? (string)$x['ad'] : (string)$x, 'tarih' => $tarih];
        if (is_array($x) && ($x['konu'] ?? '') !== '') $v['baslik'] = (string)$x['konu'];
        if (($h['danisman'] ?? '') !== '') $v['danisman'] = trim((($program['unvan'] ?? [])[$h['danisman']] ?? '') . ' ' . $h['danisman']);
        return $v;
    }
    return null;
}

// Hitap: kişinin çağrıldığı ad ("Sena" → "Sena hocam"). Varsayılan ilk ad; kişi başına düzeltilir ve sunucuda saklanır.
function wa_buyuk_ilk($w) {
    $alt = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $w), 'UTF-8');
    return mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], mb_substr($alt, 0, 1)), 'UTF-8') . mb_substr($alt, 1);
}
function wa_hitap_anahtar($ad) { return trim(kat_katla($ad)); }
function wa_hitaplar() { return is_file(WA_HITAP_JSON) ? (json_decode((string)file_get_contents(WA_HITAP_JSON), true) ?: []) : []; }
function wa_hitap($ad, $kayitli) {
    $k = wa_hitap_anahtar($ad);
    if (isset($kayitli[$k])) return (string)$kayitli[$k];
    $w = preg_split('/\s+/u', trim((string)$ad));
    return $w && $w[0] !== '' ? wa_buyuk_ilk($w[0]) : '';
}
function wa_hitap_gecerli($h) { $h = trim(preg_replace('/\s+/u', ' ', (string)$h)); return preg_match('/^[\p{L}][\p{L} \'’.-]{0,39}$/u', $h) ? $h : null; }
function wa_hitap_kaydet($ad, $hitap) {
    $k = wa_hitap_anahtar($ad);
    if ($k === '' || ($hitap = wa_hitap_gecerli($hitap)) === null) return false;
    $d = wa_hitaplar(); $d[$k] = $hitap;
    return file_put_contents(WA_HITAP_JSON, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}

// Mesajın selamdan sonraki kısmı (sayfadaki betik hitabı değiştirince başına yeni selamı koyar).
function wa_govde($tur, $konu, $tarih, $kod) {
    $ne = ['seminer' => 'seminer sunumunu', 'makale' => 'makale sunumunu', 'olgu' => 'olgu sunumunu'][$tur];
    $hangi = $konu !== '' ? '"' . $konu . '" ' . $ne : (int)substr($tarih, 8, 2) . ' ' . WA_AY[(int)substr($tarih, 5, 2) - 1] . ' günkü ' . $ne;
    return $hangi . ' siteye yükler misin? Olmazsa bana buradan da atabilirsin.' . "\n\n"
         . 'Yüklemek için bu bağlantıdan kendi hesabınla gir, dosyanı seç ve Kaydet\'e bas:' . "\n"
         . WA_SITE . 'sunum-ekle.php?s=' . $kod;
}
function wa_selam($hitap) { return 'Merhaba ' . ($hitap !== '' ? $hitap . ' ' : '') . 'hocam,'; }
function wa_mesaj($hitap, $govde) { return wa_selam($hitap) . "\n" . $govde; }

// Toplantının tamamı (gruba iletmek için, numarasız).
function wa_toplanti_mesaji($h, $unvan, $saat) {
    $sat = [wa_tarih($h['tarih']) . ' akademik toplantı' . ($saat !== '' ? ' (' . $saat . ')' : '')];
    foreach ($h['seminer'] ?? [] as $s) if (($s['ad'] ?? '') !== '') $sat[] = 'Seminer: ' . $s['ad'] . ($s['konu'] !== '' ? ' – ' . $s['konu'] : '');
    if (!empty($h['makale'])) $sat[] = 'Makale: ' . implode(', ', $h['makale']);
    if (!empty($h['olgu'])) $sat[] = 'Olgu: ' . implode(', ', $h['olgu']);
    if (($h['danisman'] ?? '') !== '') $sat[] = 'Danışman: ' . trim(($unvan[$h['danisman']] ?? '') . ' ' . $h['danisman']);
    return implode("\n", $sat);
}

// Sıradaki $adet toplantı (bugün dahil), her biri: [tarih, grup_link, kisiler => [[ad, tur, konu, tel, neden, link, anahtar]]]
function wa_liste($program, $kisiler, $bugun, $adet = 4, $hitaplar = []) {
    $out = [];
    $unvan = $program['unvan'] ?? [];
    $saat = preg_replace('/\s*-.*$/', '', (string)($program['saat'] ?? ''));
    foreach ($program['haftalar'] ?? [] as $h) {
        if (($h['tarih'] ?? '') < $bugun) continue;
        if (count($out) >= $adet) break;
        $sun = [];
        $i = 0; foreach ($h['seminer'] ?? [] as $x) if (($x['ad'] ?? '') !== '') $sun[] = [$x['ad'], 'seminer', (string)($x['konu'] ?? ''), ++$i];
        foreach (['makale', 'olgu'] as $tur) foreach (array_values($h[$tur] ?? []) as $j => $a) $sun[] = [$a, $tur, '', $j + 1];
        $satir = [];
        foreach ($sun as [$ad, $tur, $konu, $sira]) {
            [$tel, $neden] = wa_telefon_bul($ad, $kisiler);
            $hitap = wa_hitap($ad, $hitaplar);
            $govde = wa_govde($tur, $konu, $h['tarih'], wa_kod($h['tarih'], $tur, $sira));
            $satir[] = ['ad' => $ad, 'tur' => $tur, 'konu' => $konu, 'tel' => $tel, 'neden' => $neden, 'hitap' => $hitap, 'govde' => $govde,
                        'link' => $tel !== '' ? 'https://wa.me/' . wa_numara($tel) . '?text=' . rawurlencode(wa_mesaj($hitap, $govde)) : '',
                        'anahtar' => $h['tarih'] . '|' . $tur . '|' . $ad];
        }
        $out[] = ['tarih' => $h['tarih'], 'kisiler' => $satir,
                  'grup' => 'https://wa.me/?text=' . rawurlencode(wa_toplanti_mesaji($h, $unvan, $saat))];
    }
    return $out;
}

// Sayfa bölümü (HTML). Yalnızca telefon görme yetkisi olanlara basılır.
function wa_bolum($liste, $csrf = '') {
    $neden = ['yok' => 'Hesap ya da asistan kaydı bulunamadı (adı programdakinden farklı yazılmış olabilir)',
              'telsiz' => 'Telefon kayıtlı değil (profil formunu doldurmamış)',
              'coklu' => 'Bu ada birden çok kişi uyuyor; numarayı Asistan listesinden kontrol edin'];
    $h = '<details class="ak-gorevler wa-kutu" id="wa"><summary><b>WhatsApp hatırlatmaları</b> <span class="c">Sıradaki ' . count($liste) . ' toplantı</span></summary>'
       . '<p class="muted wa-not">Düğme WhatsApp\'ı kişinin numarası ve hazır mesajla açar; mesajı orada düzenleyip kendiniz gönderirsiniz. Kişiye nasıl hitap ettiğinizi (ör. Sena) "Hitap" kutusunda düzeltin; bir kez yazmanız yeter, kaydedilir. Gönderdiklerinizi işaretlemek için kutuyu kullanın (yalnızca bu cihazda tutulur).</p>';
    if (!$liste) return $h . '<p class="empty">Önümüzde toplantı yok.</p></details>';
    foreach ($liste as $t) {
        $h .= '<section class="wa-gun"><div class="wa-gun-bas"><b>' . e(wa_tarih($t['tarih'])) . '</b>'
            . '<a class="chip" href="' . e($t['grup']) . '" target="_blank" rel="noopener">Programı gruba ilet</a></div>';
        if (!$t['kisiler']) { $h .= '<p class="muted">Bu toplantıda sunum yok.</p></section>'; continue; }
        $h .= '<ul class="wa-liste">';
        foreach ($t['kisiler'] as $k) {
            $h .= '<li><label class="wa-isaret" title="Gönderildi olarak işaretle"><input type="checkbox" aria-label="Gönderildi" data-wa="' . e($k['anahtar']) . '"></label>'
                . '<div class="wa-kim"><b>' . e($k['ad']) . '</b> <span class="c">' . e(WA_TUR[$k['tur']]) . ($k['konu'] !== '' ? ' · ' . e($k['konu']) : '') . '</span>';
            if ($k['tel'] !== '') {
                $h .= '<small class="muted">' . e(pt_telefon_goster($k['tel'])) . '</small>'
                    . '<label class="wa-hitap">Hitap <input type="text" value="' . e($k['hitap']) . '" maxlength="40" autocomplete="off" data-ad="' . e($k['ad']) . '"> hocam</label></div>'
                    . '<a class="chip wa-dugme" href="' . e($k['link']) . '" target="_blank" rel="noopener" data-tel="' . e(wa_numara($k['tel'])) . '" data-govde="' . e($k['govde']) . '">WhatsApp\'ta aç</a>';
            } else {
                $h .= '<small class="wa-eksik">' . e($neden[$k['neden']] ?? 'Telefon yok') . '</small></div>';
            }
            $h .= '</li>';
        }
        $h .= '</ul></section>';
    }
    return $h . '<script>(function(){var K="wa-gonderildi",s={},T=' . json_encode($csrf) . ';try{s=JSON.parse(localStorage.getItem(K)||"{}")}catch(e){}'
        . 'document.querySelectorAll("#wa input[data-wa]").forEach(function(c){var k=c.getAttribute("data-wa");c.checked=!!s[k];c.closest("li").classList.toggle("gitti",c.checked);'
        . 'c.addEventListener("change",function(){if(c.checked)s[k]=1;else delete s[k];c.closest("li").classList.toggle("gitti",c.checked);try{localStorage.setItem(K,JSON.stringify(s))}catch(e){}})});'
        . 'document.querySelectorAll("#wa a.wa-dugme").forEach(function(a){a.addEventListener("click",function(){var c=a.closest("li").querySelector("input[data-wa]");if(c&&!c.checked){c.checked=true;c.dispatchEvent(new Event("change"))}})});'
        . 'function link(i,a){var h=i.value.trim().replace(/\\s+/g," ");a.href="https://wa.me/"+a.getAttribute("data-tel")+"?text="+encodeURIComponent("Merhaba "+(h?h+" ":"")+"hocam,\\n"+a.getAttribute("data-govde"))}'
        . 'document.querySelectorAll("#wa .wa-hitap input").forEach(function(i){var a=i.closest("li").querySelector("a.wa-dugme"),ad=i.getAttribute("data-ad");'
        . 'i.addEventListener("input",function(){link(i,a)});'
        . 'i.addEventListener("change",function(){var v=i.value.trim();if(!v)return;var f=new FormData();f.append("is","hitap");f.append("t",T);f.append("ad",ad);f.append("hitap",v);'
        . 'fetch("akademik.php",{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){i.classList.toggle("hata",!j.ok);'
        . 'if(j.ok)document.querySelectorAll("#wa .wa-hitap input").forEach(function(o){if(o!==i&&o.getAttribute("data-ad")===ad){o.value=v;link(o,o.closest("li").querySelector("a.wa-dugme"))}})}).catch(function(){i.classList.add("hata")})})})})();</script></details>';
}
