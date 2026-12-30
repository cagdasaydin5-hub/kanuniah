/* Trabzon Kanuni EAH Aile Hekimliği – site betiği. Veriler /data/*.json dosyalarından okunur. */
(function () {
  "use strict";

  var page = document.body.getAttribute("data-page");
  var cache = {};

  function load(name) {
    if (!cache[name]) {
      cache[name] = fetch("data/" + name + ".json", { cache: "no-cache" }).then(function (r) {
        if (!r.ok) throw new Error(name + " yüklenemedi");
        return r.json();
      });
    }
    return cache[name];
  }

  function fold(s) {
    return String(s || "").toLocaleLowerCase("tr")
      .replace(/ı/g, "i").replace(/ş/g, "s").replace(/ğ/g, "g")
      .replace(/ü/g, "u").replace(/ö/g, "o").replace(/ç/g, "c")
      .replace(/â/g, "a").replace(/î/g, "i").replace(/û/g, "u");
  }
  function terms(q) { return fold(q.trim()).split(/\s+/).filter(Boolean); }
  function match(hay, t) { return t.every(function (x) { return hay.indexOf(x) !== -1; }); }

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }
  function ext(href, label) {
    var a = el("a", null, label);
    a.href = href; a.target = "_blank"; a.rel = "noopener";
    return a;
  }
  function fmt(iso) {
    if (!iso) return "";
    var d = new Date(iso + "T00:00:00");
    return d.toLocaleDateString("tr-TR", { day: "numeric", month: "long", year: "numeric" }) + " " + d.toLocaleDateString("tr-TR", { weekday: "long" });
  }
  /* "Pazar, 29 Kasım 2026" biçimi (ana sayfadaki son denetim satırı) */
  function fmtGun(iso) {
    if (!iso) return "";
    var d = new Date(iso + "T00:00:00");
    return d.toLocaleDateString("tr-TR", { weekday: "long" }) + ", " + d.toLocaleDateString("tr-TR", { day: "numeric", month: "long", year: "numeric" });
  }
  function daysBetween(a, b) { return (new Date(b + "T00:00:00") - new Date(a + "T00:00:00")) / 864e5; }

  var TODAY = null;
  function isNew(g) {
    if (!g.pub || !TODAY) return false;
    var d = daysBetween(g.pub, TODAY);
    return d >= 0 && d <= 122;
  }

  /* ---------- puan ---------- */
  function total(s) { return (s.kanit || 0) + (s.poem || 0) + (s.bb || 0) + (s.etki || 0) + (s.tr || 0); }
  function dots(s) { return Math.max(1, Math.round(total(s) * 5 / 10)); }

  /* ---------- rehber satırı ---------- */
  function guideRow(g) {
    var li = el("li", "g" + (g.status === "arsiv" ? " arch" : ""));
    li.id = g.id;
    li.appendChild(el("div", "yr" + (g.year ? "" : " none"), g.year ? String(g.year) : "sürekli"));
    var b = el("div");
    var m = el("div", "meta");
    m.appendChild(el("span", "org", g.org));
    if (isNew(g)) m.appendChild(el("span", "tag new", "Yeni"));
    if (g.kind === "law") m.appendChild(el("span", "tag law", "Mevzuat"));
    if (g.scope === "INT") m.appendChild(el("span", "tag int", "Uluslararası"));
    if (g.status === "arsiv") m.appendChild(el("span", "tag arch", "Arşiv"));
    b.appendChild(m);
    var h = el("h3"); h.appendChild(ext(g.url, g.title)); b.appendChild(h);
    b.appendChild(el("p", "sum", g.summary));
    if (g.note) b.appendChild(el("p", "note", g.note));
    var l = el("div", "links");
    l.appendChild(ext(g.url, "Kaynağı aç ↗"));
    (g.alt || []).forEach(function (x) { l.appendChild(ext(x.url, x.label + " ↗")); });
    if (g.pub) l.appendChild(el("span", "chk", "yayın " + fmt(g.pub)));
    b.appendChild(l);
    li.appendChild(b);
    return li;
  }

  function sortGuides(a, b) {
    var an = isNew(a) ? 1 : 0, bn = isNew(b) ? 1 : 0;
    if (an !== bn) return bn - an;
    if (a.status !== b.status) return a.status === "arsiv" ? 1 : -1;
    if (a.sira || b.sira) return (a.sira || 999) - (b.sira || 999);
    return (b.year || 0) - (a.year || 0) || a.title.localeCompare(b.title, "tr");
  }

  /* ---------- makale kartı ---------- */
  function paperCard(p, guidesById) {
    var art = el("article", "paper");
    art.id = p.id;
    var body = el("div", "body");
    var jr = el("div", "jr");
    var jb = el("b", null, p.journal); jr.appendChild(jb);
    jr.appendChild(document.createTextNode(" · " + (p.date ? fmt(p.date) : p.year)));
    body.appendChild(jr);
    var h = el("h3"); h.appendChild(ext("https://pubmed.ncbi.nlm.nih.gov/" + p.pmid + "/", p.title)); body.appendChild(h);
    body.appendChild(el("p", "en", p.title_en));
    body.appendChild(el("span", "design", p.design));
    var dl = el("dl", "kv");
    [["Ne buldu", p.what], ["Pratiğe etkisi", p.practice], ["Sınırlılık", p.limits]].forEach(function (x) {
      if (!x[1]) return;
      dl.appendChild(el("dt", null, x[0]));
      dl.appendChild(el("dd", null, x[1]));
    });
    if (p.rel && p.rel.length && guidesById) {
      var rels = p.rel.map(function (id) { return guidesById[id]; }).filter(Boolean);
      if (rels.length) {
        dl.appendChild(el("dt", null, "İlgili rehber"));
        var dd = el("dd");
        rels.forEach(function (g, i) {
          var a = el("a", null, g.title);
          a.href = "rehberler.html#" + g.id;
          if (i) dd.appendChild(document.createTextNode(" · "));
          dd.appendChild(a);
        });
        dl.appendChild(dd);
      }
    }
    body.appendChild(dl);
    if (p.score) {
    var why = el("details", "why");
    why.appendChild(el("summary", null, "Önem puanı nasıl hesaplandı?"));
    var t = el("table"); var s = p.score;
    [["Kanıt gücü", s.kanit, 3], ["Hasta odaklı sonuç", s.poem, 1], ["Birinci basamağa uygunluk", s.bb, 2], ["Pratiğe etkisi", s.etki, 2], ["Türkiye'ye uygunluk", s.tr || 0, 2], ["Toplam", total(s), 10]].forEach(function (r) {
      var tr = el("tr"); tr.appendChild(el("td", null, r[0])); tr.appendChild(el("td", null, r[1] + " / " + r[2])); t.appendChild(tr);
    });
    why.appendChild(t);
    if (p.tr) {
      var eks = p.tr.eksik || [];
      var yanit = function (k) { return eks.indexOf(k) >= 0 ? "veri bulunamadı" : (p.tr[k] ? "evet" : "hayır"); };
      var box = el("div", "trnot");
      box.appendChild(el("b", null, "Türkiye'ye uygunluk. "));
      box.appendChild(document.createTextNode("Sorun bizde de önemli mi: " + yanit("sorun") + ". Burada uygulanabilir mi: " + yanit("uygulama") + ". " + (eks.length ? (s.tr ? "Veri bulunamadığı için puan ortadaki 1 olarak verildi. " : "Öbür sorunun yanıtı kaynağa dayanan hayır olduğu için puan 0. ") : "") + p.tr.gerekce));
      if (p.tr.kaynak && p.tr.kaynak.length) {
        var ks = el("div", "trk");
        ks.appendChild(document.createTextNode("Kaynak: "));
        p.tr.kaynak.forEach(function (k, i) {
          if (i) ks.appendChild(document.createTextNode(" · "));
          ks.appendChild(ext(k.url, k.ad));
        });
        box.appendChild(ks);
      }
      if (p.tr.tarih) box.appendChild(el("div", "trk", "Bakılan tarih: " + fmt(p.tr.tarih)));
      why.appendChild(box);
    }
    body.appendChild(why);
    }
    var l = el("div", "links");
    l.appendChild(ext("https://pubmed.ncbi.nlm.nih.gov/" + p.pmid + "/", "PubMed ↗"));
    if (p.doi) l.appendChild(ext("https://doi.org/" + p.doi, "Makale (DOI) ↗"));
    body.appendChild(l);
    art.appendChild(body);

    if (!p.score) { art.style.gridTemplateColumns = "1fr"; return art; }
    var sc = el("div", "score");
    sc.setAttribute("aria-label", "Önem puanı " + dots(p.score) + " / 5");
    sc.appendChild(el("div", "lbl", "Önem"));
    var d = el("div", "dots");
    for (var i = 1; i <= 5; i++) d.appendChild(el("i", i <= dots(p.score) ? "on" : null));
    sc.appendChild(d);
    sc.appendChild(el("div", "eff", p.effect));
    art.appendChild(sc);
    return art;
  }

  /* ---------- filtrelenebilir rehber listesi (Rehberler sayfası) ---------- */
  function guideList(opts) {
    Promise.all([load("rehberler"), load("meta")]).then(function (r) {
      var R = r[0]; TODAY = r[1].checked;
      var pool = R.guides.filter(opts.filter || function () { return true; });
      pool.forEach(function (g) { g._h = fold([g.title, g.org, g.summary, g.note, g.kw, g.year].join(" ")); });
      var state = { q: "", cat: "all", onlyNew: false, arch: false };
      var list = document.getElementById("list");
      var chips = document.getElementById("chips");
      var count = document.getElementById("count");
      if (!list || !chips) return;   /* rehber listesi olmayan alt sayfa (ör. Aşı kontrendikasyonları) */

      var cats = R.categories.filter(function (c) {
        return pool.some(function (g) { return g.cat === c.id && g.status !== "arsiv"; });
      });
      function chip(id, label) {
        var b = el("button", "chip", label); b.type = "button"; b.dataset.cat = id;
        var n = pool.filter(function (g) { return g.status !== "arsiv" && (id === "all" || g.cat === id); }).length;
        b.appendChild(el("span", "c", String(n)));
        b.addEventListener("click", function () { state.cat = id; sync(); render(); });
        chips.appendChild(b);
      }
      if (cats.length > 1) { chip("all", "Tümü"); cats.forEach(function (c) { chip(c.id, c.label); }); }
      function sync() {
        Array.prototype.forEach.call(chips.children, function (b) { b.setAttribute("aria-pressed", b.dataset.cat === state.cat ? "true" : "false"); });
      }
      sync();

      function render() {
        var t = terms(state.q);
        var rows = pool.filter(function (g) {
          if (g.status === "arsiv" && !state.arch) return false;
          if (state.cat !== "all" && g.cat !== state.cat) return false;
          if (state.onlyNew && !isNew(g)) return false;
          return match(g._h, t);
        }).sort(sortGuides);
        list.textContent = "";
        if (!rows.length) list.appendChild(el("li", "empty", "Bu aramayla eşleşen kayıt yok. Başka bir kelime deneyin ya da kategoriyi “Tümü” yapın."));
        rows.forEach(function (g) { list.appendChild(guideRow(g)); });
        count.textContent = rows.length + " kayıt";
      }
      var q = document.getElementById("q");
      q.addEventListener("input", function () { state.q = q.value; render(); });
      var on = document.getElementById("onlyNew"); if (on) on.addEventListener("change", function () { state.onlyNew = on.checked; render(); });
      var ar = document.getElementById("showArch"); if (ar) ar.addEventListener("change", function () { state.arch = ar.checked; render(); });
      render();
      if (location.hash) {
        var tgt = document.getElementById(location.hash.slice(1));
        if (tgt) tgt.scrollIntoView();
      }
    }).catch(fail);
  }

  function fail(err) {
    var m = document.querySelector("main");
    var p = el("p", "empty", "İçerik yüklenemedi. Sayfayı yenileyin; sorun sürerse internet bağlantınızı kontrol edin.");
    if (m) m.appendChild(p);
    if (window.console) console.error(err);
  }

  /* ---------- sayfalar ---------- */
  var pages = {
    home: function () {
      /* araç dizini yüklenemezse ana sayfa yine çalışsın */
      var tools = load("araclar").catch(function () { return { groups: [], tools: [] }; });
      load("etkinlikler").then(function (E) {
        var bugun = new Date().toISOString().slice(0, 10);
        var n = E.etkinlikler.filter(function (e) { return (e.bitis || e.baslangic || "9999") >= bugun; }).length;
        var x = document.getElementById("nEvents"); if (x) x.textContent = n;
      }).catch(function () {});
      Promise.all([load("rehberler"), load("makaleler"), load("meta"), tools, load("temel-makaleler").catch(function () { return { makaleler: [] }; })]).then(function (r) {
        var R = r[0], M = r[1], meta = r[2], A = r[3], T = r[4]; TODAY = meta.checked;
        var guides = R.guides.filter(function (g) { return g.status !== "arsiv"; });
        var issue = M.issues[0];
        document.getElementById("nGuides").textContent = guides.filter(function (g) { return g.aud.indexOf("hekim") !== -1 && g.kind !== "law"; }).length;
        document.getElementById("nPapers").textContent = issue ? issue.items.length : 0;
        if (A.tools.length) document.getElementById("nTools").textContent = A.tools.length;
        document.getElementById("nLaw").textContent = guides.filter(function (g) { return g.kind === "law"; }).length;
        document.getElementById("checked").textContent = fmtGun(meta.checked);

        var laws = guides.filter(function (g) { return g.kind === "law" && isNew(g); });
        if (laws.length) {
          var n = document.getElementById("notice"); n.hidden = false;
          var p = el("p"); p.appendChild(el("strong", null, "Yeni mevzuat: "));
          laws.forEach(function (g, i) {
            if (i) p.appendChild(document.createTextNode("; "));
            var a = el("a", null, g.title); a.href = "mevzuat.html#" + g.id; p.appendChild(a);
            p.appendChild(document.createTextNode(" (" + fmt(g.pub) + ")"));
          });
          n.appendChild(p);
        }

        var byId = {}; R.guides.forEach(function (g) { byId[g.id] = g; });
        var top = document.getElementById("topPapers");
        if (issue) {
          issue.items.slice().sort(function (a, b) { return total(b.score) - total(a.score); }).slice(0, 3)
            .forEach(function (p) { top.appendChild(paperCard(p, byId)); });
        }
        var fresh = document.getElementById("freshGuides");
        guides.filter(isNew).sort(sortGuides).slice(0, 5).forEach(function (g) { fresh.appendChild(guideRow(g)); });

        var log = document.getElementById("log");
        meta.log.slice().sort(function (a, b) { return a.date < b.date ? 1 : -1; }).slice(0, 8).forEach(function (x) {
          var li = el("li"); var t = el("time", null, fmt(x.date)); t.dateTime = x.date;
          li.appendChild(t);
          if (x.items) x.items.forEach(function (it, i) {
            if (i) li.appendChild(document.createTextNode(" · "));
            var lab = it.ad + ": " + it.n;
            if (it.href) { var a = el("a", null, lab); a.href = it.href; li.appendChild(a); }
            else li.appendChild(document.createTextNode(lab));
          });
          else li.appendChild(document.createTextNode(x.text));
          log.appendChild(li);
        });

        /* genel arama: rehberler, makaleler ve araçlar birlikte */
        var idx = [];
        function add(k, t, s, h, extra) { idx.push({ k: k, t: t, s: s, h: h, ft: fold(t), x: fold([t].concat(extra).join(" ")) }); }
        guides.forEach(function (g) { add(g.kind === "law" ? "Mevzuat" : "Rehber", g.title, g.org + (g.year ? " · " + g.year : ""), (g.kind === "law" ? "mevzuat.html#" : "rehberler.html#") + g.id, [g.org, g.summary, g.kw]); });
        M.issues.forEach(function (is) { is.items.forEach(function (p) { add("Makale", p.title, p.journal + " · " + fmt(p.date), "haftanin-makaleleri.html#" + p.id, [p.title_en, p.journal, p.what, p.practice, p.design, (p.tags || []).join(" ")]); }); });
        T.makaleler.forEach(function (p) { add("Makale", p.title, p.journal + " · " + p.year, "makaleler.html#" + p.id, [p.title_en, p.journal, p.what, p.practice, p.design, (p.tags || []).join(" ")]); });
        var gl = {}; A.groups.forEach(function (g) { gl[g[0]] = g[1]; });
        A.tools.forEach(function (x) { add("Araç", x.t, gl[x.g] || "Klinik araç", "araclar.html#" + x.id, [x.d, x.kw, gl[x.g]]); });
        var q = document.getElementById("q"), res = document.getElementById("results");
        q.addEventListener("keydown", function (e) {
          var first = res.querySelector("a.hit");
          if (e.key === "Enter" && first) { e.preventDefault(); location.href = first.href; }
        });
        q.addEventListener("input", function () {
          var t = terms(q.value); res.textContent = "";
          if (!t.length) { res.hidden = true; return; }
          /* başlığında geçenler önce, sonra eklenme sırası */
          var hits = idx.map(function (i, n) { return { i: i, n: n, top: match(i.ft, t) ? 0 : 1 }; })
            .filter(function (h) { return match(h.i.x, t); })
            .sort(function (a, b) { return a.top - b.top || a.n - b.n; })
            .slice(0, 15).map(function (h) { return h.i; });
          res.hidden = false;
          if (!hits.length) { res.appendChild(el("p", "empty", "Sonuç bulunamadı.")); return; }
          hits.forEach(function (i) {
            var a = el("a", "hit"); a.href = i.h;
            a.appendChild(el("span", "kind", i.k)); a.appendChild(document.createTextNode(i.t));
            a.appendChild(el("small", null, i.s)); res.appendChild(a);
          });
        });
      }).catch(fail);
    },

    rehberler: function () {
      guideList({ filter: function (g) { return (g.aud || []).indexOf("hekim") !== -1 && g.kind !== "law"; } });
    },
    mevzuat: function () {
      guideList({ filter: function (g) { return g.kind === "law"; } });
    },


    makaleler: function () {
      Promise.all([load("temel-makaleler"), load("rehberler"), load("meta")]).then(function (r) {
        var D = r[0], R = r[1]; TODAY = r[2].checked;
        var byId = {}; R.guides.forEach(function (g) { byId[g.id] = g; });
        document.getElementById("aciklama").textContent = D.aciklama;
        var wrap = document.getElementById("issues"), q = document.getElementById("q"), count = document.getElementById("count"), chips = document.getElementById("chips");
        D.makaleler.forEach(function (p) { p._h = fold([p.title, p.title_en, p.journal, p.year, p.what, p.practice, p.why, p.design, (p.tags || []).join(" ")].join(" ")); });
        var konu = "all";
        function chip(id, ad) {
          var b = el("button", "chip", ad); b.type = "button"; b.dataset.k = id;
          b.addEventListener("click", function () { konu = id; render(); });
          chips.appendChild(b);
        }
        chip("all", "Tümü"); D.konular.forEach(function (k) { chip(k.id, k.ad); });
        function render() {
          var t = terms(q.value); wrap.textContent = ""; var n = 0;
          [].forEach.call(chips.children, function (b) { b.setAttribute("aria-pressed", b.dataset.k === konu ? "true" : "false"); });
          D.konular.forEach(function (k) {
            if (konu !== "all" && konu !== k.id) return;
            var items = D.makaleler.filter(function (p) { return p.konu === k.id && match(p._h, t); });
            if (!items.length) return;
            var h = el("div", "issue-head"); h.appendChild(el("h2", null, k.ad)); h.appendChild(el("span", null, items.length + " makale"));
            wrap.appendChild(h);
            items.forEach(function (p) { wrap.appendChild(paperCard(p, byId)); n++; });
          });
          if (!n) wrap.appendChild(el("p", "empty", "Bu aramayla eşleşen makale yok."));
          count.textContent = n + " makale";
        }
        q.addEventListener("input", render);
        render();
        if (location.hash) { var tg = document.getElementById(location.hash.slice(1)); if (tg) tg.scrollIntoView(); }
      }).catch(fail);
    },

    haftalik: function () {
      Promise.all([load("makaleler"), load("rehberler"), load("meta")]).then(function (r) {
        var M = r[0], R = r[1]; TODAY = r[2].checked;
        var byId = {}; R.guides.forEach(function (g) { byId[g.id] = g; });
        document.getElementById("method").appendChild(document.createTextNode(M.scoring.note));
        var wrap = document.getElementById("issues");
        var q = document.getElementById("q"), count = document.getElementById("count");
        M.issues.forEach(function (is) { is.items.forEach(function (p) { p._h = fold([p.title, p.title_en, p.journal, p.what, p.practice, p.design, (p.tags || []).join(" ")].join(" ")); }); });
        var sortByScore = document.getElementById("byScore");
        function render() {
          var t = terms(q.value); wrap.textContent = ""; var n = 0;
          M.issues.forEach(function (is) {
            var items = is.items.filter(function (p) { return match(p._h, t); });
            if (sortByScore.checked) items = items.slice().sort(function (a, b) { return total(b.score) - total(a.score); });
            if (!items.length) return;
            var h = el("div", "issue-head"); h.appendChild(el("h2", null, is.title)); h.appendChild(el("span", null, is.range));
            wrap.appendChild(h);
            items.forEach(function (p) { wrap.appendChild(paperCard(p, byId)); n++; });
          });
          if (!n) wrap.appendChild(el("p", "empty", "Bu aramayla eşleşen makale yok."));
          count.textContent = n + " makale";
        }
        q.addEventListener("input", render);
        sortByScore.addEventListener("change", render);
        render();
        if (location.hash) { var tg = document.getElementById(location.hash.slice(1)); if (tg) tg.scrollIntoView(); }
      }).catch(fail);
    }
  };

  /* giriş düğmesi: eğitim sayfası bir kez açılınca menüde "Eğitim" görünür (koruma sunucudaki şifredir; bu yalnızca görünümdür) */
  (function () {
    var KEY = "kah_giris", a = document.querySelector("a[data-login]"), egitimde = page === "egitim";
    var on = false;
    try { if (egitimde) localStorage.setItem(KEY, "1"); on = localStorage.getItem(KEY) === "1"; } catch (e) {}
    var kok = egitimde ? "../" : "";
    if (a && on) {
      a.textContent = "Eğitim"; a.href = kok + "egitim/"; a.removeAttribute("data-login");
      if (egitimde) a.setAttribute("aria-current", "page");
    }
    var c = document.getElementById("cikis");
    if (c) c.addEventListener("click", function () {
      try { localStorage.removeItem(KEY); } catch (e) {}
    });
  })();

  /* telefon menüsü: dar ekranda bölümler soldan açılan çekmeceye girer, Giriş üstte kalır */
  (function () {
    var nav = document.querySelector("nav.main"), bar = document.querySelector(".top .wrap");
    if (!nav || !bar) return;
    var mq = window.matchMedia("(max-width:640px)");
    var btn = bar.querySelector(".menu-btn"), yeniBtn = !btn;   // sayfa iskeletinde hazır gelir (ilk çizimde görünsün)
    if (yeniBtn) {
      btn = document.createElement("button");
      btn.type = "button"; btn.className = "menu-btn"; btn.setAttribute("aria-label", "Menüyü aç");
      btn.setAttribute("aria-expanded", "false"); btn.innerHTML = '<span></span><span></span><span></span>';
    }
    nav.id = nav.id || "ana-menu"; btn.setAttribute("aria-controls", nav.id);
    var perde = document.createElement("div"); perde.className = "menu-perde"; perde.hidden = true;
    var giris = nav.querySelector("a.login"), yer = document.createComment("giris");
    if (yeniBtn) bar.insertBefore(btn, bar.firstChild);
    (document.querySelector("header.top") || document.body).appendChild(perde);
    function ac(v) {
      document.documentElement.classList.toggle("menu-acik", v);
      btn.setAttribute("aria-expanded", v ? "true" : "false");
      btn.setAttribute("aria-label", v ? "Menüyü kapat" : "Menüyü aç");
      perde.hidden = !v;
      if (v) { var a = nav.querySelector("a"); if (a) a.focus(); }
    }
    function uygula() {
      document.documentElement.classList.toggle("mobil-menu", mq.matches);
      if (!giris) return;
      if (mq.matches && giris.parentNode === nav) { nav.insertBefore(yer, giris); bar.appendChild(giris); }
      else if (!mq.matches && yer.parentNode) { nav.insertBefore(giris, yer); nav.removeChild(yer); }
      if (!mq.matches) ac(false);
    }
    btn.addEventListener("click", function () { ac(btn.getAttribute("aria-expanded") !== "true"); });
    perde.addEventListener("click", function () { ac(false); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && document.documentElement.classList.contains("menu-acik")) { ac(false); btn.focus(); } });
    (mq.addEventListener ? mq.addEventListener("change", uygula) : mq.addListener(uygula));
    uygula();
    /* Sayfa başındaki küçük betik dar ekranda "mobil-menu" sınıfını ilk boyamadan önce koyar; böylece menü baştan kapalı
       çizilir, yüklenirken sola kayarak kapanmaz. Kayma geçişi ancak sayfa çizildikten sonra (menu-anim) açılır. */
    var kok = document.documentElement;
    kok.classList.add("menu-hazir");
    function animAc() { requestAnimationFrame(function () { requestAnimationFrame(function () { kok.classList.add("menu-anim"); }); }); }
    animAc();
    /* geri gelince (bfcache) menü açık kalmışsa geçişsiz kapat */
    window.addEventListener("pageshow", function (e) {
      if (!e.persisted || !kok.classList.contains("menu-acik")) return;
      kok.classList.remove("menu-anim"); ac(false); animAc();
    });
  })();

  if (pages[page]) pages[page]();

  /* çevrimdışı çalışma ve telefona kurulum (PWA) */
  if ("serviceWorker" in navigator && (location.protocol === "https:" || location.hostname === "localhost" || location.hostname === "127.0.0.1")) {
    window.addEventListener("load", function () {
      navigator.serviceWorker.register("/sw.js").catch(function (e) { if (window.console) console.warn("Service worker kaydedilemedi", e); });
      /* yeni sürüm yüklenince sayfayı bir kez yenile; eski önbellekteki betik kullanılmasın */
      if (navigator.serviceWorker.controller) {
        var yenilendi = false;
        navigator.serviceWorker.addEventListener("controllerchange", function () {
          if (yenilendi) return; yenilendi = true; location.reload();
        });
      }
    });
  }
})();

