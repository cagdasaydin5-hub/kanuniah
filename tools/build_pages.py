"""Sayfa iskeletlerini üretir: python tools/build_pages.py (repo kökünden).
Ortak üst menü ve alt bilgi tek yerden değişsin diye HTML'ler buradan üretilir.
İçerik (rehberler, makaleler) data/*.json dosyalarındadır; bu betiği yalnızca sayfa yapısı değişince çalıştırın."""
import os, json, datetime

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
os.chdir(ROOT)
SITE = "https://kanuniah.tr"
ORG = "Trabzon Kanuni Eğitim ve Araştırma Hastanesi Aile Hekimliği Kliniği"
TODAY = json.load(open("data/meta.json", encoding="utf-8"))["checked"]

NAV = [("home", "./", "Ana sayfa"), ("rehberler", "rehberler.html", "Rehberler"),
       ("mevzuat", "mevzuat.html", "Mevzuat"),
       ("makaleler", "makaleler.html", "Makaleler"), ("haftalik", "haftanin-makaleleri.html", "Haftanın makaleleri"), ("araclar", "araclar.html", "Araçlar"),
       ("takvim", "takvim.html", "Takvim"), ("anket", "anket/", "Anketler"),
       ("hakkinda", "hakkinda.html", "Hakkımızda")]


def nav(page):
    out = []
    for p, h, t in NAV:
        cur = ' aria-current="page"' if p == page else ""
        out.append('      <a href="%s"%s>%s</a>' % (h, cur, t))
    if page == "egitim":   # Eğitim sayfalarını yalnızca girişli kullanıcı görür: düğme baştan "Eğitim" yazar
        out.append('      <a class="login" href="egitim/" aria-current="page">Eğitim</a>')
    else:                  # site.js ve sayfa başındaki betik, Eğitim bir kez açıldıysa "Eğitim"i gösterir
        out.append('      <a class="login" href="egitim/" data-login><span class="gl-yok">Giriş</span><span class="gl-var">Eğitim</span></a>')
    if page == "egitim":
        out.append('      <a class="cikis" id="cikis" href="egitim/?cikis=1">Çıkış</a>')
    return "\n".join(out)


def head(title, desc, path, page):
    return """<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{title}</title>
<meta name="description" content="{desc}">
<link rel="canonical" href="{site}/{path}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Trabzon Kanuni EAH Aile Hekimliği">
<meta property="og:title" content="{title}">
<meta property="og:description" content="{desc}">
<meta property="og:locale" content="tr_TR">
<meta name="theme-color" content="#6E1423">
<link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48">
<link rel="icon" href="/assets/icons/favicon-192.png" sizes="192x192" type="image/png">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Kanuni AH">
<link rel="preload" href="assets/fonts/ibm-plex-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="assets/fonts/fraunces-latin-opsz-normal.woff2" as="font" type="font/woff2" crossorigin>
<script>/* ilk boyamadan önce: dar ekranda menü kapalı çizilsin, ana ekran uygulamasında geri düğmesi görünsün (site.js) */
(function (h, w) {{ if (w.matchMedia("(max-width:640px)").matches) h.className += " mobil-menu";
  if (w.matchMedia("(display-mode: standalone)").matches || w.navigator.standalone === true) {{ h.className += " uygulama";
    if (!(/^\\/(index\\.html)?$/.test(w.location.pathname) && w.history.length <= 1)) h.className += " uy-geri-var"; }}
  try {{ if (w.localStorage.getItem("kah_giris") === "1") h.className += " girisli"; }} catch (e) {{}} }})(document.documentElement, window);</script>
<link rel="stylesheet" href="assets/site.css">
</head>
<body data-page="{page}">
<a class="skip" href="#icerik">İçeriğe geç</a>
<header class="top">
  <div class="wrap">
    <button type="button" class="menu-btn" aria-label="Menüyü aç" aria-expanded="false" aria-controls="ana-menu"><span></span><span></span><span></span></button>
    <button type="button" class="uy-geri" aria-label="Geri"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
    <a class="brand" href="./" aria-label="Ana sayfa">
      <svg width="30" height="30" viewBox="0 0 30 30" aria-hidden="true"><path d="M15 2 L18.2 11.8 L28 15 L18.2 18.2 L15 28 L11.8 18.2 L2 15 L11.8 11.8Z" fill="none" stroke="#7CC0EA" stroke-width="1.2"/><path d="M7 15 H11.5 L13 12 L15 19 L17 10 L18.5 15 H23" fill="none" stroke="#F6EDEE" stroke-width="1.2" stroke-linejoin="round"/></svg>
      <span><b>Kanuni EAH</b><small>1495</small></span>
    </a>
    <nav class="main" id="ana-menu" aria-label="Ana menü">
{nav}
    </nav>
    <div class="kur">
      <button type="button" id="uygulama-ekle" class="uygulama-ekle" hidden>Uygulamayı ekle</button>
      <div id="ios-ipucu" class="ios-ipucu" hidden>Safari'de alttaki Paylaş simgesine, ardından 'Ana Ekrana Ekle'ye dokunun.</div>
    </div>
  </div>
</header>
<main id="icerik">
""".format(title=title, desc=desc, site=SITE, path=path, page=page, nav=nav(page))


