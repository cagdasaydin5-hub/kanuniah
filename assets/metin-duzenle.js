/* Eğitim – admin için sayfa üzerinde yazı düzenleme. Yalnızca admin oturumunda, düzenlenebilir yazı olan sayfalara eklenir
   (egitim/ortak.php › metin_arac_ekle). Kayıt egitim/metin.php'ye gider; sunucu HTML'i yeniden temizler. */
(function () {
  "use strict";
  var hedefler = document.querySelectorAll("[data-mt]");
  if (!hedefler.length || !window.MT_T) return;

  var css = document.createElement("style");
  css.textContent =
    ".mt-dugme{position:fixed;right:max(14px,env(safe-area-inset-right));bottom:max(14px,env(safe-area-inset-bottom));z-index:39;border:0;border-radius:999px;padding:11px 16px;font:inherit;font-size:14px;font-weight:600;line-height:1;background:#6E1423;color:#fff;box-shadow:0 4px 14px rgba(0,0,0,.22);cursor:pointer}" +
    "body.mt-acik [data-mt]{outline:2px dashed #2F7FB5;outline-offset:4px;border-radius:4px;cursor:pointer;position:relative}" +
    "body.mt-acik [data-mt]:not([contenteditable=true])::before{content:'✎ ' attr(data-mt-ad);position:absolute;top:-14px;left:0;font:600 11px/1.4 system-ui,sans-serif;background:#2F7FB5;color:#fff;padding:1px 6px;border-radius:3px;white-space:nowrap}" +
    "body.mt-acik [data-mt][contenteditable=true]{outline:2px solid #6E1423;background:#fffdf6;color:#2A0F14;cursor:text;-webkit-user-select:text;user-select:text}" +
    ".menu-acik .mt-dugme{display:none}" +
    ".mt-cubuk{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:10px 0 14px;padding:8px;border:1px solid #e3d6d8;border-radius:8px;background:#faf6f6;font-size:14px}" +
    ".mt-cubuk button{font:inherit;padding:7px 11px;border-radius:6px;border:1px solid #cdbfc1;background:#fff;cursor:pointer}" +
    ".mt-cubuk button.ana{background:#6E1423;border-color:#6E1423;color:#fff}" +
    ".mt-cubuk .mt-not{flex-basis:100%;color:#6b5b5e;font-size:12.5px}" +
    ".mt-bilgi{position:fixed;left:50%;bottom:calc(70px + env(safe-area-inset-bottom));max-width:calc(100vw - 32px);transform:translateX(-50%);z-index:61;background:#1f2a33;color:#fff;padding:9px 14px;border-radius:8px;font-size:14px}";
  document.head.appendChild(css);

  var dugme = document.createElement("button");
  dugme.type = "button";
  dugme.className = "mt-dugme";
  document.body.appendChild(dugme);

  var acik = false, aktif = null, cubuk = null, eski = "", secim = null;

  // Telefonda araç çubuğundaki düğmeye dokununca yazıdaki seçim kaybolabilir; son seçim saklanır, komuttan önce geri konur.
  document.addEventListener("selectionchange", function () {
    if (!aktif) return;
    var s = window.getSelection();
    if (s && s.rangeCount && aktif.contains(s.getRangeAt(0).commonAncestorContainer)) secim = s.getRangeAt(0).cloneRange();
  });
  function secimiGeriKoy() {
    if (!secim || !aktif) return;
    var s = window.getSelection();
    if (s.rangeCount && aktif.contains(s.getRangeAt(0).commonAncestorContainer) && !s.isCollapsed) return;
    aktif.focus();
    s.removeAllRanges(); s.addRange(secim);
  }

  function yazDugme() { dugme.textContent = acik ? "✓ Düzenlemeyi bitir" : "✎ Yazıları düzenle"; }
  yazDugme();

  function bilgi(m) {
    var b = document.createElement("div");
    b.className = "mt-bilgi"; b.setAttribute("role", "status"); b.textContent = m;
    document.body.appendChild(b);
    setTimeout(function () { b.remove(); }, 2600);
  }

  function gonder(veri) {
    var f = new FormData();
    f.append("t", window.MT_T);
    Object.keys(veri).forEach(function (k) { f.append(k, veri[k]); });
    return fetch("metin.php", { method: "POST", body: f, credentials: "same-origin" }).then(function (r) {
      return r.json().catch(function () { return { hata: "Sunucu yanıtı okunamadı (" + r.status + ")." }; });
    });
  }

  function bitir(geriAl) {
    if (!aktif) return;
    if (geriAl) aktif.innerHTML = eski;
    aktif.removeAttribute("contenteditable");
    if (cubuk) cubuk.remove();
    aktif = null; cubuk = null; secim = null;
  }

  function b(etiket, is, ana) {
    var x = document.createElement("button");
    x.type = "button"; x.textContent = etiket; x.dataset.is = is;
    if (ana) x.className = "ana";
    // Düğmeye basınca seçim kaybolmasın (kalın/bağlantı için)
    x.addEventListener("mousedown", function (e) { e.preventDefault(); });
    // Kalın / Bağlantı: dokunuş odağı yazıdan almasın (seçim kalsın); olay burada tetiklenir, tarayıcının click'i iptal edilir
    if (is === "kalin" || is === "baglanti") x.addEventListener("touchend", function (e) { e.preventDefault(); x.click(); }, { passive: false });
    return x;
  }

  function basla(el) {
    if (aktif === el) return;
    bitir(true);
    aktif = el; eski = el.innerHTML;
    el.setAttribute("contenteditable", "true");
    try { document.execCommand("defaultParagraphSeparator", false, "p"); } catch (e) { /* eski tarayıcı */ }
    cubuk = document.createElement("div");
    cubuk.className = "mt-cubuk";
    cubuk.appendChild(b("Kaydet", "kaydet", true));
    cubuk.appendChild(b("Vazgeç", "vazgec"));
    cubuk.appendChild(b("Kalın", "kalin"));
    cubuk.appendChild(b("Bağlantı", "baglanti"));
    if (el.dataset.mtOzel) cubuk.appendChild(b("Varsayılana dön", "sifirla"));
    var not = document.createElement("span");
    not.className = "mt-not";
    not.textContent = el.dataset.mtMod === "satir"
      ? "Yazının üzerinde doğrudan değiştirin. Kaydedince herkes yeni hâlini görür."
      : "Yazının üzerinde doğrudan değiştirin; Enter yeni satır açar. Kaydedince herkes yeni hâlini görür.";
    cubuk.appendChild(not);
    el.insertAdjacentElement("afterend", cubuk);
    el.focus();
  }

  document.addEventListener("click", function (e) {
    var t = e.target.closest ? e.target.closest(".mt-cubuk button") : null;
    if (t && aktif) {
      var el = aktif, is = t.dataset.is;
      if (is === "vazgec") return bitir(true);
      if (is === "kalin") { secimiGeriKoy(); return document.execCommand("bold"); }
      if (is === "baglanti") {
        secimiGeriKoy();
        var r = secim;
        var u = prompt("Bağlantı adresi (ör. https://… ya da kutuphane.php):", "https://");
        if (r) { secim = r; secimiGeriKoy(); }
        if (u && u !== "https://") document.execCommand("createLink", false, u.trim());
        return;
      }
      if (is === "sifirla") {
        if (!confirm("Bu yazı ilk (varsayılan) hâline dönsün mü?")) return;
        gonder({ is: "sifirla", k: el.dataset.mt }).then(function (r) {
          if (r.ok) { bilgi("Varsayılana döndü."); setTimeout(function () { location.reload(); }, 600); }
          else bilgi(r.hata || "Olmadı.");
        });
        return;
      }
      if (is === "kaydet") {
        t.disabled = true;
        gonder({ is: "kaydet", k: el.dataset.mt, mod: el.dataset.mtMod || "blok", html: el.innerHTML }).then(function (r) {
          t.disabled = false;
          if (!r.ok) return bilgi(r.hata || "Kaydedilemedi.");
          el.innerHTML = r.html;
          el.dataset.mtOzel = "1";
          bitir(false);
          bilgi("Kaydedildi.");
        }, function () { t.disabled = false; bilgi("Bağlantı hatası; tekrar deneyin."); });
      }
      return;
    }
    if (!acik) return;
    var hedef = e.target.closest ? e.target.closest("[data-mt]") : null;
    if (hedef) {
      // Düzenleme modunda yazıdaki bağlantılar açılmaz
      if (e.target.closest("a")) e.preventDefault();
      basla(hedef);
    }
  }, true);

  // iPhone Safari düz yazıya (p, div) dokununca click olayını yalnızca öğenin kendisinde dinleyici varsa üretir;
  // belgeye bağlı dinleyici tek başına yetmez. Her düzenlenebilir yazıya boş bir dinleyici onu "tıklanabilir" yapar.
  Array.prototype.forEach.call(hedefler, function (el) { el.addEventListener("click", function () {}); });

  document.addEventListener("keydown", function (e) {
    if (!aktif || e.target !== aktif) return;
    if (e.key === "Escape") { bitir(true); return; }
    if (e.key === "Enter" && aktif.dataset.mtMod === "satir") { e.preventDefault(); document.execCommand("insertLineBreak"); }
  });

  // Yapıştırılan yazı düz metin olarak girer (Word/web biçimi taşınmasın)
  document.addEventListener("paste", function (e) {
    if (!aktif || !aktif.contains(e.target)) return;
    var m = (e.clipboardData || window.clipboardData).getData("text/plain");
    e.preventDefault();
    document.execCommand("insertText", false, m);
  });

  dugme.addEventListener("click", function () {
    acik = !acik;
    if (!acik) bitir(true);
    document.body.classList.toggle("mt-acik", acik);
    yazDugme();
    if (acik) bilgi("Değiştirmek istediğiniz yazıya dokunun.");
  });

  window.addEventListener("beforeunload", function (e) {
    if (aktif && aktif.innerHTML !== eski) { e.preventDefault(); e.returnValue = ""; }
  });
})();
