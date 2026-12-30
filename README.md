# kanuniah.tr

Trabzon Kanuni Eğitim ve Araştırma Hastanesi Aile Hekimliği Kliniği'nin bilgi portalı: rehberler ve mevzuat, haftanın makaleleri, klinik araçlar.

## Yapı

- Statik site: HTML + CSS + JS, sunucu tarafı kod ya da veritabanı yok.
- İçerik `data/` altındaki JSON dosyalarında:
  - `rehberler.json` – rehber ve mevzuat kaynakları
  - `temel-makaleler.json` – Makaleler sayfasındaki kalıcı kitaplık (konuya göre önemli eski çalışmalar)
  - `makaleler.json` – Haftanın makaleleri sayfası (her hafta `issues` dizisinin başına yeni sayı eklenir)
  - `meta.json` – son kontrol tarihi ve güncelleme günlüğü
  - `mamalar.json` – enteral/oral beslenme ürünleri kataloğu (alanlar aşağıda)
  - `inr-algoritma.json` – varfarin idame doz algoritmasının eşikleri (aşağıda)
  - `sut.json` – "Reçete ve rapor" aracının verisi (aşağıya bakın)
  - `etkilesim/` – ilaç etkileşimi aracının verisi (aşağıya bakın)
  - `araclar.json` – ana sayfa araması için araç dizini (**üretilir**, elle düzenlenmez; aşağıya bakın)