FOOT = """</main>
<footer class="site">
  <div class="wrap notlar">
    <div><b>Önemli not</b>Buradaki özetler hızlı başvuru içindir; tanı ve tedavi kararı hekime aittir. Karar vermeden önce kaynağın kendisine bakın.</div>
    <div><b>Kaynak ilkesi</b>Yalnızca resmi kaynaklara bağlantı verilir; belgelerin kopyası barındırılmaz. Sitede hasta verisi bulunmaz.</div>
  </div>
  <div class="wrap altbilgi">
    <span class="kurum"><svg class="dalga" width="36" height="22" viewBox="0 0 39 24" aria-hidden="true"><g stroke="#6E1423" stroke-width="1.3" stroke-linejoin="round" paint-order="stroke"><path d="M-4.00 10.00 C-2.30 10.00 -0.94 5.58 1.95 4.39 C4.33 3.37 6.71 4.39 6.54 6.94 C6.46 7.96 5.01 8.13 4.67 7.11 C4.84 8.30 5.86 9.49 7.05 10.00 C8.75 10.00 10.11 5.58 13.00 4.39 C15.38 3.37 17.76 4.39 17.59 6.94 C17.50 7.96 16.06 8.13 15.72 7.11 C15.89 8.30 16.91 9.49 18.10 10.00 C19.80 10.00 21.16 5.58 24.05 4.39 C26.43 3.37 28.81 4.39 28.64 6.94 C28.55 7.96 27.11 8.13 26.77 7.11 C26.94 8.30 27.96 9.49 29.15 10.00 C30.85 10.00 32.21 5.58 35.10 4.39 C37.48 3.37 39.86 4.39 39.69 6.94 C39.60 7.96 38.16 8.13 37.82 7.11 C37.99 8.30 39.01 9.49 40.20 10.00 L40.20 24 L-4.00 24 Z" fill="#2F7FB5"/><path d="M-6.50 15.50 C-4.50 15.50 -2.90 10.30 0.50 8.90 C3.30 7.70 6.10 8.90 5.90 11.90 C5.80 13.10 4.10 13.30 3.70 12.10 C3.90 13.50 5.10 14.90 6.50 15.50 C8.50 15.50 10.10 10.30 13.50 8.90 C16.30 7.70 19.10 8.90 18.90 11.90 C18.80 13.10 17.10 13.30 16.70 12.10 C16.90 13.50 18.10 14.90 19.50 15.50 C21.50 15.50 23.10 10.30 26.50 8.90 C29.30 7.70 32.10 8.90 31.90 11.90 C31.80 13.10 30.10 13.30 29.70 12.10 C29.90 13.50 31.10 14.90 32.50 15.50 C34.50 15.50 36.10 10.30 39.50 8.90 C42.30 7.70 45.10 8.90 44.90 11.90 C44.80 13.10 43.10 13.30 42.70 12.10 C42.90 13.50 44.10 14.90 45.50 15.50 L45.50 24 L-6.50 24 Z" fill="#7CC0EA"/><path d="M0.00 21.50 C2.00 21.50 3.60 16.30 7.00 14.90 C9.80 13.70 12.60 14.90 12.40 17.90 C12.30 19.10 10.60 19.30 10.20 18.10 C10.40 19.50 11.60 20.90 13.00 21.50 C15.00 21.50 16.60 16.30 20.00 14.90 C22.80 13.70 25.60 14.90 25.40 17.90 C25.30 19.10 23.60 19.30 23.20 18.10 C23.40 19.50 24.60 20.90 26.00 21.50 C28.00 21.50 29.60 16.30 33.00 14.90 C35.80 13.70 38.60 14.90 38.40 17.90 C38.30 19.10 36.60 19.30 36.20 18.10 C36.40 19.50 37.60 20.90 39.00 21.50 C41.00 21.50 42.60 16.30 46.00 14.90 C48.80 13.70 51.60 14.90 51.40 17.90 C51.30 19.10 49.60 19.30 49.20 18.10 C49.40 19.50 50.60 20.90 52.00 21.50 L52.00 24 L0.00 24 Z" fill="#F6EDEE"/></g></svg> Trabzon Kanuni Eğitim ve Araştırma Hastanesi</span>
    <span><a href="anket/iletisim.php">İletişim</a> · Hazırlayan: <strong>Dr. Çağdaş Aydın</strong></span>
  </div>
</footer>
<script src="assets/site.js" defer></script>
{extra}</body>
</html>
"""

ICON = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>'

JSONLD = """<script type="application/ld+json">
{"@context":"https://schema.org","@type":"WebSite","name":"Trabzon Kanuni EAH Aile Hekimliği","url":"%s/","inLanguage":"tr","description":"Aile hekimliği asistanları için güncel rehber, mevzuat ve makale kaynağı.","publisher":{"@type":"Organization","name":"%s","url":"%s/","logo":"%s/assets/emblem.svg"}}
</script>
""" % (SITE, ORG, SITE, SITE)

BAR_GUIDES = """  <div class="bar">
    <label class="search" for="q">%s<input id="q" type="search" placeholder="Bu sayfada ara" autocomplete="off"></label>
    <div class="chips" id="chips" role="group" aria-label="Kategori"></div>
    <div class="opts">
      <label><input type="checkbox" id="onlyNew"> Son 4 ayda çıkanlar</label>
      <label><input type="checkbox" id="showArch"> Arşivi göster</label>
      <span class="count" id="count"></span>
    </div>
  </div>
  <ul class="list" id="list"></ul>
""" % ICON

