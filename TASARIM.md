# kanuniah.tr tasarım kimliği

Karar tarihi: Salı, 1 Aralık 2026. Onaylayan: Dr. Çağdaş Aydın. Bu dosyadaki kurallar sitenin tüm sayfaları için geçerlidir; görünümle ilgili her değişiklik buna uymalıdır.

## Kesin kurallar
- Slogan, iddialı başlık, şiirsel cümle YOK. Mevcut "Klinikte ihtiyaç duyulan her şey, tek yerde." başlığı ve benzerleri kaldırılır. Sayfada yalnızca bölüm adları ve işlevsel bilgiler kalır.
- Kullanılmayacaklar: tuğra, hamsi simgesi, "61" plaka kodu, sayfanın en üstünde renkli şerit, Trabzonspor logosu.
- Alt bilgide mutlaka: "Hazırlayan: Dr. Çağdaş Aydın" (yanında başka bir şey yok).
- Tüm site metni Türkçe. Tarihlerde gün adı olur.
- Siteyi hafif tut: ikon fontu ekleme; ikonlar gerekiyorsa satır içi SVG. Yazı tiplerini mümkünse `/assets/fonts` altında kendi sunucundan yükle (woff2), yoksa Google Fonts.

## Renkler (CSS değişkenleri)
```css
:root{
  --bordo:#6E1423; --bordo-2:#5A1020; --bordo-3:#4A0C19; --bordo-4:#33070F; --bordo-5:#2A050C;
  --bordo-izgara:#7A2232; --bordo-cizgi:#B8566A; --bordo-acik:#D9AEB5;
  --mavi:#7CC0EA; --deniz:#2F7FB5; --mavi-koyu:#0E2A3D;
  --zemin:#F5F2EE; --kart:#FFFFFF; --kenar:#E2D6D2;
  --metin:#2A0F14; --metin-2:#6B5A5D; --acik-metin:#F6EDEE;
}
```
`theme-color` meta değeri: `#6E1423`.

## Yazı tipleri
- Başlıklar: Fraunces (400/500)
- Gövde: IBM Plex Sans (400/500)
- Teknik/sayısal küçük ayrıntılar: IBM Plex Mono

## Sayfa yapısı
- **Başlık (tüm sayfalar):** bordo zemin. Solda logo + "Kanuni EAH", altında küçük mono "1495" (açık mavi). Sağda mevcut menü + "Uygulamayı ekle" butonu (açık mavi zemin, koyu mavi yazı, hap biçimi). Mobilde menü mevcut düzende kalır/katlanır; buton görünür kalır.
- **Giriş bölümü (yalnızca ana sayfa):** bordo zemin + 16 px milimetrik ızgara; büyük başlık "Aile Hekimliği Kliniği" (Fraunces); altında mevcut "Son denetim: <gün>, <tarih>" satırı; sağda küçük mono "40.96° K / 39.82° D" (Kanuni EAH; Google Haritalar bağlantısı); en altta siluet SVG'si (aşağıda).
- **Diğer sayfaların başlık bölümü:** aynı bordo zemin ve ızgara, siluetsiz; altta yalnızca ince deniz/EKG çizgisi.
- **Bölüm ayırıcı:** yıldız + molekül halkası şeridi (aşağıda).
- **Kartlar:** beyaz zemin, `--kenar` 0.5–1 px kenarlık, başlık Fraunces 16–17 px, açıklama `--metin-2`. Kenarlarda bordo ve mavi sırayla.
- **Alt bilgi (tüm sayfalar):** bordo zemin, üstte 4 px açık mavi çizgi; solda üç dalga simgesi + "Trabzon Kanuni Eğitim ve Araştırma Hastanesi", sağda "Hazırlayan: Dr. Çağdaş Aydın". Mevcut "Önemli not" ve "Kaynak ilkesi" notları korunur, yeni renklerle.

## Logo (satır içi SVG)
```html
<svg width="30" height="30" viewBox="0 0 30 30" aria-hidden="true"><path d="M15 2 L18.2 11.8 L28 15 L18.2 18.2 L15 28 L11.8 18.2 L2 15 L11.8 11.8Z" fill="none" stroke="#7CC0EA" stroke-width="1.2"/><path d="M7 15 H11.5 L13 12 L15 19 L17 10 L18.5 15 H23" fill="none" stroke="#F6EDEE" stroke-width="1.2" stroke-linejoin="round"/></svg>
```
Mevcut klinik amblemi varsa: başlıkta bu logo kullanılır; amblem PWA ikonu ve sunumlarda kalabilir (sahibine sor, karar verilmediyse amblemi PWA ikonu yap).