/* "Uygulamayı ekle" düğmesi. Chrome/Edge (Android ve bilgisayar) kurulum penceresini açar; açamayan tarayıcılarda
   (iPhone/iPad Safari, Android Firefox, Mac Safari) adım adım "Ana ekrana ekle" rehberi açılır.
   Ana ekrandan açılmış uygulamada düğme hiç görünmez. Service worker yukarıda kaydedilir. */
(function () {
  var btn = document.getElementById("uygulama-ekle"), olay = null;
  var yuklu = window.matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
  if (yuklu || !btn) return;
  var ua = navigator.userAgent;
  var ios = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
  var iosBaska = ios && /CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
  var android = /android/i.test(ua), androidFirefox = android && /Firefox\//.test(ua);
  var sv = ua.match(/Version\/(\d+)[^ ]* .*Safari/);
  var macSafari = !ios && /Macintosh/.test(ua) && sv && +sv[1] >= 17 && !/Chrome|Chromium|Edg\//.test(ua);
  var tur = ios ? (iosBaska ? "ios-diger" : "ios") : androidFirefox ? "android" : macSafari ? "mac" : null;

  btn.insertAdjacentHTML("afterbegin", '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>');
  btn.setAttribute("aria-haspopup", "dialog");
  if (tur) btn.hidden = false;

  var PAYLAS = '<svg class="ae-ik" viewBox="0 0 24 24" aria-label="Paylaş simgesi" role="img"><path d="M12 3v12M8 7l4-4 4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M7 10H6a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
  var NOKTA = '<span class="ae-nokta" aria-label="üç nokta">•••</span>';
  /* yeni Safari'nin alttaki adres çubuğu: soldaki menü tuşu kırmızı halkayla gösterilir */
  var CUBUK = '<div class="ae-cubuk" aria-hidden="true">'
    + '<span class="ae-yuv"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>'
    + '<span class="ae-adres"><span class="ae-menu"><svg viewBox="0 0 24 24"><path d="M6 5h6v5H6zM5 14h14M5 18h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>'
    + '<b>kanuniah.tr</b><svg class="ae-yenile" viewBox="0 0 24 24"><path d="M19 12a7 7 0 1 1-2.05-4.95M19 4v4h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>'
    + '<span class="ae-yuv"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="11" height="11" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M5 15V7a2 2 0 0 1 2-2h8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>'
    + '</div>';
  var EKLE = '<li><b>Ana Ekrana Ekle</b>\'yi seçin, sonra <b>Ekle</b>\'ye basın.</li>';
  var ICERIK = {
    ios: '<h3>Yeni Safari (adres çubuğu altta, tek satır):</h3><ol>'
      + '<li>Adres çubuğunun solundaki menü tuşuna basın (bazı telefonlarda sağda ' + NOKTA + ').' + CUBUK + '</li>'
      + '<li><b>Paylaş</b>\'a basın ' + PAYLAS + '.</li>' + EKLE + '</ol>'
      + '<h3>Eski Safari (altta araç çubuğu var):</h3><ol>'
      + '<li>Alttaki <b>Paylaş</b> tuşuna basın ' + PAYLAS + '.</li>' + EKLE + '</ol>',
    "ios-diger": '<h3>Chrome / diğer tarayıcılar:</h3><ol>'
      + '<li>Adres çubuğundaki <b>Paylaş</b> tuşuna basın ' + PAYLAS + ' (görünmüyorsa ' + NOKTA + ' menüsünde).</li>'
      + '<li><b>Ana Ekrana Ekle</b>\'yi seçin (listede yoksa <b>Daha fazla</b>\'ya bakın), sonra <b>Ekle</b>\'ye basın.</li></ol>'
      + '<p class="ae-not">Seçenek yoksa sayfayı Safari\'de açıp oradan ekleyin.</p>',
    android: '<ol><li>Tarayıcının menüsüne basın (<b>⋮</b> ya da <b>≡</b>).</li>'
      + '<li><b>Ana ekrana ekle</b> ya da <b>Uygulamayı yükle</b>\'yi seçin, sonra <b>Ekle</b>\'ye basın.</li></ol>',
    mac: '<ol><li>Üstteki menüden <b>Dosya</b>\'ya tıklayın (ya da araç çubuğundaki <b>Paylaş</b> ' + PAYLAS + ').</li>'
      + '<li><b>Dock\'a Ekle</b>\'yi seçin, sonra <b>Ekle</b>\'ye tıklayın.</li></ol>'
  };
  var NOT = '<p class="ae-not">Kanuni EAH ana ekranda uygulama gibi, tarayıcı çubuğu olmadan açılır. Rehber, mevzuat ve araçlar internetsiz de çalışır. '
    + 'Eğitim bölümü için uygulamada bir kez daha giriş yapmanız gerekebilir.</p>';

  var kutu = null;
  function rehber() {
    if (!kutu) {
      kutu = document.createElement("dialog");
      kutu.className = "ana-ekran"; kutu.setAttribute("aria-labelledby", "ae-baslik");
      kutu.innerHTML = '<h2 id="ae-baslik">' + (tur === "mac" ? "Dock'a ekle" : "Ana ekrana ekle") + '</h2>'
        + ICERIK[tur || "android"] + NOT + '<button type="button" class="ae-tamam">Tamam</button>';
      kutu.querySelector(".ae-tamam").addEventListener("click", function () { kutu.close(); });
      kutu.addEventListener("click", function (e) { if (e.target === kutu) kutu.close(); });   // kartın dışına dokununca kapanır
      kutu.addEventListener("close", function () { btn.setAttribute("aria-expanded", "false"); btn.focus(); });
      document.body.appendChild(kutu);
    }
    if (typeof kutu.showModal === "function") kutu.showModal(); else kutu.setAttribute("open", "");
    btn.setAttribute("aria-expanded", "true");
  }

  window.addEventListener("beforeinstallprompt", function (e) { e.preventDefault(); olay = e; btn.hidden = false; });
  btn.addEventListener("click", function () {
    if (olay) { olay.prompt(); olay.userChoice.finally(function () { olay = null; if (!tur) btn.hidden = true; }); return; }
    rehber();
  });
  window.addEventListener("appinstalled", function () { btn.hidden = true; });
})();