PAGES = {}

PAGES["index.html"] = head("Trabzon Kanuni EAH Aile Hekimliği",
    "Trabzon Kanuni EAH Aile Hekimliği Kliniği'nin güncel rehber, mevzuat, makale ve araç kaynağı: aile hekimliği asistanları için.",
    "", "home") + """<div class="wrap">
  <section class="hero">
    <div class="hero-ust">
      <h1>Aile Hekimliği Kliniği</h1>
      <a class="koordinat" href="https://www.google.com/maps/search/?api=1&amp;query=40.95542454528548,39.82075982512488" target="_blank" rel="noopener" title="Google Haritalar'da aç">40.96° K / 39.82° D</a>
    </div>
    <p class="denetim">Son denetim: <b id="checked"></b></p>
    <div class="siluet" style="position:relative">
    <svg viewBox="0 0 680 150" preserveAspectRatio="xMidYMax slice" style="display:block;width:100%%" role="img" aria-label="Trabzon silueti">
      <g fill="none" stroke="#B8566A" stroke-width="0.8">
        <path d="M0 74 L50 56 L110 68 L170 40 L230 62 L300 48 L370 66 L440 34 L500 58 L560 44 L620 60 L680 50"/>
        <path d="M0 82 L50 66 L110 76 L170 52 L230 70 L300 58 L370 74 L440 46 L500 66 L560 54 L620 68 L680 60" opacity="0.75"/>
        <path d="M0 90 L50 76 L110 84 L170 64 L230 78 L300 68 L370 82 L440 58 L500 74 L560 64 L620 76 L680 70" opacity="0.5"/>
      </g>
      <path d="M548 46 h7 v9 h-7Z M558 48 h6 v7 h-6Z" fill="#B8566A"/>
      <path d="M0 100 L60 88 L130 96 L170 82 L330 82 L360 92 L430 90 L540 96 L600 74 L640 68 L680 76 V150 H0Z" fill="#4A0C19"/>
      <g fill="#33070F">
        <rect x="48" y="98" width="76" height="26"/><path d="M44 98 L86 86 L128 98Z"/>
        <rect x="76" y="72" width="20" height="18"/><path d="M74 73 Q86 56 98 73Z"/>
        <rect x="134" y="76" width="16" height="48"/><path d="M132 77 L142 64 L152 77Z"/>
        <rect x="166" y="106" width="168" height="18"/>
        <rect x="176" y="90" width="16" height="34"/><rect x="270" y="86" width="18" height="38"/><rect x="306" y="90" width="16" height="34"/>
        <path d="M176 90 h4 v-4 h4 v4 h4 v-4 h4 v4Z M270 86 h4.5 v-4 h4.5 v4 h4.5 v-4 h4.5 v4Z M306 90 h4 v-4 h4 v4 h4 v-4 h4 v4Z"/>
        <path d="M340 108 L424 108 L424 124 L416 124 Q408 112 400 124 L392 124 Q384 112 376 124 L368 124 Q360 112 352 124 L340 124Z"/>
        <rect x="446" y="100" width="62" height="24"/><path d="M452 100 Q477 74 502 100Z"/>
        <rect x="514" y="54" width="7" height="70"/><rect x="512" y="80" width="11" height="3"/><path d="M513 54 L517.5 38 L522 54Z"/>
        <path d="M540 124 L540 106 Q600 76 680 88 L680 124Z"/>
      </g>
      <rect x="204" y="104" width="44" height="20" fill="#2A050C"/>
      <rect x="199" y="88" width="54" height="17" fill="#2A050C"/>
      <path d="M195 89 L226 76 L257 89Z" fill="#2A050C"/>
      <path d="M197 105 h58" stroke="#2A050C" stroke-width="2"/>
      <g fill="#7CC0EA">
        <rect x="205" y="92" width="5" height="8"/><rect x="214" y="92" width="5" height="8"/><rect x="233" y="92" width="5" height="8"/><rect x="242" y="92" width="5" height="8"/>
        <rect x="210" y="110" width="4" height="7" opacity="0.7"/><rect x="238" y="110" width="4" height="7" opacity="0.7"/>
      </g>
      <rect x="222" y="112" width="8" height="12" fill="#4A0C19"/>
      <rect x="0" y="124" width="680" height="26" fill="#2F7FB5"/>
      <path d="M0 126 H330 l5 -3 l5 3 h10 l4 5 l7 -40 l7 46 l5 -11 h10 q7 -7 14 0 H530 l5 -3 l5 3 h10 l4 5 l7 -40 l7 46 l5 -11 h10 q7 -7 14 0 H680" fill="none" stroke="#7CC0EA" stroke-width="1.6" stroke-linejoin="round"/>
      <path d="M0 138 Q 25 134 50 138 T 100 138 T 150 138 T 200 138 T 250 138 T 300 138 T 350 138 T 400 138 T 450 138 T 500 138 T 550 138 T 600 138 T 650 138 T 680 138" fill="none" stroke="#7CC0EA" stroke-width="0.8" opacity="0.6"/>
      <rect x="0" y="145" width="680" height="5" fill="#F5F2EE"/>
      <!-- Balon alanları -->
      <rect class="hz" tabindex="0" data-k="ayasofya" x="42" y="54" width="88" height="70"/>
      <rect class="hz" tabindex="0" data-k="kule" x="130" y="62" width="24" height="62"/>
      <rect class="hz" tabindex="0" data-k="sur" x="160" y="80" width="36" height="44"/>
      <rect class="hz" tabindex="0" data-k="kanuni" x="194" y="74" width="64" height="50"/>
      <rect class="hz" tabindex="0" data-k="sur" x="258" y="80" width="76" height="44"/>
      <rect class="hz" tabindex="0" data-k="zagnos" x="338" y="100" width="88" height="24"/>
      <rect class="hz" tabindex="0" data-k="gulbahar" x="444" y="36" width="82" height="88"/>
      <rect class="hz" tabindex="0" data-k="boztepe" x="540" y="80" width="140" height="44"/>
      <rect class="hz" tabindex="0" data-k="sumela" x="540" y="38" width="32" height="22"/>
    </svg>
    <div class="balon" role="tooltip" hidden></div>
    </div>
  </section>
  <div class="arama">
    <label class="search" for="q">%s<input id="q" type="search" placeholder="Rehber, makale ya da araç arayın: ör. hipertansiyon, ESKOM, CURB-65, Braden, aşı" autocomplete="off"></label>
    <div class="results" id="results" hidden></div>
    <div class="notice" id="notice" hidden></div>
  </div>

  <div class="grid">
    <a class="tile" href="rehberler.html"><span class="n" id="nGuides">–</span><b>Rehberler</b><span>Türk ve uluslararası klinik rehberler, özetleriyle</span></a>
    <a class="tile" href="haftanin-makaleleri.html"><span class="n" id="nPapers">–</span><b>Haftanın makaleleri</b><span>Birinci basamak için önem sırasıyla, Türkçe özet</span></a>
    <a class="tile" href="araclar.html"><span class="n" id="nTools">–</span><b>Araçlar</b><span>Böbrek, AF, pnömoni, bası yarası, yaşlı değerlendirme, aşı planlayıcı</span></a>
    <a class="tile" href="takvim.html"><span class="n" id="nEvents">–</span><b>Etkinlik takvimi</b><span>Yaklaşan kongre, sempozyum ve kurslar; bildiri son tarihleri</span></a>
    <a class="tile" href="mevzuat.html"><span class="n" id="nLaw">–</span><b>Mevzuat</b><span>Kanun, yönetmelik ve genelgeler</span></a>
  </div>

  <section class="block">
    <h2>Bu haftanın öne çıkan makaleleri</h2>
    <p class="sub">Önem puanına göre ilk üç. <a class="more" href="haftanin-makaleleri.html">Tüm liste →</a> · <a class="more" href="makaleler.html">Önemli makaleler kitaplığı →</a></p>
    <div id="topPapers"></div>
  </section>

  <section class="block">
    <h2>Son dört ayda güncellenen rehberler</h2>
    <p class="sub"><a class="more" href="rehberler.html">Tüm rehberler →</a></p>
    <ul class="list" id="freshGuides"></ul>
  </section>

  <section class="block">
    <h2>Güncelleme günlüğü</h2>
    <ol class="log" id="log"></ol>
  </section>
</div>
""" % ICON + JSONLD + FOOT