## Motifler

- **Siluet (yalnızca ana sayfa):** soldan sağa Ayasofya + çan kulesi, Ortahisar surları, Kanuni Evi (pencereleri ışıklı), Zağnos Paşa Köprüsü, Gülbahar Hatun Camii, Boztepe; arkada eş yükselti eğrili dağlar ve Sümela; deniz çizgisi EKG trasesi. SVG `tools/build_pages.py` içindeki ana sayfa bölümündedir.
- **Sayfa başı:** bordo zemin üzerinde 16 px milimetrik ızgara; ana sayfa dışındaki sayfalarda siluet yok, altta yalnızca ince deniz/EKG çizgisi.
- **Bölüm ayırıcı:** yıldız + molekül halkası şeridi (`section.block::before`, satır içi SVG desen).
- **Alt bilgi:** üç dalga simgesi + kurum adı; sağda yalnızca "Hazırlayan: Dr. Çağdaş Aydın".

## Açıklama balonları (yalnızca ana sayfa siluetinde)

Metinler onaylıdır, kelimesi kelimesine kullanılır (`assets/site.js` sonundaki balon bölümü):

- **Ayasofya:** Geç Bizans dönemi yapısı; Selçuklu taş işçiliğiyle Bizans üslubunu birleştirir.
- **Ayasofya çan kulesi:** 1427 tarihli, dört köşeli kule.
- **Trabzon Kalesi surları:** Kenti Yukarı, Orta ve Aşağı Hisar olarak üçe ayıran surlar.
- **Kanuni Evi:** Bugün Kanuni Sultan Süleyman Osmanlı Kültürevi. Kanuni 1495'te Trabzon'da doğdu.
- **Zağnos Paşa Köprüsü:** Zağnos Vadisi üzerindeki tarihî köprü.
- **Gülbahar Hatun Camii:** Yavuz Sultan Selim, annesi Gülbahar Hatun adına 1514'te yaptırdı.
- **Boztepe:** Kente yukarıdan bakan tepe.
- **Sümela Manastırı:** Maçka'da, Altındere Vadisi'nde kayalıklara oyulmuş manastır.

Kaynaklar: Ayasofya ve çan kulesi — Küre Ansiklopedi (Trabzon Ayasofya Müzesi); surlar — Pegasus Trabzon rehberi; Kanuni 1495 — KTÜ Trabzon tanıtımı; Kültürevi adı — Karar/AA; Gülbahar Hatun 1514 — KTB Trabzon kataloğu (bazı kaynaklarda 1515); Sümela — Pegasus rehberi. Kanuni'nin bu evde doğduğu tartışmalıdır; metin bunu iddia etmez, öyle de kalmalı.

## Uygulama notları

- Yazı tipleri `assets/fonts/` altından yüklenir (woff2, latin + latin-ext; OFL lisansları aynı klasörde). Google Fonts kullanılmaz.
- Yalnızca açık tema vardır; koyu tema renkleri kaldırıldı.
- Sayfa iskeletleri `tools/build_pages.py` ile üretilir. Eğitim (`egitim/`) sayfalarında yalnızca baş, üst menü ve alt bilgi yenilenir; `<main>` içi korunur. Eğitim bölümünde alt notlar yoktur, yalnızca kurum ve hazırlayan satırı vardır.
- "Uygulamayı ekle": `manifest.webmanifest` güncellendi, ikonlar `assets/icons/` altında (bordo zeminli amblem). Service worker `tools/build_pwa.py` ile üretilen mevcut `sw.js`'dir (ağ öncelikli sayfalar, çevrimdışı önbellek); `/egitim/` altını hiç önbelleğe almaz. Devir notundaki basit `sw.js` bunun yerine geçmez, çünkü yayın adımı `sw.js`'yi her yüklemede yeniden üretir.
- Tarihlerde gün adı: `assets/site.js` içindeki `fmt()` tarihi "29 Kasım 2026 Pazar" biçiminde verir; ana sayfadaki son denetim satırı "Pazar, 29 Kasım 2026" biçimindedir.
- Favicon (`assets/favicon.svg`, `favicon.ico` 16/32/48, `assets/icons/favicon-192.png`): başlıktaki logo (yıldız + EKG), bordo yuvarlak köşeli zemin üzerinde, küçük boyutta okunsun diye çizgiler kalın. Ana ekran/uygulama ikonu bordo zeminli amblem olarak kalır.
