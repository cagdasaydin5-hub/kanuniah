// Anket soru düzenleyicisi: soruları kart olarak gösterir, gönderirken gizli alana JSON yazar.
// Denetim sunucuda yapılır (anket-veri.php anket_denetle); burası yalnızca düzenleme kolaylığı.
(function () {
  "use strict";
  var form = document.getElementById("anket-form");
  var gizli = document.getElementById("sorular-json");
  var liste = document.getElementById("soru-listesi");
  var turler = window.SORU_TURLERI || {};
  var sorular;
  try { sorular = JSON.parse(gizli.value) || []; } catch (e) { sorular = []; }

  function el(etiket, ozellik, cocuklar) {
    var x = document.createElement(etiket);
    Object.keys(ozellik || {}).forEach(function (k) {
      if (k === "text") x.textContent = ozellik[k];
      else if (k === "checked") x.checked = !!ozellik[k];
      else x.setAttribute(k, ozellik[k]);
    });
    (cocuklar || []).forEach(function (c) { if (c) x.appendChild(c); });
    return x;
  }

  var IPUCU = {
    tek: "Katılımcı seçeneklerden yalnızca birini işaretler. Sonuçta her seçeneğin sayısı ve yüzdesi çıkar. Örnek: \u201cKaçıncı yıl asistanısınız?\u201d (2\u201320 seçenek)",
    coklu: "Katılımcı birden fazla seçenek işaretleyebilir. Sonuçta her seçeneğin kaç kişi tarafından işaretlendiği çıkar. Örnek: \u201cHangi rotasyonları yaptınız?\u201d (2\u201320 seçenek)",
    olcek: "Katılımcı 1\u20135 arasında puan verir; seçenek yazmazsınız. Aşağıya 1 ve 5 için kısa etiket yazabilirsiniz. Sonuçta dağılım ve ortalama çıkar. Örnek: \u201cEğitimden memnuniyetiniz?\u201d",
    kisa: "Tek satırlık serbest yanıt (en çok 200 karakter). Sonuçta yanıtlar liste olarak görünür. Örnek: \u201cÇalıştığınız ilçe?\u201d",
    uzun: "Paragraf yazılabilen serbest yanıt (en çok 2000 karakter). Sonuçta yanıtlar liste olarak görünür. Örnek: \u201cÖnerileriniz neler?\u201d",
    sayi: "Yalnızca sayı girilir. Sonuçta ortalama, ortanca, en az ve en çok değer çıkar. Örnek: \u201cAyda kaç nöbet tutuyorsunuz?\u201d"
  };
  var GENEL_IPUCU = "Zorunlu işaretli soru boş bırakılıp gönderilemez. \u2191 \u2193 soruyu yukarı ya da aşağı taşır; Kopyala aynı sorudan bir tane daha oluşturur.";

  function oku() {
    // Ekrandaki kartlardan güncel soru listesini çıkarır
    sorular = Array.prototype.map.call(liste.querySelectorAll(".soru-kart"), function (k) {
      var s = { tur: k.querySelector("[data-a=tur]").value, metin: k.querySelector("[data-a=metin]").value,
                zorunlu: k.querySelector("[data-a=zorunlu]").checked };
      var sec = k.querySelector("[data-a=secenekler]");
      if (sec) s.secenekler = sec.value.split("\n").map(function (x) { return x.trim(); }).filter(Boolean);
      var sol = k.querySelector("[data-a=sol]");
      if (sol) { s.sol = sol.value; s.sag = k.querySelector("[data-a=sag]").value; }
      return s;
    });
  }

  function ciz(odak) {
    liste.textContent = "";
    sorular.forEach(function (s, i) {
      var tur = el("select", { "data-a": "tur", "aria-label": "Soru türü" });
      Object.keys(turler).forEach(function (k) {
        var o = el("option", { value: k, text: turler[k] });
        if (k === s.tur) o.selected = true;
        tur.appendChild(o);
      });
      tur.addEventListener("change", function () { oku(); ciz(); });
      var metin = el("input", { type: "text", "data-a": "metin", maxlength: "300", placeholder: "Soru metni", "aria-label": (i + 1) + ". soru metni" });
      metin.value = s.metin || "";
      var ek = null;
      if (s.tur === "tek" || s.tur === "coklu") {
        var ta = el("textarea", { "data-a": "secenekler", rows: "4", placeholder: "Her satıra bir seçenek" });
        ta.value = (s.secenekler || []).join("\n");
        ek = el("label", {}, [el("small", { text: "Seçenekler (her satıra bir tane)" }), ta]);
      } else if (s.tur === "olcek") {
        var sol = el("input", { type: "text", "data-a": "sol", maxlength: "40", placeholder: "1 = (ör. Hiç katılmıyorum)" });
        var sag = el("input", { type: "text", "data-a": "sag", maxlength: "40", placeholder: "5 = (ör. Tamamen katılıyorum)" });
        sol.value = s.sol || ""; sag.value = s.sag || "";
        ek = el("div", { "class": "olcek-uclar" }, [sol, sag]);
      }
      var dugme = function (yazi, etiket, f, kapali) {
        var b = el("button", { type: "button", "class": "chip", "aria-label": etiket, text: yazi });
        if (kapali) b.disabled = true;
        b.addEventListener("click", function () { oku(); f(); ciz(); });
        return b;
      };
      var kart = el("div", { "class": "soru-kart" }, [
        el("div", { "class": "soru-ust" }, [el("b", { text: (i + 1) + "." }), tur,
          el("label", { "class": "onay" }, [el("input", { type: "checkbox", "data-a": "zorunlu", checked: s.zorunlu }), document.createTextNode(" Zorunlu")])]),
        el("small", { "class": "muted soru-ipucu", text: IPUCU[s.tur] || "" }),
        metin, ek,
        el("div", { "class": "chips" }, [
          dugme("↑", (i + 1) + ". soruyu yukarı al", function () { sorular.splice(i - 1, 0, sorular.splice(i, 1)[0]); }, i === 0),
          dugme("↓", (i + 1) + ". soruyu aşağı al", function () { sorular.splice(i + 1, 0, sorular.splice(i, 1)[0]); }, i === sorular.length - 1),
          dugme("Kopyala", (i + 1) + ". soruyu kopyala", function () { sorular.splice(i + 1, 0, JSON.parse(JSON.stringify(sorular[i]))); }),
          dugme("Sil", (i + 1) + ". soruyu sil", function () { sorular.splice(i, 1); })
        ])
      ]);
      liste.appendChild(kart);
    });
    if (sorular.length) liste.appendChild(el("p", { "class": "muted soru-ipucu", text: GENEL_IPUCU }));
    if (odak) { var kk = liste.querySelectorAll(".soru-kart"); var son = kk.length ? kk[kk.length - 1].querySelector("[data-a=metin]") : null; if (son) son.focus(); }
  }

  document.getElementById("soru-ekle").addEventListener("click", function () {
    oku();
    sorular.push({ tur: "tek", metin: "", zorunlu: true, secenekler: [] });
    ciz(true);
  });
  form.addEventListener("submit", function () { oku(); gizli.value = JSON.stringify(sorular); });
  if (!sorular.length) sorular.push({ tur: "tek", metin: "", zorunlu: true, secenekler: [] });
  ciz();
})();