PAGES["rehberler.html"] = head("Rehberler · Trabzon Kanuni EAH Aile Hekimliği",
    "Aile hekimliği için güncel Türk ve uluslararası klinik rehberler; kısa özetler ve resmi kaynak bağlantıları.",
    "rehberler.html", "rehberler") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Klinik rehberler</div>
    <h1>Rehberler</h1>
    <p class="lede">Her kayıt resmi kaynağa bağlanır. Yeni sürüm çıktığında kayıt güncellenir, eski sürüm arşive alınır. Ayrıca: <a href="asi-kontrendikasyonlari.html">Aşı kontrendikasyonları ve önlemleri</a>.</p>
  </div>
""" + BAR_GUIDES + "</div>\n" + FOOT

PAGES["mevzuat.html"] = head("Mevzuat · Trabzon Kanuni EAH Aile Hekimliği",
    "Aile hekimliğini ilgilendiren kanun, yönetmelik ve genelgeler; kısa özetler ve resmi kaynak bağlantıları.",
    "mevzuat.html", "mevzuat") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Mevzuat</div>
    <h1>Mevzuat</h1>
    <p class="lede">Kanun, yönetmelik ve genelgeler; her kayıt Resmî Gazete ya da Bakanlık sayfasına bağlanır. Değişiklik çıktığında kayıt güncellenir, eski metin arşive alınır.</p>
  </div>
""" + BAR_GUIDES + "</div>\n" + FOOT

