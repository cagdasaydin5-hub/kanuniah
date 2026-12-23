/* Trabzon Kanuni EAH Aile Hekimliği – service worker.
   Otomatik üretildi: tools/build_pwa.py. Elle düzenlemeyin; sürüm, dosyaların içeriğinden hesaplanır. */
"use strict";
var VERSION = "d5e10a5b6421";
var CACHE = "kanuniah-" + VERSION;
var RUNTIME = "kanuniah-runtime";
var PRECACHE = [
  "./",
  "404.html",
  "araclar.html",
  "asi-kontrendikasyonlari.html",
  "googlec438e7aa6efe898d.html",
  "haftanin-makaleleri.html",
  "hakkinda.html",
  "index.html",
  "makaleler.html",
  "mevzuat.html",
  "rehberler.html",
  "takvim.html",
  "manifest.webmanifest",
  "favicon.ico",
  "data/araclar.json",
  "data/etkinlikler.json",
  "data/ilac-urun.json",
  "data/inr-algoritma.json",
  "data/makaleler.json",
  "data/mamalar.json",
  "data/meta.json",
  "data/rehberler.json",
  "data/sut.json",
  "data/temel-makaleler.json",
  "assets/akademik.js",
  "assets/apple-touch-icon.png",
  "assets/arac-asi-eriskin.js",
  "assets/arac-etkilesim.js",
  "assets/arac-inr.js",
  "assets/arac-lab.js",
  "assets/arac-mama.js",
  "assets/arac-sut.js",
  "assets/araclar.js",
  "assets/calisma.js",
  "assets/emblem.svg",
  "assets/favicon.svg",
  "assets/fonts/OFL-Fraunces.txt",
  "assets/fonts/OFL-IBM-Plex.txt",
  "assets/fonts/fraunces-latin-ext-opsz-normal.woff2",
  "assets/fonts/fraunces-latin-opsz-normal.woff2",
  "assets/fonts/ibm-plex-mono-latin-400-normal.woff2",
  "assets/fonts/ibm-plex-mono-latin-500-normal.woff2",
  "assets/fonts/ibm-plex-mono-latin-ext-400-normal.woff2",
  "assets/fonts/ibm-plex-mono-latin-ext-500-normal.woff2",
  "assets/fonts/ibm-plex-sans-latin-400-normal.woff2",
  "assets/fonts/ibm-plex-sans-latin-500-normal.woff2",
  "assets/fonts/ibm-plex-sans-latin-600-normal.woff2",
  "assets/fonts/ibm-plex-sans-latin-ext-400-normal.woff2",
  "assets/fonts/ibm-plex-sans-latin-ext-500-normal.woff2",
  "assets/fonts/ibm-plex-sans-latin-ext-600-normal.woff2",
  "assets/icon-192.png",
  "assets/icon-512.png",
  "assets/icon-maskable-512.png",
  "assets/icons/favicon-192.png",
  "assets/icons/icon-192.png",
  "assets/icons/icon-512-maskable.png",
  "assets/icons/icon-512.png",
  "assets/kutuphane.js",
  "assets/metin-duzenle.js",
  "assets/site.css",
  "assets/site.js",
  "assets/sunum-ekle.js",
  "assets/takvim.js"
];

self.addEventListener("install", function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) {
    /* HTTP önbelleğini atla: her sürüm sunucudaki güncel dosyaları alsın */
    return c.addAll(PRECACHE.map(function (u) { return new Request(u, { cache: "reload" }); }));
  }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener("activate", function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) {
      return k.indexOf("kanuniah-") === 0 && k !== CACHE && k !== RUNTIME;
    }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

function put(cacheName, req, res) {
  if (res && (res.ok || res.type === "opaque")) {
    var copy = res.clone();
    caches.open(cacheName).then(function (c) { c.put(req, copy); });
  }
  return res;
}

/* Sayfalar ve veri: önce ağ (güncel içerik), ağ yoksa önbellek */
function networkFirst(req, fallback) {
  return fetch(req).then(function (res) { return put(CACHE, req, res); }).catch(function () {
    return caches.match(req, { ignoreSearch: true }).then(function (hit) {
      return hit || (fallback && caches.match(fallback));
    }).then(function (hit) { return hit || Response.error(); });
  });
}

/* Varlıklar (css, js, svg, png): önce önbellek; listede olmayan yeni bir dosya (ör. sonradan
   eklenen assets/arac-*.js) ilk açılışta ağdan alınıp önbelleğe eklenir */
function cacheFirst(req, cacheName) {
  return caches.match(req, { ignoreSearch: true }).then(function (hit) {
    return hit || fetch(req).then(function (res) { return put(cacheName, req, res); });
  });
}

/* Google Fonts: önbellekten hemen ver, arka planda tazele */
function staleWhileRevalidate(req) {
  return caches.open(RUNTIME).then(function (c) {
    return c.match(req).then(function (hit) {
      var net = fetch(req).then(function (res) { return put(RUNTIME, req, res); }).catch(function () { return hit; });
      return hit || net;
    });
  });
}

self.addEventListener("fetch", function (e) {
  var req = e.request;
  if (req.method !== "GET") return;
  var url = new URL(req.url);
  if (url.origin === self.location.origin) {
    /* şifreli eğitim bölümü: hiçbir zaman önbelleğe alınmaz, doğrudan ağdan gelir */
    if (url.pathname.indexOf("/egitim/") === 0 || url.pathname === "/egitim") return;
    if (url.pathname.indexOf("/anket/") === 0 || url.pathname === "/anket") return;
    if (req.mode === "navigate") { e.respondWith(networkFirst(req, "index.html")); return; }
    var path = url.pathname.slice(self.registration.scope.length - self.location.origin.length);
    if (/^data\/.*\.json$/.test(path) || /\.(html|webmanifest)$/.test(path)) { e.respondWith(networkFirst(req)); return; }
    if (path === "sw.js") return;
    e.respondWith(cacheFirst(req, CACHE));
    return;
  }
  if (url.hostname === "fonts.googleapis.com" || url.hostname === "fonts.gstatic.com") {
    e.respondWith(staleWhileRevalidate(req));
  }
});
