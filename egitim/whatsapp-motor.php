<?php
// Akademik program › WhatsApp hatırlatmaları: sıradaki toplantılarda sunum yapacaklara hazır mesajlı wa.me bağlantıları.
// Mesaj gönderilmez; bağlantı WhatsApp'ı ilgili numara ve hazır metinle açar, gönder tuşuna kişi kendisi basar.
// Telefonlar yalnızca sunucudaki asistan kayıtlarından (profil formu / hesap) okunur; depoda numara yoktur.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'whatsapp-motor.php') { http_response_code(403); exit; }

const WA_AY = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
const WA_GUN = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
const WA_SURE = ['seminer' => 25, 'makale' => 10, 'olgu' => 5];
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

// Sunum ekle formunu bu sunumun bilgileriyle dolu açan bağlantı (girişsizse önce giriş, sonra form açılır).
function wa_ekle_link($ad, $tur, $konu, $tarih, $danisman) {
    $p = ['tur' => WA_KUTUP_TUR[$tur], 'sunan' => $ad, 'tarih' => $tarih];
    if ($konu !== '') $p['baslik'] = $konu;
    if ($danisman !== '') $p['danisman'] = $danisman;
    return WA_SITE . 'sunum-ekle.php?' . http_build_query($p, '', '&', PHP_QUERY_RFC3986);
}

// Kişiye gidecek hazır mesaj: sunumun türü ve adı, süre/saat/danışman, son tarihler, siteye yükleme adımları.
function wa_mesaj($ad, $tur, $konu, $tarih, $danisman, $saat, $bugun) {
    $sat = ['Merhaba ' . $ad . ',', ''];
    $ne = ['seminer' => 'seminer sunumunuz', 'makale' => 'makale sunumunuz', 'olgu' => 'olgu sunumunuz'][$tur];
    $sat[] = wa_tarih($tarih) . ' günkü akademik toplantıda ' . $ne . ' var' . ($konu !== '' ? ': "' . $konu . '"' : '') . '.';
    $bilgi = ['Süre: ' . WA_SURE[$tur] . ' dk'];
    if ($saat !== '') $bilgi[] = 'Toplantı saati: ' . $saat;
    if ($danisman !== '') $bilgi[] = 'Danışman: ' . $danisman;
    $sat[] = implode(' · ', $bilgi);
    $iki = date('Y-m-d', strtotime($tarih . ' -14 days'));
    $bir = date('Y-m-d', strtotime($tarih . ' -7 days'));
    if ($iki >= $bugun) $sat[] = 'Danışman hocanızla en geç ' . wa_tarih($iki, false) . ' tarihine kadar iletişime geçmeniz, sunumun ' . wa_tarih($bir, false) . ' tarihinde hazır olması gerekiyor.';
    elseif ($bir >= $bugun) $sat[] = 'Sunumun ' . wa_tarih($bir, false) . ' tarihinde hazır olması gerekiyor.';
    $sat[] = '';
    $sat[] = 'Sunumunuzu siteye yükler misiniz? Yükleyemezseniz dosyayı bana buradan da gönderebilirsiniz.';
    $sat[] = 'Siteye yüklemek için:';
    $sat[] = '1. Şu bağlantıyı açın, kendi hesabınızla giriş yapın (bilgiler hazır doldurulmuş gelir): ' . wa_ekle_link($ad, $tur, $konu, $tarih, $danisman);
    $sat[] = '   Ya da kanuniah.tr › Eğitim › Sunum ekle.';
    $sat[] = '2. Tür, başlık ve sunan bilgisini kontrol edin.';
    $sat[] = '3. "Sunum dosyası"ndan dosyanızı seçin (.pptx, .ppsx ya da PDF) ve Kaydet\'e basın.';
    $sat[] = 'Sunum hemen Materyal kütüphanesinde görünür.';
    $sat[] = '';
    $sat[] = 'İyi çalışmalar.';
    return implode("\n", $sat);
}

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
function wa_liste($program, $kisiler, $bugun, $adet = 4) {
    $out = [];
    $unvan = $program['unvan'] ?? [];
    $saat = preg_replace('/\s*-.*$/', '', (string)($program['saat'] ?? ''));
    foreach ($program['haftalar'] ?? [] as $h) {
        if (($h['tarih'] ?? '') < $bugun) continue;
        if (count($out) >= $adet) break;
        $dan = ($h['danisman'] ?? '') !== '' ? trim(($unvan[$h['danisman']] ?? '') . ' ' . $h['danisman']) : '';
        $sun = [];
        foreach ($h['seminer'] ?? [] as $s) if (($s['ad'] ?? '') !== '') $sun[] = [$s['ad'], 'seminer', (string)($s['konu'] ?? '')];
        foreach ($h['makale'] ?? [] as $a) $sun[] = [$a, 'makale', ''];
        foreach ($h['olgu'] ?? [] as $a) $sun[] = [$a, 'olgu', ''];
        $satir = [];
        foreach ($sun as [$ad, $tur, $konu]) {
            [$tel, $neden] = wa_telefon_bul($ad, $kisiler);
            $metin = wa_mesaj($ad, $tur, $konu, $h['tarih'], $dan, $saat, $bugun);
            $satir[] = ['ad' => $ad, 'tur' => $tur, 'konu' => $konu, 'tel' => $tel, 'neden' => $neden,
                        'link' => $tel !== '' ? 'https://wa.me/' . wa_numara($tel) . '?text=' . rawurlencode($metin) : '',
                        'anahtar' => $h['tarih'] . '|' . $tur . '|' . $ad];
        }
        $out[] = ['tarih' => $h['tarih'], 'kisiler' => $satir,
                  'grup' => 'https://wa.me/?text=' . rawurlencode(wa_toplanti_mesaji($h, $unvan, $saat))];
    }
    return $out;
}