PAGES["haftanin-makaleleri.html"] = head("Haftanın Makaleleri · Trabzon Kanuni EAH Aile Hekimliği",
    "Birinci basamak için haftanın önemli makaleleri: Türkçe özet, kanıt düzeyi, pratiğe etkisi ve şeffaf önem puanı.",
    "haftanin-makaleleri.html", "haftalik") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Literatür</div>
    <h1>Haftanın makaleleri</h1>
    <p class="lede">Çekirdek dergilerden (NEJM, Lancet, JAMA, BMJ, Annals of Family Medicine, BJGP, Annals of Internal Medicine) birinci basamağı ilgilendiren randomize çalışmalar ve sistematik derlemeler. Özetler bu sitenin kendi yorumudur; ayrıntı için makalenin kendisine bakın.</p>
  </div>
  <p class="method" id="method"><b>Önem puanı. </b></p>
  <div class="bar">
    <label class="search" for="q">%s<input id="q" type="search" placeholder="Makalelerde ara: ör. AF, gebelik, depresyon" autocomplete="off"></label>
    <div class="opts">
      <label><input type="checkbox" id="byScore" checked> Önem puanına göre sırala</label>
      <span class="count" id="count"></span>
    </div>
  </div>
  <div id="issues"></div>
</div>
""" % ICON + FOOT

PAGES["makaleler.html"] = head("Makaleler · Trabzon Kanuni EAH Aile Hekimliği",
    "Birinci basamak pratiğini şekillendirmiş önemli çalışmalar: konuya göre kalıcı kitaplık, Türkçe özet ve PubMed bağlantısı.",
    "makaleler.html", "makaleler") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Literatür</div>
    <h1>Önemli makaleler</h1>
    <p class="lede" id="aciklama"></p>
    <p class="lede">Güncel çalışmalar için <a href="haftanin-makaleleri.html">Haftanın makaleleri</a> sayfasına bakın.</p>
  </div>
  <div class="bar">
    <label class="search" for="q">%s<input id="q" type="search" placeholder="Makalelerde ara: ör. SPRINT, statin, gebelik" autocomplete="off"></label>
    <div class="chips" id="chips"></div>
    <div class="opts"><span class="count" id="count"></span></div>
  </div>
  <div id="issues"></div>
</div>
""" % ICON + FOOT

PAGES["hakkinda.html"] = head("Hakkımızda · Trabzon Kanuni EAH Aile Hekimliği",
    "Trabzon Kanuni EAH Aile Hekimliği Kliniği'nin bilgi portalı: amaç, içerik ilkeleri ve güncelleme yöntemi.",
    "hakkinda.html", "hakkinda") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Hakkımızda</div>
    <h1>Hakkımızda</h1>
  </div>
  <div class="prose">
    <p>Bu site, <b>%s</b> tarafından, kliniğin aile hekimliği asistanlarının ihtiyaç duyduğu güncel bilgiye tek yerden ve hızlıca ulaşabilmesi için hazırlanır. İlk olarak evde sağlık biriminin ihtiyaçlarıyla başladı; zamanla kliniğin tüm alanlarını kapsayacak şekilde genişliyor.</p>
    <p>Klinik, Sağlık Bakanlığı'na bağlı Kanuni Eğitim ve Araştırma Hastanesi bünyesindedir; asistanlık eğitimi Trabzon Üniversitesi ile iş birliği içinde verilir.</p>

    <h2>Neler var?</h2>
    <ul>
      <li><b>Rehberler:</b> Türk ve uluslararası klinik rehberler.</li>
      <li><b>Mevzuat:</b> aile hekimliğini ilgilendiren kanun, yönetmelik ve genelgeler.</li>
      <li><b>Haftanın makaleleri:</b> Birinci basamağı ilgilendiren önemli çalışmalar, Türkçe özet ve şeffaf bir önem puanıyla.</li>
      <li><b>Araçlar:</b> Böbrek fonksiyonu, risk skorları, yaşlı değerlendirme ölçekleri ve aşı planlayıcı gibi klinik hesaplayıcılar.</li>
      <li><b><a href="anket/">Anketler</a>:</b> aile hekimliği asistanlarına yönelik anketler. Hesabınızla giriş yapıp ankete katılabilir, kendi anketinizi oluşturup sonuçlarını izleyebilirsiniz. Yanıtlar kimlik bilgisi olmadan saklanır ve sonuçlar en az beş yanıt birikince gösterilir.</li>
    </ul>

    <h2>İçerik ilkeleri</h2>
    <ul>
      <li>Yalnızca resmi ve birincil kaynaklara bağlantı verilir; rehberlerin ve makalelerin kopyası barındırılmaz.</li>
      <li>Özetler kaynakların yerine geçmez; hızlı hatırlatma ve yönlendirme içindir.</li>
      <li>Her kayıtta yayın tarihi görünür; sürümü eskiyen kayıt arşive alınır, silinmez.</li>
      <li>Sitede hasta verisi yoktur ve olmayacaktır.</li>
    </ul>

    <h2>Nasıl güncelleniyor?</h2>
    <p>Kaynaklar her pazartesi sabahı taranır: Resmî Gazete ve Sağlık Bakanlığı duyuruları, Türk uzmanlık dernekleri ve uluslararası rehber kuruluşları, çekirdek tıp dergileri. Yeni bir sürüm ya da önemli bir çalışma bulunduğunda site güncellenir ve değişiklik ana sayfadaki günlüğe yazılır. İçerik klinik asistanlarınca gözden geçirilir.</p>

    <h2>Makalelerin önem puanı</h2>
    <p>Her makale beş ölçütle puanlanır: kanıtın gücü, hastanın hissettiği bir sonucu ölçüp ölçmediği, birinci basamağa uygunluğu, pratiği değiştirme olasılığı ve Türkiye'ye uygunluğu. Türkiye'ye uygunlukta iki soruya bakılır: sorun bizde de önemli mi (istatistik ya da güncel gündem) ve bulgu burada uygulanabilir mi (ruhsat, erişim; SGK ödemiyorsa ayrıca belirtilir). Kaynak bulunamayan soruda tahmin yürütülmez, “veri bulunamadı” yazar. Veri eksikliği tek başına puanı sıfırlamaz: bu ölçüt ortadaki 1 puanı alır; öbür sorunun yanıtı kaynağa dayanan “hayır” ise 0 alır. Puanın dökümü her makalenin altında açıkça gösterilir.</p>

    <h2>Sorumluluk</h2>
    <p>Bu sitedeki bilgiler hekim ve sağlık çalışanlarına yöneliktir; tanı ve tedavi kararı, hastayı değerlendiren hekime aittir. Hata ya da eksik fark ederseniz klinik asistanlarına bildirmeniz, sitenin doğruluğunu korumamıza yardım eder.</p>

    <h2>İletişim</h2>
    <p>Soru, düzeltme önerisi ya da iş birliği için <a href="anket/iletisim.php">mesaj kutusunu</a> kullanabilirsiniz. Mesaj yazmak için anket hesabıyla (ya da Kanuni EAH hesabıyla) giriş yapmanız gerekir; yanıt aynı kutuda görünür.</p>
  </div>