/* Ana sayfa silueti: açıklama balonları (üzerine gelince, dokununca, klavyeyle) */
(function () {
  var T = {
    ayasofya: ["Ayasofya", "Geç Bizans dönemi yapısı; Selçuklu taş işçiliğiyle Bizans üslubunu birleştirir."],
    kule: ["Ayasofya çan kulesi", "1427 tarihli, dört köşeli kule."],
    sur: ["Trabzon Kalesi surları", "Kenti Yukarı, Orta ve Aşağı Hisar olarak üçe ayıran surlar."],
    kanuni: ["Kanuni Evi", "Bugün Kanuni Sultan Süleyman Osmanlı Kültürevi. Kanuni 1495'te Trabzon'da doğdu."],
    zagnos: ["Zağnos Paşa Köprüsü", "Zağnos Vadisi üzerindeki tarihî köprü."],
    gulbahar: ["Gülbahar Hatun Camii", "Yavuz Sultan Selim, annesi Gülbahar Hatun adına 1514'te yaptırdı."],
    boztepe: ["Boztepe", "Kente yukarıdan bakan tepe."],
    sumela: ["Sümela Manastırı", "Maçka'da, Altındere Vadisi'nde kayalıklara oyulmuş manastır."]
  };
  var w = document.querySelector(".siluet"); if (!w) return;
  var b = w.querySelector(".balon");
  function show(el) {
    var k = el.getAttribute("data-k"); if (!T[k]) return;
    var r = el.getBoundingClientRect(), wr = w.getBoundingClientRect();
    b.innerHTML = "<b>" + T[k][0] + "</b>" + T[k][1];
    var x = r.left - wr.left + r.width / 2;
    b.hidden = false;
    /* balon ekran içinde kalır, ok her zaman yapının üstünü gösterir */
    var bw = b.offsetWidth, sol = Math.max(8, Math.min(wr.width - bw - 8, x - bw / 2));
    b.style.left = sol + "px";
    b.style.setProperty("--ok", Math.max(12, Math.min(bw - 12, x - sol)) + "px");
    /* üstte yer yoksa (balon başlık çubuğunun altına girecekse) yapının altına aç */
    var ust = r.top - wr.top - 8, h = b.offsetHeight, bar = document.querySelector("header");
    var barAlt = bar ? bar.getBoundingClientRect().bottom : 0;
    if (r.top - 8 - h < barAlt + 8) { b.classList.add("alt"); b.style.top = (r.bottom - wr.top + 8) + "px"; }
    else { b.classList.remove("alt"); b.style.top = ust + "px"; }
  }
  function hide() { b.hidden = true; }
  w.querySelectorAll(".hz").forEach(function (z) {
    z.setAttribute("aria-label", T[z.getAttribute("data-k")][0]);
    z.addEventListener("mouseenter", function () { show(z); });
    z.addEventListener("mouseleave", hide);
    z.addEventListener("focus", function () { show(z); });
    z.addEventListener("blur", hide);
    z.addEventListener("click", function (e) { e.stopPropagation(); show(z); });
  });
  document.addEventListener("click", hide);
})();

