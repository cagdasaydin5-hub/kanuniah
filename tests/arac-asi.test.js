const test = require("node:test");
const assert = require("node:assert");
const A = require("../assets/araclar.js");

function d(s) { const p = s.split("-"); return new Date(+p[0], +p[1] - 1, +p[2]); }
const doz = (ad, no) => A.ASI.find((a) => a[0].startsWith(ad) && a[1] === no);

test("KKK ek dozu yalnızca 270–329. günlerde; sonrası 'zamanı geçti' sayılmaz", () => {
  const ek = doz("KKK", "Ek doz");
  const dt = d("2026-01-01");
  assert.strictEqual(A.asiKapsam(ek, dt, d("2026-11-26")), null);    // 329. gün
  assert.strictEqual(A.asiKapsam(ek, dt, d("2026-11-27")), "aralik"); // 330. gün
});

test("Suçiçeği 2. doz: 1 Eylül 2026'da 72 ayı dolmuş çocuğun takviminde yok, diğerleri 72. aya kadar yakalanır", () => {
  const s2 = doz("Suçiçeği", "2. doz");
  const bugun = d("2026-12-19");
  assert.strictEqual(A.asiKapsam(s2, d("2020-08-31"), bugun), "yok");
  assert.strictEqual(A.asiKapsam(s2, d("2021-01-15"), bugun), null);
  assert.strictEqual(A.asiKapsam(s2, d("2020-10-01"), bugun), "aralik");
  assert.strictEqual(A.asiKapsam(s2, d("2024-01-01"), bugun), null);
});

test("Diğer dozlar etkilenmez", () => {
  assert.strictEqual(A.asiKapsam(doz("KKK", "1. doz"), d("2015-01-01"), d("2026-12-19")), null);
});

test("Erişkin aşı: gebede Td geçmişi ne olursa olsun 18–24. haftada Tdab önerilir", () => {
  const E = require("../assets/arac-asi-eriskin.js");
  for (const td of ["hic", "eksik", "tam10ustu", "tam"]) {
    const r = E.planla({ yas: 28, kadin: true, gebe: true, durum: {}, meslek: {}, onceki: { td } });
    const x = r.liste.find((i) => i.asi.startsWith("Td"));
    assert.strictEqual(x.tur, "simdi");
    assert.match(x.metin, /18–24\. haftada bir doz Tdab/);
  }
});