</div>
""" % ORG + FOOT

import sys; sys.path.insert(0, os.path.join(ROOT, "tools"))
import asi_kontr
PAGES["asi-kontrendikasyonlari.html"] = head("Aşı kontrendikasyonları · Trabzon Kanuni EAH Aile Hekimliği",
    "Aşıya göre kontrendikasyon ve önlemler, yanlış kontrendikasyonlar ve enfeksiyonda karar: CDC/ACIP özeti, Türkiye notlarıyla.",
    "asi-kontrendikasyonlari.html", "rehberler") + asi_kontr.body() + FOOT

PAGES["404.html"] = head("Sayfa bulunamadı · Trabzon Kanuni EAH Aile Hekimliği", "Aradığınız sayfa bulunamadı.", "404.html", "none") + """<div class="wrap">
  <div class="page-head">
    <h1>Bu sayfa bulunamadı</h1>
    <p class="lede">Bağlantı değişmiş olabilir. <a href="./">Ana sayfaya dönün</a> ya da arama kutusunu kullanın.</p>
  </div>
</div>
""" + FOOT

PAGES["araclar.html"] = head("Araçlar · Trabzon Kanuni EAH Aile Hekimliği",
    "Aile hekimliği ve evde sağlık için klinik hesaplayıcılar: böbrek fonksiyonu, CHA2DS2-VA, HAS-BLED, Wells, CURB-65, FINDRISC, Braden, Barthel, GDS, PHQ-9 ve aşı planlayıcı.",
    "araclar.html", "araclar") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Klinik araçlar</div>
    <h1>Araçlar</h1>
    <p class="lede">Poliklinikte, serviste ve evde sağlık ziyaretinde en sık gereken hesaplayıcılar. Her aracın altında kaynağı yazar. Hesaplar yalnızca bu cihazda yapılır; girilen değerler hiçbir yere gönderilmez ve kaydedilmez.</p>
  </div>
  <div class="bar">
    <label class="search" for="q">%s<input id="q" type="search" placeholder="Araç ara: ör. böbrek, AF, bası yarası, depresyon, aşı" autocomplete="off"></label>
    <div class="chips" id="chips" role="group" aria-label="Grup"></div>
    <div class="opts"><span class="count" id="count"></span></div>
  </div>
  <div class="tools" id="tools"></div>
  <p class="empty" id="empty" hidden>Bu aramayla eşleşen araç yok.</p>
  <p class="method">Bu araçlar karar desteği içindir; sonuç, hastanın klinik değerlendirmesinin yerine geçmez. Doz öneren araçlar (varfarin) yayımlanmış bir algoritmaya dayanır; son karar hekime aittir.</p>
</div>
""" % ICON + FOOT.replace("{extra}", '<script src="assets/araclar.js" defer></script>\n<script src="assets/arac-sut.js" defer></script>\n<script src="assets/arac-etkilesim.js" defer></script>\n<script src="assets/arac-mama.js" defer></script>\n<script src="assets/arac-inr.js" defer></script>\n<script src="assets/arac-asi-eriskin.js" defer></script>\n<script src="assets/arac-lab.js" defer></script>\n')