// Sayfa bölümü (HTML). Yalnızca telefon görme yetkisi olanlara basılır.
function wa_bolum($liste) {
    $neden = ['yok' => 'Hesap ya da asistan kaydı bulunamadı (adı programdakinden farklı yazılmış olabilir)',
              'telsiz' => 'Telefon kayıtlı değil (profil formunu doldurmamış)',
              'coklu' => 'Bu ada birden çok kişi uyuyor; numarayı Asistan listesinden kontrol edin'];
    $h = '<details class="ak-gorevler wa-kutu" id="wa"><summary><b>WhatsApp hatırlatmaları</b> <span class="c">Sıradaki ' . count($liste) . ' toplantı</span></summary>'
       . '<p class="muted wa-not">Düğme WhatsApp\'ı kişinin numarası ve hazır mesajla açar; mesajı orada düzenleyip kendiniz gönderirsiniz. Gönderdiklerinizi işaretlemek için kutuyu kullanın (yalnızca bu cihazda tutulur).</p>';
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
                $h .= '<small class="muted">' . e(pt_telefon_goster($k['tel'])) . '</small></div>'
                    . '<a class="chip wa-dugme" href="' . e($k['link']) . '" target="_blank" rel="noopener">WhatsApp\'ta aç</a>';
            } else {
                $h .= '<small class="wa-eksik">' . e($neden[$k['neden']] ?? 'Telefon yok') . '</small></div>';
            }
            $h .= '</li>';
        }
        $h .= '</ul></section>';
    }
    return $h . '<script>(function(){var K="wa-gonderildi",s={};try{s=JSON.parse(localStorage.getItem(K)||"{}")}catch(e){}'
        . 'document.querySelectorAll("#wa input[data-wa]").forEach(function(c){var k=c.getAttribute("data-wa");c.checked=!!s[k];c.closest("li").classList.toggle("gitti",c.checked);'
        . 'c.addEventListener("change",function(){if(c.checked)s[k]=1;else delete s[k];c.closest("li").classList.toggle("gitti",c.checked);try{localStorage.setItem(K,JSON.stringify(s))}catch(e){}})});'
        . 'document.querySelectorAll("#wa a.wa-dugme").forEach(function(a){a.addEventListener("click",function(){var c=a.closest("li").querySelector("input[data-wa]");if(c&&!c.checked){c.checked=true;c.dispatchEvent(new Event("change"))}})})})();</script></details>';
}