/* Ana ekrana eklenmiş uygulama (iPhone "Ana Ekrana Ekle", Android kurulum): tarayıcı çubuğu yoktur.
   1) Geri düğmesi başlığa eklenir. 2) Sayfanın en üstünde aşağı çekince yenilenir (yarım form / kaydedilmemiş yazı varsa sorar).
   3) Dosya bağlantıları (sunum, PDF, Word, Excel) uygulamanın yerine dosya önizlemesi açmasın diye arka planda indirilir ve
      paylaşım penceresiyle verilir (Dosyalar'a kaydet, PowerPoint'te aç…); uygulama bulunduğu sayfada kalır.
      İndirme aynı oturum çereziyle yapılır: Eğitim dosyaları yine yalnızca giriş yapmış kullanıcıya verilir. */
(function () {
  var yuklu = window.matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
  if (!yuklu) return;
  document.documentElement.classList.add("uygulama");

  /* --- not kutusu --- */
  function not(m, sure) {
    var b = document.createElement("div");
    b.className = "uy-not"; b.setAttribute("role", "status"); b.textContent = m;
    document.body.appendChild(b);
    if (sure !== 0) setTimeout(function () { b.remove(); }, sure || 2600);
    return b;
  }

  /* --- 1) geri düğmesi --- */
  (function () {
    var bar = document.querySelector(".top .wrap"), brand = bar && bar.querySelector(".brand");
    if (!bar || !brand) return;
    var anaSayfa = location.pathname === "/" || location.pathname === "/index.html";
    var g = bar.querySelector(".uy-geri");   // sayfa iskeletinde hazır gelir; sayfa başındaki betik uy-geri-var ile gösterir
    if (anaSayfa && history.length <= 1) { document.documentElement.classList.remove("uy-geri-var"); return; }
    document.documentElement.classList.add("uy-geri-var");
    if (g) { g.addEventListener("click", geri); return; }
    g = document.createElement("button");
    g.type = "button"; g.className = "uy-geri"; g.setAttribute("aria-label", "Geri");
    g.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
    function geri() {
      if (history.length > 1) history.back();
      else location.href = location.pathname.indexOf("/egitim/") === 0 ? "/egitim/" : "/";
    }
    g.addEventListener("click", geri);
    bar.insertBefore(g, brand);
  })();

  /* --- kaydedilmemiş değişiklik var mı? --- */
  var degisti = false;
  document.addEventListener("input", function (e) {
    var t = e.target;
    if (t && (t.closest && t.closest("form") || t.isContentEditable)) {
      if (t.type === "search" || (t.closest && t.closest("[role=search], .search, .ara"))) return;   // arama kutusu sayılmaz
      degisti = true;
    }
  }, true);
  document.addEventListener("submit", function () { degisti = false; }, true);
  function kayipVar() { return degisti || !!document.querySelector("[contenteditable=true]"); }

  /* --- 2) aşağı çekince yenile --- */
  (function () {
    var ESIK = 80, bas = null, dy = 0, gosterge = document.createElement("div");
    gosterge.className = "uy-yenile"; gosterge.setAttribute("aria-hidden", "true"); gosterge.textContent = "↻";
    document.body.appendChild(gosterge);
    function kaydirilabilirAta(el) {
      for (; el && el !== document.body && el !== document.documentElement; el = el.parentElement) {
        var s = getComputedStyle(el);
        if (/(auto|scroll)/.test(s.overflowY) && el.scrollHeight > el.clientHeight + 1) return el;
      }
      return null;
    }
    function engel(t) {
      if (window.scrollY > 0 || document.documentElement.classList.contains("menu-acik")) return true;
      if (t.closest && t.closest("input, textarea, select, [contenteditable=true], dialog[open], .uy-sayfa, video")) return true;
      var k = kaydirilabilirAta(t);
      return k && k.scrollTop > 0;
    }
    document.addEventListener("touchstart", function (e) {
      bas = (e.touches.length === 1 && !engel(e.target)) ? e.touches[0].clientY : null; dy = 0;
    }, { passive: true });
    document.addEventListener("touchmove", function (e) {
      if (bas === null) return;
      dy = e.touches[0].clientY - bas;
      if (dy <= 0 || window.scrollY > 0) { gosterge.style.transform = ""; gosterge.classList.remove("hazir"); return; }
      var y = Math.min(dy, ESIK * 1.5);
      gosterge.style.transform = "translate(-50%," + (y * 0.8) + "px) rotate(" + (y * 3) + "deg)";
      gosterge.classList.toggle("hazir", dy >= ESIK);
    }, { passive: true });
    document.addEventListener("touchend", function () {
      if (bas === null) return;
      var yenile = dy >= ESIK && window.scrollY <= 0;
      bas = null; dy = 0;
      gosterge.style.transform = ""; gosterge.classList.remove("hazir");
      if (!yenile) return;
      if (kayipVar() && !confirm("Bu sayfada kaydedilmemiş değişiklik var; yenilenirse kaybolur. Yine de yenilensin mi?")) return;
      gosterge.classList.add("donuyor");
      /* iOS'un kendi esneme (sayfanın aşağı uzayıp geri gelmesi) bitmeden yenilenirse yeni sayfada sabit öğeler
         (ör. "Yazıları düzenle") birkaç kare esneme kadar yukarıda çizilir. Sayfa yerine oturunca (en çok 700 ms) yenile. */
      var bas2 = Date.now(), sakin = 0;
      (function bekle() {
        var yerinde = window.scrollY === 0 && !(window.visualViewport && Math.abs(window.visualViewport.offsetTop) > 0.5);
        sakin = yerinde ? sakin + 1 : 0;
        if (sakin >= 3 || Date.now() - bas2 > 700) location.reload();
        else requestAnimationFrame(bekle);
      })();
    }, { passive: true });
  })();

  /* --- 3) dosya bağlantıları --- */
  var DOSYA = /\/egitim\/(dl\.php|tez-indir\.php)|\/egitim\/dosyalar\.php\?(.*&)?d=|[?&](belge|indir)=|\.(pptx?|ppsx?|docx?|xlsx?|odt|odp|ods|rtf|pdf|zip|csv)(\?|#|$)/i;
  var VIDEO = /\.(mp4|m4v|webm|mov|mp3|m4a)(&|\?|#|$)/i;
  function dosyaAdi(yanit, url) {
    var cd = yanit.headers.get("Content-Disposition") || "", m = cd.match(/filename\*=UTF-8''([^;]+)/i) || cd.match(/filename="?([^";]+)"?/i);
    var ad = "";
    try { ad = m ? decodeURIComponent(m[1]) : ""; } catch (e) { ad = m ? m[1] : ""; }
    if (!ad) { var p = url.pathname.split("/").pop(), d = url.searchParams.get("d"); ad = d ? d.split("/").pop() : p; }
    return ad || "dosya";
  }
  function sayfaAc(ad, dosya, blobUrl) {
    var k = document.createElement("div"); k.className = "uy-sayfa"; k.setAttribute("role", "dialog"); k.setAttribute("aria-label", ad);
    var paylas = navigator.canShare && navigator.canShare({ files: [dosya] });
    k.innerHTML = '<div class="uy-kutu"><b></b><span class="uy-boy"></span><div class="uy-dugmeler"></div></div>';
    k.querySelector("b").textContent = ad;
    k.querySelector(".uy-boy").textContent = (dosya.size / 1048576).toFixed(1).replace(".", ",") + " MB";
    var dg = k.querySelector(".uy-dugmeler");
    function dugme(et, ana, f) { var x = document.createElement("button"); x.type = "button"; x.textContent = et; if (ana) x.className = "ana"; x.addEventListener("click", f); dg.appendChild(x); }
    function kapat() { k.remove(); setTimeout(function () { URL.revokeObjectURL(blobUrl); }, 60000); }
    if (paylas) dugme("Kaydet / uygulamada aç", true, function () {
      navigator.share({ files: [dosya], title: ad }).then(kapat, function (e) { if (e && e.name !== "AbortError") not("Paylaşım açılamadı: " + e.message); });
    });
    else dugme("İndir", true, function () { var a = document.createElement("a"); a.href = blobUrl; a.download = ad; document.body.appendChild(a); a.click(); a.remove(); kapat(); });
    dugme("Vazgeç", false, kapat);
    k.addEventListener("click", function (e) { if (e.target === k) kapat(); });
    document.body.appendChild(k);
  }
  document.addEventListener("click", function (e) {
    if (e.defaultPrevented || e.button > 0 || e.metaKey || e.ctrlKey) return;
    var a = e.target.closest && e.target.closest("a[href]");
    if (!a || a.hasAttribute("data-dosya-yok")) return;
    var url; try { url = new URL(a.href, location.href); } catch (x) { return; }
    if (url.origin !== location.origin || !DOSYA.test(url.pathname + url.search) || VIDEO.test(url.pathname + url.search)) return;
    e.preventDefault();
    var bekle = not("Dosya hazırlanıyor…", 0);
    fetch(url.href, { credentials: "same-origin" }).then(function (r) {
      var tur = (r.headers.get("Content-Type") || "").toLowerCase();
      // Oturum düşmüşse ya da hata sayfası geldiyse dosya yerine sayfa gelir: normal gezinmeyle aç
      if (!r.ok || r.redirected || tur.indexOf("text/html") === 0) { bekle.remove(); location.href = url.href; return; }
      return r.blob().then(function (b) {
        bekle.remove();
        var ad = dosyaAdi(r, url);
        var dosya = new File([b], ad, { type: b.type || tur || "application/octet-stream" });
        sayfaAc(ad, dosya, URL.createObjectURL(dosya));
      });
    }).catch(function () { bekle.remove(); not("Dosya indirilemedi; bağlantıyı kontrol edip tekrar deneyin."); });
  });
})();