PAGES["takvim.html"] = head("Etkinlik Takvimi · Trabzon Kanuni EAH Aile Hekimliği",
    "Türkiye'de aile hekimliğini ilgilendiren kongre, sempozyum, kurs ve okullar: tarih sırasıyla, bildiri ve kayıt son tarihleriyle.",
    "takvim.html", "takvim") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Kongre ve sempozyumlar</div>
    <h1>Etkinlik takvimi</h1>
    <p class="lede">Türkiye'de düzenlenen ve aile hekimliğini ilgilendiren etkinlikler, tarih sırasıyla. Renk ve yazı kalınlığı önemi gösterir. Bilgiler resmi sayfadan alınır; kayıt öncesi resmi sayfayı kontrol edin.</p>
    <div class="lejant" id="lejant"></div>
  </div>
  <div class="tk-yakin" id="yakin" hidden></div>
  <div class="bar">
    <label class="search" for="q">%s<input id="q" type="search" placeholder="Etkinlik, şehir ya da düzenleyen ara" autocomplete="off"></label>
    <div class="chips" id="chips" role="group" aria-label="Tür"></div>
    <div class="opts">
      <label><input type="checkbox" id="showPast"> Geçmiş etkinlikleri göster</label>
      <span class="count" id="count"></span>
    </div>
  </div>
  <div id="events"></div>
  <p class="method">Takvim her pazartesi güncellenir. Listede olmayan bir etkinlik görürseniz kliniğe iletin; resmi sayfasından doğrulanıp eklenir.</p>
</div>
""" % ICON + FOOT.replace("{extra}", '<script src="assets/takvim.js" defer></script>\n')

for name, html in PAGES.items():
    html = html.replace("{extra}", "")
    with open(name, "w", encoding="utf-8", newline="\n") as f:
        f.write(html)


# Şifreli eğitim bölümü (egitim/): PHP oturum girişi. index.php giriş yoksa giris.html, varsa icerik.html verir.
# Hesaplar ve şifre özetleri yalnızca sunucuda (egitim/.ht*.php; admin hesabı kurulum.php ile oluşur); depoda yoktur.
import re
def alt_klasor(html):
    html = re.sub(r'(href|src)="(?!https?:|#|/|\.\./|mailto:)([^"]*)"',
                  lambda m: '%s="../%s"' % (m.group(1), "" if m.group(2) in ("./", "") else m.group(2)), html)
    return html.replace('<meta charset="utf-8">', '<meta charset="utf-8">\n<meta name="robots" content="noindex, nofollow">', 1)

def egitim_yaz(ad, html):
    """Eğitim sayfalarının üst ve alt kısmı buradan gelir. Dosya zaten varsa <main> içi elle güncellendiği
    için korunur; yalnızca baş, üst menü ve alt bilgi yenilenir. Eğitim bölümünde alt notlar yoktur
    (2026-10-17 kararı), yalnızca kurum ve hazırlayan satırı vardır."""
    os.makedirs("egitim", exist_ok=True)
    yol = "egitim/" + ad
    html = re.sub(r'\n  <div class="wrap notlar">.*?\n  </div>', "", html, count=1, flags=re.S)
    html = html.replace('<a href="anket/iletisim.php">İletişim</a> · ', "")  # Eğitim bölümü dış mesaj kutusuna bağlanmaz
    yeni = alt_klasor(html.replace("{extra}", "")).replace("../dl.php", "dl.php").replace("../dosyalar.php", "dosyalar.php").replace("../?", "?")
    if os.path.exists(yol):
        eski = open(yol, encoding="utf-8").read()
        if '<main id="icerik">' in eski and "</main>" in eski:
            ic = eski.split('<main id="icerik">', 1)[1].split("</main>", 1)[0]
            yeni = yeni.split('<main id="icerik">', 1)[0] + '<main id="icerik">' + ic + "</main>" + yeni.split("</main>", 1)[1]
    with open(yol, "w", encoding="utf-8", newline="\n") as f:
        f.write(yeni)

egitim_yaz("icerik.html", head("Eğitim · Trabzon Kanuni EAH Aile Hekimliği",
    "Klinik asistanlarına özel eğitim materyalleri ve oryantasyon rehberleri.",
    "egitim/", "egitim") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow">Yalnızca asistanlara</div>
    <h1>Eğitim ve oryantasyon</h1>
    <p class="lede">Klinik asistanlarına yönelik oryantasyon rehberleri ve eğitim materyalleri klasörler halinde toplanır. Bu bölüm arama motorlarında görünmez; hasta verisi içermez.</p>
  </div>
  <div class="grid">
    <a class="tile" href="?k=sablonlar"><b>Sunum şablonları</b><span>Ortak kapaklı 11 çerçeve · PowerPoint</span></a>
    <a class="tile" href="dosyalar.php"><b>Dosyalar</b><span>Hocaların paylaştığı sunum, belge ve materyaller · klasörler halinde</span></a>
    <!--YONETIM-->
  </div>
  <p><a class="chip" id="cikis" href="?cikis=1">Çıkış yap</a></p>
</div>
""" + FOOT)

# PHP sayfalarının (dosyalar.php, yonetim.php) ortak çerçevesi; %BASLIK% ve <!--ICERIK--> PHP'de doldurulur.
egitim_yaz("cerceve.html", head("%BASLIK% · Eğitim · Trabzon Kanuni EAH Aile Hekimliği",
    "Asistan eğitim dosyaları.", "egitim/", "egitim") + """<div class="wrap">
<!--ICERIK-->
</div>
""" + FOOT)