- Sayfa iskeletleri `tools/build_pages.py` ile üretilir (üst menü, alt bilgi, sitemap). Betik sonunda `tools/build_pwa.py`'yi de çalıştırır.
- `tools/validate.py` veri dosyalarını denetler; yayın akışı hatalı veriyi yayına almaz.
- `tools/check_links.py` rehberlerdeki bağlantıları denetler (bkz. [Bağlantı denetimi](#bağlantı-denetimi)).
- Araçlar: `assets/araclar.js` temel hesaplayıcılar. Ek araç grupları ayrı dosyalardadır ve `araclar.js`'e dokunmadan
  aynı kart görünümüyle listeye eklenir: `assets/arac-mama.js` (enteral beslenme; ayrıca ek kartlar için ortak katman
  `window.KanuniEk`) ve `assets/arac-inr.js` (varfarin idame doz ayarı). Script sırası önemlidir:
  `araclar.js` → `arac-mama.js` → `arac-inr.js`. Hiçbir araç değer kaydetmez ya da göndermez.
- Testler: `node --test` (repo kökünden; `tests/*.test.js`). Formül ve eşik değişikliklerinde bilinen örneklerle test ekleyin.

### `data/mamalar.json` alanları

Her ürün **yalnızca üreticinin resmi ürün sayfasında** doğrulanan değerlerle eklenir; doğrulanamayan ürün eklenmez.

| Alan | Açıklama |
|---|---|
| `id`, `ad` | Tekil kimlik, ürün adı |
| `uretici` | `Nutricia`, `Abbott`, `Nestlé` ya da `Fresenius Kabi` |
| `tur` | Liste: `standart`, `yuksek-enerji`, `yuksek-protein`, `diyabetik`, `bobrek`, `lifli`, `peptit`, `immun` |
| `form` | `sivi` ya da `toz` |
| `yol` | `tup`, `oral` ya da `oral-tup`; sayfada belirtilmemişse `null` |
| `kcal_ml`, `protein_100ml`, `lif_100ml` | Kullanıma hazır ürün için (toz üründe standart sulandırmada) enerji kcal/mL, protein ve lif g/100 mL. Şişe başına verilen değerler 100 mL'ye çevrilir. Lif sayfada belirtilmemişse `null` (0 değil). |
| `osm`, `su_100ml` | İsteğe bağlı: ozmolarite (mOsm/L) ve su (mL/100 mL) |
| `ambalaj_ml` | Sıvı üründe şişe/paket hacmi; sayfada yoksa `null` |
| `ambalaj_g`, `olcek_g`, `olcek_ml` | Toz üründe kutu ağırlığı, bir ölçek (g) ve bir ölçekle hazırlanan hacim (mL) |
| `not` | İsteğe bağlı kısa açıklama (aroma farkı, özel içerik, hesaplama notu) |
| `kaynak` | Üreticinin resmi ürün sayfası (https; alan adı `validate.py`'deki listede olmalı) |
| `dogrulama` | Değerlerin kaynakta son kontrol edildiği tarih (YYYY-AA-GG) |

## Ana sayfa araması

### Makalelerin önem puanı (haftalık güncellemede uygulanır)

Her makalenin `score` alanı beş bileşen taşır, toplam en fazla 10: `kanit` 1–3, `poem` 0–1, `bb` 0–2, `etki` 0–2, `tr` 0–2. Tanımlar `data/makaleler.json` içindeki `scoring.note` alanındadır; kartta nokta sayısı toplamın yarısıdır (en az 1).

`tr` (Türkiye'ye uygunluk) iki sorunun toplamıdır (veri bulunamayan durum aşağıda) ve makalenin `tr` nesnesinde gerekçesiyle tutulur:

- `sorun` (0/1): Sorun bizde de önemli mi? Türkiye istatistiği (TÜİK, Sağlık Bakanlığı, ulusal yaygınlık çalışmaları, GLOBOCAN) **ya da** tarihli güncel gündem (Bakanlık duyurusu, Meclis, SUT ve mevzuat değişikliği, dernek açıklaması). Gündem tek başına yeter; gerekçede "Gündem:" diye, tarihiyle yazılır. Hastane tanıtım bültenleri gündem sayılmaz.
- `uygulama` (0/1): Burada uygulanabilir mi? İlaç ya da aşı TİTCK aktif ürün listesinde mi (`data/ilac-urun.json`), yöntem ülkemizde ASM'de ya da sevkle yapılabiliyor mu? SGK ödemese de önerilebildiği için ücretli olan 1 alır; "SGK ödemiyor" gerekçeye yazılır. Araştırma aşamasındaki ya da ruhsatsız ilaç, ülkemizde karşılığı olmayan sistem düzeyi girişim (postayla kit, para ödülü, yazılıma gömülü uyarı gibi) 0 alır. Olumsuz bulgu, sınanan şey ülkemizde kullanılıyorsa 1 alır.
- `gerekce`: bir iki cümle, sayılarıyla. `kaynak`: `{ad, url}` listesi. `tarih`: kaynaklara bakılan gün.
- Kaynak bulunamayan soru tahminle doldurulmaz: soru alanına 0 yazılır ve adı `eksik` listesine eklenir; kartta "veri bulunamadı" görünür. `eksik` listesi doluysa `score.tr` şöyle verilir: iki soru da eksikse ya da öbür sorunun yanıtı evetse 1 (ortadaki nötr puan); öbür sorunun yanıtı kaynağa dayanan "hayır" ise 0. Yani veri eksikliği tek başına 0 getirmez, kaynaklı bir "hayır" getirir. `sorun` 1 ise en az bir kaynak zorunludur.

`tools/validate.py` bu alanları denetler.

Ana sayfadaki arama kutusu rehberleri (mevzuat dahil), tüm sayıların makalelerini ve araçları birlikte arar.
Araçlarda adı, kısa açıklaması, anahtar kelimeleri (`kw`) ve grup adı taranır. Başlığında eşleşen kayıtlar önce gelir;
Enter ilk sonuca gider.

Araç tanımları `assets/araclar.js` içinde durduğu için ana sayfa bunları `data/araclar.json`'dan okur. Bu dosyayı
`tools/build_pwa.py`, `assets/araclar.js` ve `assets/arac-*.js` dosyalarındaki `id`, `g`, `t`, `d`, `kw` alanlarından
çıkarır (JS dosyaları değiştirilmez). Yeni bir `arac-*.js` eklerken araç nesnelerinde bu alanları aynı adlarla kullanın.

## Çevrimdışı çalışma (PWA)

Site telefona ya da bilgisayara uygulama olarak kurulabilir (Android/Chrome: menü → *Uygulamayı yükle*;
iPhone/Safari: Paylaş → *Ana Ekrana Ekle*) ve bir kez açıldıktan sonra internetsiz de çalışır.

- `sw.js` (service worker) **üretilen** bir dosyadır: `tools/build_pwa.py` tüm `.html` sayfalarını, `data/*.json`
  dosyalarını ve `assets/` altındaki her dosyayı önbellek listesine yazar. Sonradan eklenen `assets/arac-*.js`
  dosyaları da kendiliğinden listeye girer; listede olmayan bir varlık istenirse ilk açılışta önbelleğe eklenir.
- Sürüm numarası bu dosyaların içeriğinden hesaplanır. Bir rehber, makale ya da araç değişince `sw.js` değişir,
  tarayıcı yeni sürümü kurar ve eski önbelleği siler.
- Sayfalar ve `data/*.json` önce ağdan istenir (çevrimiçiyken hep güncel), ağ yoksa önbellekten verilir.
  CSS/JS/görseller önbellekten verilir; Google Fonts arka planda tazelenir.
- Yayın akışı her yüklemeden önce `python3 tools/build_pwa.py` çalıştırır; bu yüzden `sw.js` hiçbir zaman
  yayındaki veriden geri kalmaz. Yerelde veri düzenledikten sonra da çalıştırmanız, repodaki `sw.js`'i güncel tutar.
- Ikonlar (`assets/icon-*.png`, `assets/apple-touch-icon.png`) `assets/emblem.svg`'den üretilmiştir;
  amblem değişirse yeniden üretilmeleri gerekir.
- Service worker yalnızca HTTPS'te ya da `localhost`'ta çalışır. Yerel denemede önbellek kafa karıştırırsa
  tarayıcının geliştirici araçlarında *Application → Service workers → Unregister* yapın.

## Bağlantı denetimi

`.github/workflows/link-check.yml` her gece 04:17'de (TSİ; elle de *Actions → Bağlantı denetimi → Run workflow*)
`data/rehberler.json`'daki tüm ana ve ek bağlantıları (`url`, `alt[].url`, arşiv kayıtları dahil) dener:

- **Kırık**: 404, 410 ve diğer kesin 4xx hataları ya da çözülemeyen alan adı. Bunlar `kirik-link` etiketli
  **tek bir issue**'da listelenir; issue yoksa açılır, varsa gövdesi güncellenir, kırık kalmayınca kapatılır.
- **Doğrulanamadı**: zaman aşımı, 401/403/429, 5xx, bağlantı ya da TLS hatası. Türk devlet siteleri yurt dışı
  IP'lerini (GitHub sunucuları) engelleyebildiği için bunlar kırık sayılmaz; aynı issue'da ayrı bölümde ve
  iş akışı özetinde listelenir. Gerekirse Türkiye'den elle kontrol edin.

Her bağlantı başarısız olursa 3 sn sonra bir kez daha denenir. Yerelde: `python tools/check_links.py --out rapor.md`.

## İlaç etkileşimi aracı

Araçlar sayfasındaki "İlaç etkileşimi denetleyici" kartı `assets/arac-etkilesim.js` ile çalışır; kartı kendisi ekler,
`assets/araclar.js`'e bağımlı değildir. Kullanıcı 2–15 ilaç girer; tüm ikili etkileşimler DDInter ciddiyet düzeyine
(Major/Moderate/Minor) göre listelenir. Varfarin, DOAK, QT uzatan ve serotonerjik kombinasyonlar için üstte ayrı uyarı kutusu çıkar.

- **Veri kaynağı:** [DDInter](https://ddinter.scbdd.com/) indirme dosyaları, lisans **CC BY-NC-SA 4.0**. Atıf kartın altında yazılıdır;
  bu klasördeki türetilmiş veri de aynı lisansla paylaşılır. Sitede ticari kullanım yoktur.
  Şu anki veri, resmî sayfaya derleme ortamından erişilemediği için DDInter'in sekiz indirme dosyasının GitHub'daki bir kopyasından
  (`hitesh19426/ddinter-main`, 2024) üretildi; dosyaların SHA-256 özetleri `ilaclar.json` içindeki `meta.dosyalar`da. Resmî
  indirme sayfasındaki dosyalarla yeniden üretilmesi önerilir.
- **Eşleme tablosu:** `tools/etkilesim/ilaclar.tsv` (Türkçe etken madde → DDInter İngilizce adı, diğer adlar, etiketler).
  Etiketler (`vka`, `doak`, `kanama`, `nsaii`, `qt`, `sero`, `mao`, `3a4g`, `3a4`, `ind`, `pgpg`, `1a2g`, `statin3a4`, `raas`, `k`,
  `diur`, `tiyazid`, `loop`, `pde5`, `nitrat`) uyarı
  kutularını ve sınıf notlarını belirler. QT etiketi CredibleMeds "bilinen TdP riski" listesine dayanır.
- **Üretilen dosyalar:** `data/etkilesim/ilaclar.json` (kart açılınca yüklenir, ~45 KB) ve `data/etkilesim/ilac/<id>.json`
  (yalnızca seçilen ilaçlar yüklenir). Elle düzenlenmez, yeniden üretilir:
  ```
  python3 tools/etkilesim/derle.py <DDInter CSV klasörü>
  node --test tools/etkilesim/test_etkilesim.js
  ```
- **Mekanizma ve öneri:** DDInter indirme dosyalarında yalnızca ciddiyet düzeyi vardır. Kartta mekanizma/öneri olarak görünen metinler
  kliniğin eklediği sınıf notlarıdır (`KURAL` dizisi); her DDInter kaydında ilgili ilacın DDInter sayfasına bağlantı verilir.
- **Ciddi sınıf kuralları (`CIDDI` dizisi):** klinik incelemede DDInter verisinde eksik ya da düşük düzeyde bulunan çiftler, DDInter
  düzeyinden bağımsız olarak "Ciddi" grubunda ve kaynak künyesiyle (PubMed) gösterilir: PDE5 inhibitörü + nitrat (kontrendike),
  tizanidin + siprofloksasin/fluvoksamin (kontrendike), lityum + ACEİ/ARB/tiyazid/kıvrım diüretiği/NSAİİ, digoksin + amiodaron/
  verapamil/klaritromisin/dronedaron, kolşisin + güçlü CYP3A4/P-gp inhibitörleri. Metformin seçildiğinde (tek başına da) eGFR < 30
  kontrendikasyonu için bilgi kutusu çıkar (`BILGI`).
- **Bilinen kapsam sınırı:** DDInter indirme dosyaları yalnızca A, B, D, H, L, P, R, V ATC gruplarını kapsar. İki ilacın da bu grupların
  dışında kaldığı çiftler (ör. SSRI + tramadol, ACEİ + spironolakton) veride yoktur; kart bunları "kontrol edilemeyen çiftler" olarak
  ayrıca gösterir, sınıf kuralına uyanlar için not düşer. Listedeki 29 ilaç (ör. dabigatran, gliklazid, metamizol) DDInter verisinde
  hiç yoktur; bunlar için yalnızca sınıf uyarıları çalışır.
- Yeni ilaç eklemek: `ilaclar.tsv`'ye satır ekleyin, `derle.py`'yi çalıştırın, testlerin geçtiğini görün. Testler bilinen eşlemeleri,
  Türkçe ad ile İngilizce adın ses uyumunu, bilinen etkileşimleri (varfarin + NSAİİ, SSRI + tramadol, klaritromisin + statin) ve
  her ciddi sınıf kuralını denetler.

## Reçete ve rapor aracı

`assets/arac-sut.js` araçlar sayfasına bir kart ekler: etken madde ya da tıbbi malzeme aranınca reçete türü, SGK ödeme listesi (Ek-4/A), rapor gereği, raporu düzenleyecek uzman, raporla yazabilecek hekimler, SUT maddesi, metinden kısa alıntı ve kaynak tek kartta görünür. Veri `data/sut.json`'dadır.

- Kapsam: aile hekimliğinde sık kullanılan 150 etken madde (antihipertansif, antidiyabetik, statin, antikoagülan/antiagregan, KOAH/astım, antidepresan, antipsikotik, demans, osteoporoz, PPI, opioid/analjezik) ve 4 tıbbi malzeme raporu (hasta bezi, havalı yatak, oksijen konsantratörü, enteral ürün).
- Kaynaklar `tools/kaynak/sut/` klasöründedir (her dosyanın kaynağı ve tarihi o klasörün README'sinde). Başka site, özet ya da hafıza kullanılmaz.
  - **Reçete türü**: TİTCK SKRS e-reçete aktif ürün listesi; kaydın `atc` alanındaki ATC adlarına sahip ürünlerin "Reçete Türü" değerleri (birden fazla renk varsa hepsi). Aktif listede ürünü olmayan etken maddede `null`.
  - **SGK ödeme**: 29.08.2026 SUT paketindeki Ek-4/A + sonrasında yayımlanan iki değişiklik dosyası (2026/37 ve 25.09.2026 İGÖK); TİTCK ürünleri barkodla eşlenir, en az bir ürün Ek-4/A'da aktifse `true`. 29.08 ile 23.09 arasındaki haftalık SGK duyuruları klasörde olmadığından işlenmedi; bu `odemeNot`'ta yazar.
  - **Rapor, uzman, yazabilen hekim, madde**: önce `sut-guncel-2026-08-29.docx`; SUT'ta ilaca özel hüküm yoksa aynı paketteki EK-4/F (rapor ile verilen ilaçlar; SUT 4.1.8'e göre raporla tüm hekimler) ve EK-4/E (reçeteleme kuralları). Madde numaraları `sut` alanında `4.2.28.A-1`, `EK-4/F 51`, `EK-4/E 13-3` biçimindedir. `.doc` dosyaları LibreOffice ile docx'e çevrilerek, EK-4/F madde numaraları antiword çıktısından okunur. Tüm belgelerde üstü çizili (yürürlükten kalkmış) hükümler yok sayılır. Her kayıtta madde numarası (`sut`) ve metinden kısa alıntı (`alinti`) vardır; alıntılar RG değişiklik notları "(Ek:/Değişik:/Mülga: … Yürürlük: …)" çıkarılmış metinle birebir aynıdır, " … " ayrı parçaları ayırır. Etken madde SUT'ta adıyla değil sınıfıyla geçiyorsa (ör. SSRI, bifosfonat, analog insülin) eşleme `not` alanında yazar.
  - **Tıbbi malzeme**: SUT 3.3.34 (hasta bezi), 3.3.6/3.3.6.B (oksijen konsantratörü), 4.2.8.A (enteral ürün) ve EK-3/C listeleri. Havalı yatak kaynaklarda bulunamadı.
- Metinde bulunamayan alan `null` bırakılır; sayfada "kaynakta doğrulanamadı" yazar. SUT, EK-4/F ve EK-4/E'de hükmü bulunmayan ilaçlar (ör. çoğu ACE inhibitörü, KKB, beta bloker, PPI, GLP-1) için rapor alanları boştur; bu listelerde yer almamaları rapor gerekmediğine işaret edebilir, ancak metinde açıkça yazmadığından alan doldurulmaz.
- Alan değerleri: `recete` [beyaz | kirmizi | yesil | mor | turuncu] (yalnız ilaçta); `odeme` true | false (+ `odemeNot`); `rapor` gerekmez | uzman-hekim | saglik-kurulu | kosullu; `raporUzman` ve `yazabilir` metin listesi (`raporUzman: []` yalnızca rapor gerekmezse); `sut` madde listesi, `sutUrl` ve `alinti` birlikte.
- `durum`, dolu alan sayısına göre `dogrulandi`, `kismen` ya da `dogrulanamadi` olmalıdır. Kaynaklar güncellenince üst düzey `checked` ve kayıtların `kontrol` tarihi yenilenir; sayfadaki "SUT sık değişir; son kontrol: …" uyarısı `checked`'ten gelir.
- `tools/validate.py` bu kuralları denetler; bağlantılar yalnızca mevzuat.gov.tr, resmigazete.gov.tr, sgk.gov.tr ve titck.gov.tr olabilir, `dosya` alanındaki kaynak dosyalar repoda bulunmalıdır.
- Durum (28.09.2026): 94 kayıt tüm alanlarıyla, 54 kayıt kısmen dolu; 6 kayıtta hiçbir alan doğrulanamadı.

## Yerelde açmak

```
python -m http.server 8000
```
Tarayıcıda `http://localhost:8000`.

## Materyal kütüphanesi (`egitim/kutuphane.php`)

Asistan seminerleri, makale ve olgu sunumları ile hoca sunumlarının konuya göre dizini. Giriş gerektirir; arama motorlarına kapalıdır.

- Dosyalar depoda değil, sunucuda durur: `egitim/arsiv/Kütüphane/<Tür klasörü>/<dosya>` (Seminerler, Makale Sunumları, Olgu Sunumları, Hoca Sunumları, Rehberler). FTP ile yüklenir; `yonetim.php` da aynı klasörü yönetir.
- Dizin sunucuda `egitim/arsiv/Kütüphane/.kutuphane.json` dosyasındadır (depoda değil) (başlık, tür, grup, konu, sunan, danışman, yıl, dosya yolu, slayt metninden arama anahtarları). Sayfa bunu `kutuphane.php?veri=1` ile alır; arama tarayıcıda yapılır (`assets/kutuphane.js`).
- Dosya ve klasör adları `ortak.php` içindeki `ad_temizle` kuralına uyar: harf, rakam, boşluk ve `. _ - ( ) , ;`. Ad biçimi: `Konu - Başlık - Sunan (Yıl).pptx`; konu başta olduğu için aynı konu alfabetik sırada yan yana gelir.
- Yeni sunum eklemek: `yonetim.php` ile dosyayı ilgili tür klasörüne yükle. `kutuphane.php?veri=1` dizinde olmayan dosyaları da adından okuyarak listeler (konu mevcut bir konuyla aynıysa o gruba girer, ad biçime uymuyorsa "Yeni eklenenler" altına düşer); dosyası silinen kayıtlar listeden çıkar. Danışman ve slayt metni araması için `.kutuphane.json`'a kayıt eklemek isteğe bağlıdır. Depoya gönderme gerekmez.
- Asistanların kendi eklemesi: `egitim/sunum-ekle.php` (giriş gerekli; asistan Seminer/Makale/Olgu, yönetici tüm türler). Form sunan, tarih, danışman, konu (yeni konuda grup), başlık ve makale sunumunda makale adı/dergi/yıl (PMID/DOI isteğe bağlı) ister. Tek kontrol: aynı sunum ikinci kez eklenmez (aynı dosya ya da aynı sunan + başlık). Dosya `Konu - Başlık - Sunan (Yıl).uzantı` adıyla tür klasörüne yazılır; slayt metni arama anahtarı olarak kayda girer (`sunum-oku.php`). Kayıt `.kutuphane.json`'a eklenir (`sha1`, `added`, `by`, makalede `article`); önceki dizin `.kutuphane.onceki.json` olarak saklanır. Yükleme sınırı `egitim/.user.ini`.
- Eğitim sayfasında ayrı bir "Dosyalar" kutusu yoktur; `dosyalar.php` yalnızca dosya sunar (ve klasör gezintisi için kalır).
- Türler: Seminer, Makale Sunumu, Olgu Sunumu, Hoca Sunumu, Rehber. Konu haritası ve dizin üretim betikleri site sahibindedir (`kanuniah_arsiv/_tools`).

## Yayın

`main` dalına her gönderimde `.github/workflows/deploy.yml` önce `tools/build_pwa.py` ile araç dizinini ve
service worker'ı üretir, veriyi denetler, sonra siteyi FTP ile hostinge yükler.
Repo ayarlarında (Settings → Secrets and variables → Actions) şu gizli değerler tanımlı olmalı:

| Secret | Değer |
|---|---|
| `FTP_SERVER` | DirectAdmin FTP sunucu adresi |
| `FTP_USERNAME` | Site için açılan FTP hesabının kullanıcı adı |
| `FTP_PASSWORD` | O hesabın şifresi |
| `FTP_DIR` | Yükleme klasörü, ör. `/domains/kanuniah.tr/public_html/` (sonu `/` ile bitmeli) |

## İçerik kuralları

- Yalnızca resmi kaynaklara link; belge kopyası yok.
- Özetler kendi cümlelerimizle; kaynaktan uzun alıntı yok.
- Yeni sürüm gelince eski kayıt silinmez, `status: "arsiv"` yapılır.
- Hasta verisi hiçbir koşulda eklenmez.

### `data/inr-algoritma.json`

Varfarin aracının eşikleri koddan ayrı tutulur ve **Kim YK ve ark. J Thromb Haemost 2010;8:101–6, Tablo 1**'den
birebir alınmıştır. Kaynağın kopyası `tools/kaynak/inr/kim-2010-tablo1.json`'dadır; `tests/arac-inr.test.js`
iki dosyayı satır satır karşılaştırır (eşik, %, koşul, doz atlama, kontrol zamanı). Tablo değişirse önce kaynak kopyası,
sonra veri dosyası güncellenir.

- `hedefler["2-3"]`, `hedefler["2.5-3.5"]`: artan INR sırasında satırlar. INR, `ust` değeri (dahil) kendisinden
  büyük ya da eşit olan ilk satıra düşer; son satırda `ust: null`.
- `degisim`: haftalık dozda % (`null` = tablo yeni doz vermiyor). `kosul`: `"iki-olcum"` (önceki INR de aralığın aynı
  tarafındaysa uygulanır; araç önceki INR'yi sorar) ya da `"aciklanamiyor"`. `atla`: `0`, `1` (1 gün ara),
  `"inr-aralikta"`, `"kes"`. `kontrol_gun` / `kontrol_metin`: sonraki INR. `yildiz`: klinik yargıyla sapılabilir.
- Tablodaki K vitamini dozları kullanılmaz; `yuksek_inr` Holbrook 2012 uyarılarını (INR 4,5–10, > 10, kanama)
  doz vermeden gösterir.

### Kaynak dosyaları (`tools/kaynak/`)

Bulut ortamının erişemediği resmi metinlerin kopyaları (SUT güncel metni, SGK/TİTCK listeleri, Kim 2010 Tablo 1,
Mearns 2014). Sunucuya yüklenmez. SUT 4.2.8.A kartı `tools/kaynak/sut/sut-guncel-2026-08-29.docx` içindeki
yürürlükteki (üstü çizili olmayan) metinden hazırlanmıştır.

## Asistan profil formu (`egitim/profil.php`)

- Bireysel asistan hesabı ilk girişte şifresini belirleyince tek sayfalık forma yönlenir; profili boş mevcut asistanlar bir sonraki girişte aynı formu görür ("Şimdilik geç" o oturum için geçer, sonraki girişte yine sorulur). Doldurduktan sonra Eğitim sayfasındaki **Profilim** kutusundan istediği zaman düzenler. Ortak hesap, başasistan, hoca, puantaj sorumlusu ve admin için zorunlu değildir.
- Alanlar: başlangıç tarihi; `PT_ROTASYONLAR`daki 9 rotasyon için "tamamladım" işareti + tarih aralığı; şu an nerede (klinik / rotasyon / Eğitim ASM); Eğitim ASM birimi (`PT_ASM_BIRIMLER`); cep telefonu. Doğum tarihi, T.C., adres sorulmaz.
- Girilenler onay beklemeden geçerlidir. Başlangıç tarihi ve rotasyonlar `.htpuantaj.php`ye yazılır (rotasyon kayıtları `kaynak: profil` ile işaretli, kendi aralığıyla puantaj hesabına girer); yer, ASM birimi ve telefon asistan kaydındaki `profil` alanında durur. Her değişiklik `profil_log`a (zaman, hesap, alan, önce/sonra) yazılır; telefon numarası kayda yazılmaz, yalnızca "güncellendi" denir. Denetim: Puantaj › Kişiler › "Profil değişiklik kaydı".
- Mevcut veriye dokunulmaz: puantaj sorumlusunun girdiği başlangıç tarihi ve rotasyon kayıtları formda salt okunur görünür, asistan bunları ezemez (değişiklik puantaj yetkilisinden). Yalnızca profil formunun kendi yazdığı kayıtlar asistan tarafından düzenlenir/kaldırılır.
- Telefon yalnızca admin, başasistan ve puantaj sorumlusuna görünür (Puantaj › Kişiler › "Asistan profil bilgileri"); hoca görmez.

## Tez takibi (`egitim/tez.php`)

Tıpta ve Diş Hekimliğinde Uzmanlık Eğitimi Yönetmeliği Md. 17/2-d, 19, 20, 21 özetine göre tez süreleri. Hukuki yorum değildir; resmî metinle teyit edilmeli (13.9.2025 değişikliği tez maddesi için henüz kontrol edilmedi).

- **Kim görür:** asistan kendi tezini, hoca yalnız danışmanı olduğu asistanları, admin hepsini. Başasistan ve puantaj sorumlusu göremez. Yetki kontrolü `tz_erisim()` (`tez-motor.php`).
- **Danışman:** hoca hesaplarından seçilir (en çok 3). Asistan yalnız ilk seçimi yapar; sonraki değişiklik admin'indir (Md. 19/3).
- **Süreler** (`tz_hesapla()`): puantajdaki asistan başlangıç tarihi + `TZ_EGITIM_AY` (36). Konu ve danışman: ilk yarı (18. ay) bitmeden; danışman izlemi: son izlemden (yoksa atanma tarihinden) 3 ay sonra, danışman tarih + kısa not girer; teslim: eğitim bitiminden 3 ay önce; jüri incelemesi: tesliminden 1 ay; düzeltme: sonuç tarihinden 6 ay (ya da elle girilen son tarih). "Yaklaşıyor" eşikleri `tez-motor.php` başındaki `TZ_UYARI_*` sabitleridir.
- **Veri:** `egitim/.httez.php` (sunucuda, depoda yok, 0600; asistan `id`'sine bağlı). Puantaj ve hesap dosyalarına yazılmaz; puantaj yalnız okunur. Her alan değişikliği kayıtta günlüğe yazılır. Tez sonucu (kabul/düzeltme/ret) ve sonuç tarihini yalnız danışman ve admin girer; asistan görür, değiştiremez.
- **Dosyalar:** `egitim/tezdepo/` (varsayılan; `Require all denied`, rastgele ve uzantısız adlarla) ya da `KAH_TEZ_DEPO` ortam değişkeniyle gösterilen **web kökü dışındaki** klasör (tercih edilir). Yalnız `tez-indir.php` üzerinden, yetki denetiminden sonra, her zaman "indirme" olarak verilir. Sınır: dosya başına 20 MB, tez başına 40 dosya / 400 MB; izinli türler `TZ_UZANTILAR` (içerik imzası uzantıyla uyuşmalı). Yükleme ekranında "hasta verisi içeren dosyaları yalnızca anonimleştirilmiş yükleyin" uyarısı vardır. Yükleme boyutu için `egitim/.user.ini`.
- **Kurum kuralları:** etik kurul, yayın şartı ve yazım kuralları için sabit metin yoktur (yönetmelikte yok). Trabzon Üniversitesi kuralları `TZ_KURAL_METINLERI` içine yazılınca sayfada görünür; boşken "eklenecek" yazar.
- Test: `php tests/test_tez.php`.

## Şifre değiştirme (`egitim/sifre.php`)

- Giriş yapan kişi kendi hesabının şifresini değiştirir: mevcut şifre + yeni şifre (iki kez; 8–72 karakter, mevcut şifreden ve kullanıcı adından farklı). Eğitim sayfasındaki "Şifre değiştir" kutusundan açılır.
- Kişiye özgü hesaplar içindir: panelden açılan ek asistan ve ek yönetici hesapları ile ana yönetici. Ortak asistan hesabı 2026-12'de kaldırıldı: herkes kendi adına açılmış hesapla girer. Sunucuda kalan eski `.htsifre.php` dosyası hiçbir yerde okunmaz; açık ortak oturumlar `oturum_tazele()` ile kapanır. `kurulum.php` yalnızca admin hesabı (`.htyonetici.php`) yokken açılır.
- Kimin girdiği oturumda tutulur (`index.php`: `kullanici`, `ek`). Bu özellik gelmeden önce açılmış oturumlarda bilgi yoktur; sayfa bir kez çıkış yapıp yeniden girmeyi ister.
- Beş yanlış mevcut şifre denemesinde oturum kapanır. Şifre değişince o hesabın başka cihazlardaki açık oturumları kendiliğinden kapanmaz (oturum süresi dolunca biter).

## ESH giriş doğrulaması (`egitim/esh-giris.php`)

- Evde Sağlık biriminin hastane içi uygulaması (ESH), asistanların kanuniah kullanıcı adı ve şifresiyle giriş yapmasını bu uçtan doğrular. ESH şifre saklamaz.
- Yalnız `POST` (JSON `{k, s}`), yalnız HTTPS. Yanıt: `{ok:true, ad, isim, gorev}` ya da `{ok:false}`; geçici şifresi değiştirilmemiş hesapta `neden:"sifre"`, deneme sınırında `neden:"fren"`. Oturum açmaz, çerez yazmaz.
- Sınır: 15 dakikada aynı adresten aynı kullanıcı için 8, toplam 60 yanlış deneme. Sayaç sunucuda `egitim/.htesh-deneme.php` dosyasındadır.

## Kalıcı giriş (`egitim/ortak.php`, "Kalıcı giriş" bölümü)

- Giriş formundaki "Bu cihazda oturumu açık tut" (varsayılan işaretli) seçiliyse cihaz çıkış yapana kadar açık kalır; tüm hesap türlerinde geçerlidir. İşaretsiz girişte eskisi gibi tarayıcı kapanınca ya da ~24 dk kullanılmayınca oturum biter.
- Cihaza rastgele bir belirteç çerezi verilir (`kah_kalici`; httponly, secure, samesite Lax, path `/egitim/`, 400 gün, kullanıldıkça uzar). Sunucuda yalnızca belirtecin özeti ve hangi hesaba ait olduğu durur: `egitim/.htkalici.php` (depoda yok, FTP yüklemesi dokunmaz). Hesap dosyalarının biçimi değişmedi.
- Kayıt, hesabın o andaki şifre özetinin izini taşır. Şifre değişince (`sifre.php` ya da panel) veya hesap silinince o hesabın bütün kalıcı girişleri düşer; şifreyi değiştiren cihaz açık kalır. Çıkış yalnızca o cihazın belirtecini siler.
- Herkesi bir kerede çıkarmak için sunucuda `egitim/.htkalici.php` silinir.
- O sırada açık olan PHP oturumu şifre değişiminden etkilenmez; kullanılmadığında ~24 dk içinde biter.

## Anket hesabı (`anket/`)

Türkiye'deki aile hekimliği asistanlarına açık anket bölümü: hesap açma ve giriş, anket açma, doldurma ve sonuçlar. Ana menüde "Anketler".

- **Kayıt** (`kayit.php`): ad soyad, e-posta, şifre (8–72), kurum, kurum türü, il, asistanlığa başlama ayı, "aile hekimliği asistanıyım" beyanı, aydınlatma onayı. Hesap e-posta bağlantısına tıklanınca açılır (`dogrula.php`, 48 saat). Kurumsal e-posta (saglik.gov.tr, .edu.tr) zorunlu değil; kullananın yanında işaret çıkar. Bot önlemi: görünmez alan + 3 saniyeden hızlı gönderim reddi.
- **Giriş** (`index.php`): e-posta + şifre. Kanuni EAH Eğitim hesapları kayıt olmadan Eğitim kullanıcı adı ve şifresiyle girer; ilk girişte üye kaydı açılır ve asistanlık başlangıcı sorulur (hoca/admin'den sorulmaz). Ortak asistan hesabı giremez. 5 yanlış şifreden sonra hesap 15 dakika kilitlenir.
- **Şifremi unuttum** (`sifre.php`): 2 saat geçerli bağlantı; yanıttan hesabın var olup olmadığı anlaşılmaz. Aynı hesaba iki e-posta arasında en az 2 dakika.
- **Profil** (`profil.php`): kurum, kurum türü, il, başlangıç ayı (ileride anket hedeflemesi için).
- **Veri:** `anket/.htuyeler.php` (sunucuda, depoda yok, 0600; ilk satır PHP çıkışı, sonrası JSON). Şifre özeti, doğrulama/yenileme belirteçlerinin yalnızca özeti tutulur. IP kaydedilmez. Oturum çerezi `kah_anket`, path `/anket/`; Eğitim oturumundan ayrıdır. Service worker `/anket/`'i önbelleğe almaz.
- **E-posta:** PHP `mail()`, gönderen `bildirim@kanuniah.tr` (`ANKET_GONDEREN`). Sunucuda bu adresin (ya da alan adının SPF kaydının) gönderime izin verdiği denetlenmeli; yoksa e-postalar istenmeyen klasörüne düşer.
- **Aydınlatma metni:** `aydinlatma.php` (KVKK md. 10).
- **Anket açma** (`olustur.php`, `olustur.js`): başlık, açıklama, hedef kitle (asistanlık yılı, kurum türü, il; boşsa herkes), isteğe bağlı son gün, sorular (tek/çoklu seçim, 1–5 ölçek, kısa/uzun metin, sayı; zorunlu işareti). "Onaya gönder" anketi anket yöneticilerinin (Eğitim ana yönetici hesabı, hoca hesapları ve `ANKET_YONETICI_HESAPLARI`'ndaki `kanuniadmin`) sırasına koyar; yöneticinin kendi anketi doğrudan yayına çıkar.
- **Google Form aktarma** (`olustur.php`, `google_form_getir`/`google_form_coz`): herkese açık form bağlantısındaki sorular (sayfadaki `FB_PUBLIC_LOAD_DATA_`) yeni anket formuna gelir; kaydedilmez, kişi düzenleyip kaydeder. Tablo ve dosya yükleme soruları atlanır, 1–5 dışı ölçek tek seçime döner, yanıtlar gelmez. Sunucunun docs.google.com'a HTTPS ile çıkabilmesi gerekir.
- **Kimler doldurur** (anket ayarı `erisim`): `uye` (varsayılan; hesabı olan asistanlar, hedef kitleye göre, bir kez) ya da `herkes` (tek ortak bağlantı, hesap gerekmez; hedef kitle uygulanmaz) ya da `davet` (kişiye özel tek kullanımlık bağlantılar: sahibi anket sayfasından üretir, kopyalar ya da CSV indirir; anket kaydında `davetler` => {kod: 0/1}, bağlantı `doldur.php?a=<id>&d=<kod>`; en çok 1000). Hesapsız modda tekrar doldurma `kah_anket_doldu` çereziyle önlenir (başka tarayıcıdan aşılabilir); görünmez alan ve 3 saniyelik süre botları sessizce düşürür. Kişisel veri, IP alınmaz.
- **Paylaşma:** yayındaki anketin sayfasında doğrudan bağlantı (`doldur.php?a=<id>`), Kopyala ve WhatsApp düğmeleri. Giriş yapmamış kişi girişten (ya da hesap açıp doğruladıktan) sonra o ankete döner (`donus_kaydet`/`donus_al`, oturumda).
- **Yönetim** (`anket.php`): önizleme; sahibi düzenler (yayından önce), onaydan çeker, kapatır, yeniden açar, siler. Yönetici onaylar ya da notla düzeltme ister (sahibine e-posta gider).
- **Doldurma** (`doldur.php`): yalnızca hedef kitledeki asistanlar, bir kez. Hoca/yönetici hesapları doldurmaz.
- **Sonuçlar** (`sonuc.php`): sahibi ve yönetici; en az 5 yanıt gelmeden gösterilmez. Soru soru özet ve CSV (`;` ayraçlı, Excel için).
- **Anket verisi:** `anket/.htanketler.php` (tanımlar) ve `anket/.htyanit-<id>.php` (yanıtlar; üye kimliği, zaman, IP yok, rastgele sırada). Üye kaydında yalnızca doldurduğu anket kimlikleri sıralı durur. İşlevler `anket/anket-veri.php`'de.
- **PHP sürümü:** sunucu PHP 7 olabilir; PHP 8'e özgü işlev/sözdizimi kullanmayın (`str_contains` vb. için `ortak.php`'de yedek var).
- **Test:** `php tests/test_anket.php` (geçici klasörde sahte üye ve Kanuni hesaplarıyla).

## Düzenlenebilir yazılar (`egitim/ortak.php` › `metin()`, `egitim/metin.php`)
- Eğitim sayfalarındaki açıklama yazıları `metin('anahtar', 'varsayılan HTML', 'satir'|'blok', 'Etiket')` ile basılır. Şu an: ana sayfa üst açıklaması (`ana.ust`), Oryantasyon üst açıklaması ve "Kısaca işleyiş" (`oryantasyon.*`), Akademik program "Sunum kuralları" (`akademik.kurallar`), Çalışma listesi ve Materyal kütüphanesi üst açıklamaları.
- Yalnızca **admin** (ana yönetici) oturumunda sağ altta "Yazıları düzenle" düğmesi çıkar (`assets/metin-duzenle.js`); yazıya dokunup yerinde değiştirir, Kaydet'e basar. "Varsayılana dön" kaydı siler.
- Değişiklikler sunucuda `egitim/.htmetinler.php`'de durur (depoda yok, `.ht*` erişime kapalı, FTP yayını silmez). Kayıt varsa koddaki varsayılanın yerine geçer: koddaki bir yazıyı değiştirmek, admin o yazıyı daha önce düzenlediyse görünmez.
- Gelen HTML sunucuda küçük bir alt kümeye indirilir (`metin_temizle()`: p, br, b, i, u, a, liste, `span.ak-et`; betik ve öznitelik geçmez).
- Yeni bir yazıyı düzenlenebilir yapmak: sayfada sabit metni `metin()` ile sarın, yeni bir anahtar verin. Test: `php tests/test_metin.php`.

## Akademik program (`egitim/akademik.php`)

- Kliniğin haftalık seminer, makale ve olgu sunumu takvimi; yalnızca giriş yapanlara açık. Arama, dönem (gelecek/geçmiş/tümü) ve kişi süzgeci tarayıcıda yapılır (`assets/akademik.js`); seçilen kişi tarayıcıda hatırlanır.
- Veri depoda değil, sunucuda durur: `egitim/arsiv/.akademik.json` (temizlenmiş) ve `egitim/arsiv/.akademik.xlsx` (özgün Excel, "Excel'i indir" bağlantısı).
- Güncellemek: yönetici hesabıyla sayfanın altındaki "Programı güncelle" kutusundan yeni .xlsx yüklenir; eskisinin yerine geçer. Okuma ve temizleme `egitim/akademik-oku.php` içindedir (ad yazımı Ad SOYAD, yinelenen hücreler, bilinen yazım hataları `AK_DUZELT`, aynı kişinin farklı yazılışları `AK_AYNI_KISI`). Ayrıştırılamayan hücreler yükleme sonrası uyarı olarak listelenir.
- Sunucuda PHP `zip` eklentisi (ZipArchive) gerekir.

## Çalışma listesi (`egitim/calisma.php`)

- Asistanların gün gün çalıştığı birimler; yalnızca giriş yapanlara açık. Varsayılan görünüm içinde bulunulan ayın tüm programı (birim · tarih aralığı · asistan); geçmiş aylar "Ay" seçiminde "Arşiv" altında açılır; istenirse gün seçilir. Kişi seçimi akademik programla ortaktır ve tarayıcıda hatırlanır; seçilen kişinin dönemleri ayrıca listelenir (`assets/calisma.js`).
- Veri sunucuda: `egitim/arsiv/.calisma.json` ve son yüklenen `egitim/arsiv/.calisma.xlsx`. Yönetici aylık Excel'i sayfanın altından yükler; dosyadaki günler eskilerinin yerine geçer, diğer aylar korunur. Okuma `egitim/calisma-oku.php` içindedir (üst satır birimler, A sütunu tarih, hücrede adlar "-" ile ayrılır, tarihsiz yazı satırları not olur; aynı adlı sütunlar Excel'deki gibi ayrı satır olarak kalır ama numarasız görünür; tüm programda kimin kimin yerine geldiği yazılır).
- Adlar gösterilirken akademik programdaki yazımla eşleştirilir (büyük/küçük harf, Türkçe karakter ve eksik soyad farkları); eşleşmeyenler "Ad SOYAD" biçimine getirilir.