egitim_yaz("sayfa-sablonlar.html", head("Sunum şablonları · Trabzon Kanuni EAH Aile Hekimliği",
    "Asistan sunumları için PowerPoint şablonları.", "egitim/", "egitim") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow"><a href="?">Eğitim</a> › Sunum şablonları</div>
    <h1>Sunum şablonları</h1>
    <p class="lede">Tüm şablonlarda kapak aynıdır; yalnızca içerik çerçevesi farklıdır. Birine dokunun, büyük önizlemeyi görün ve indirin.</p>
  </div>
  <p><a class="chip" href="dl.php?d=Sunum-Sablonlari-Tumu.zip" download>Hepsini indir (.zip)</a> <a class="chip" href="akademik.php#kurallar">Sunum kuralları</a></p>
  <div class="grid">
    <a class="tile" href="?k=sablon-kapak"><img src="dl.php?d=onizleme-kapak.jpg" alt="" width="480" height="270" loading="lazy"><b>Ortak kapak</b></a>
""" + "".join('    <a class="tile" href="?k=sablon-%02d"><img src="dl.php?d=onizleme-%02d.jpg" alt="" width="480" height="270" loading="lazy"><b>Çerçeve %d</b></a>\n' % (i, i, i) for i in range(1, 12)) + """  </div>
</div>
""" + FOOT)

def sablon_sayfa(ad, baslik, resim, dosya, onceki, sonraki):
    gez = '<a class="chip" href="?k=sablonlar">‹ Tüm şablonlar</a>'
    if dosya == "kapak":
        gez = ('<a class="chip" href="dl.php?d=Ortak-Kapak.pptx" download>Kapağı indir (.pptx)</a> '
               '<a class="chip" href="dl.php?d=Sunum-Sablonlari-Tumu.zip" download>Tüm şablonları indir (.zip)</a> ') + gez
    elif dosya: gez = '<a class="chip" href="dl.php?d=%s" download>Bu şablonu indir (.pptx)</a> ' % dosya + gez
    ek = ""
    if onceki: ek += '<a class="chip" href="?k=%s">‹ Önceki</a> ' % onceki
    if sonraki: ek += '<a class="chip" href="?k=%s">Sonraki ›</a>' % sonraki
    egitim_yaz("sayfa-%s.html" % ad, head(baslik + " · Sunum şablonları", "Sunum şablonu önizlemesi.", "egitim/", "egitim") + """<div class="wrap">
  <div class="page-head">
    <div class="eyebrow"><a href="?">Eğitim</a> › <a href="?k=sablonlar">Sunum şablonları</a></div>
    <h1>%s</h1>
  </div>
  <p><img class="buyuk" src="dl.php?d=%s" alt="%s önizlemesi" width="960" height="540"></p>
  <p>%s</p>
  <p>%s</p>
</div>
""" % (baslik, resim, baslik, gez, ek) + FOOT)

sirasi = ["sablon-kapak"] + ["sablon-%02d" % i for i in range(1, 12)]
sablon_sayfa("sablon-kapak", "Ortak kapak", "onizleme-kapak.jpg", "kapak", None, "sablon-01")
for i in range(1, 12):
    sablon_sayfa("sablon-%02d" % i, "Çerçeve %d" % i, "onizleme-%02d.jpg" % i, "Sunum-Sablonu-Cerceve-%02d.pptx" % i,
                 sirasi[i - 1], sirasi[i + 1] if i < 11 else None)

egitim_yaz("giris.html", head("Giriş · Trabzon Kanuni EAH Aile Hekimliği",
    "Asistan girişi.", "egitim/", "egitim-giris") + """<div class="wrap">
  <form class="giris" method="post" action="./" autocomplete="on">
    <div class="eyebrow">Yalnızca Kanuni EAH asistanlarına</div>
    <h1>Giriş</h1>
    <p class="sub">Eğitim bölümü yalnızca Kanuni EAH aile hekimliği asistanları içindir. Kullanıcı adı ve şifrenizi girin.</p>
    <p class="sub" style="font-size:13.5px">Hastane dışından geldiyseniz: sitenin diğer bölümleri ve <a href="/anket/">anketler</a> herkese açıktır.</p>
    <!--HATA-->
    <label>Kullanıcı adı<input name="k" type="text" autocomplete="username" autocapitalize="none" required autofocus></label>
    <label>Şifre<input name="s" type="password" autocomplete="current-password" required></label>
    <label style="display:flex;align-items:center;gap:8px;font-weight:400"><input name="h" type="checkbox" value="1" checked style="width:auto;margin:0"> Bu cihazda oturumu açık tut</label>
    <p class="sub" style="font-size:13.5px">Ortak kullanılan bilgisayarda işareti kaldırın ya da işiniz bitince Çıkış yapın.</p>
    <button type="submit" class="btn">Giriş yap</button>
  </form>
</div>
""" + FOOT)

urls = "".join("  <url><loc>%s/%s</loc><lastmod>%s</lastmod></url>\n" % (SITE, p, TODAY)
               for p in ["", "rehberler.html", "mevzuat.html", "makaleler.html", "haftanin-makaleleri.html", "araclar.html", "takvim.html", "hakkinda.html", "asi-kontrendikasyonlari.html"])
with open("sitemap.xml", "w", encoding="utf-8", newline="\n") as f:
    f.write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n%s</urlset>\n' % urls)
print("Sayfalar üretildi:", ", ".join(PAGES))

# Araç dizini (data/araclar.json) ve service worker (sw.js) sayfalardan sonra üretilir
import runpy
runpy.run_path(os.path.join(ROOT, "tools", "build_pwa.py"), run_name="__main__")
