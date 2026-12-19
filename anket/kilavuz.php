<?php
// Anket bölümü kullanma kılavuzu. Herkese açıktır (giriş istemez); statik metin.
require __DIR__ . '/ortak.php';

$giris = ben() ? '<a href="./">Anketlerime dön</a>' : '<a href="./">Giriş yap</a> · <a href="kayit.php">Hesap aç</a>';
sayfa('Kullanma kılavuzu', '
<div class="page-head"><div class="eyebrow"><a href="./">Anketler</a></div><h1>Kullanma kılavuzu</h1>
<p class="lede">Aile hekimliği asistanları için anket bölümü: hesap açma, anket hazırlama, paylaşma ve sonuçları görme.</p>
<p class="chips"><a class="chip" href="#hesap">Hesap</a> <a class="chip" href="#doldurma">Anket doldurma</a> <a class="chip" href="#olusturma">Anket açma</a> <a class="chip" href="#erisim">Kimler doldurur</a> <a class="chip" href="#sonuc">Sonuçlar</a> <a class="chip" href="#gizlilik">Gizlilik</a></p></div>

<div class="anket-bolum kilavuz">
<h2 id="ozet">Kısaca</h2>
<ul>
<li>Anket açmak için <b>hesap</b> gerekir. Doldurmak için de hesap gerekir; anketi açan kişi hesapsız seçeneklerden birini işaretlediyse bağlantıyı alan hesapsız doldurur.</li>
<li>Açtığınız anket bir <b>yöneticinin onayından</b> sonra yayına çıkar; onay ya da düzeltme notu e-postayla gelir.</li>
<li>Yanıtlar <b>kimliksiz</b> tutulur. Sonuçlar en az <b>5 yanıt</b> gelince görünür.</li>
</ul>

<h2 id="hesap">1. Hesap açma ve giriş</h2>
<ol>
<li><a href="kayit.php">Hesap aç</a> sayfasında ad soyad, e-posta, şifre (en az 8 karakter), kurum, kurum türü, il ve asistanlığa başladığınız ayı yazın. Aile hekimliği asistanı olduğunuzu ve aydınlatma metnini okuduğunuzu onaylayın.</li>
<li>E-postanıza bir doğrulama bağlantısı gelir (gerekirse istenmeyen klasörüne bakın). Bağlantı 48 saat geçerlidir. Gelmezse giriş sayfasında "Doğrulama e-postasını yeniden gönder"e basın.</li>
<li>Doğruladıktan sonra e-posta ve şifrenizle girin. Şifrenizi unuttuysanız giriş sayfasındaki "Şifremi unuttum"u kullanın. Beş yanlış denemeden sonra hesap 15 dakika kilitlenir.</li>
<li><b>Kanuni EAH asistanları</b> kayıt olmadan, Eğitim sayfasındaki kullanıcı adı ve şifreyle girebilir. Hocalar ve Kanuniadmin hesabı da böyle girer.</li>
<li>Bir anket bağlantısını açıp giriş sayfasına düştüyseniz giriş yapın ya da hesap açın; ardından doğrudan o ankete dönersiniz.</li>
</ol>
<p class="sub">Asistanlık yılınız ve kurumunuz profilinizden gelir; anketler buna göre size gösterilir. <b>Profil</b> bağlantısından değiştirebilirsiniz.</p>

<h2 id="doldurma">2. Anket doldurma</h2>
<ol>
<li>Giriş yapınca ana sayfada <b>"Doldurabileceğiniz anketler"</b> listelenir: yalnızca hedef kitlesi sizi kapsayan, yayında olan ve daha önce doldurmadığınız anketler.</li>
<li>Anketi açın, soruları yanıtlayın. Yıldızlı (*) sorular zorunludur.</li>
<li><b>Gönder</b>e basın. Gönderdikten sonra yanıt değiştirilemez ve anketi ikinci kez dolduramazsınız.</li>
</ol>

<h2 id="olusturma">3. Anket açma</h2>
<ol>
<li>Ana sayfada <b>Yeni anket</b>e basın. Başlık (5–120 karakter) ve isteğe bağlı açıklama yazın: amaç, kimin yürüttüğü, tahmini süre, etik kurul bilgisi.</li>
<li><b>Kimler doldurabilir</b> bölümünden seçin (aşağıda anlatılıyor). Hesaplı ankette hedef kitleyi asistanlık yılı, kurum türü ve ile göre daraltabilirsiniz; hiçbiri işaretli değilse herkes görür.</li>
<li>İsterseniz <b>son gün</b> koyun; o günden sonra anket kapanır.</li>
<li><b>Sorular</b> bölümünde "+ Soru ekle" ile soru ekleyin (en çok 50). Türler: tek seçim, çoklu seçim (2–20 seçenek), ölçek (1–5, uçlara etiket yazılabilir), kısa metin, uzun metin, sayı. Her soruyu zorunlu yapabilirsiniz. Soru türünü seçince kartta o türü anlatan kısa bir ipucu çıkar; oklar soruyu taşır, Kopyala aynı sorudan bir tane daha oluşturur.</li>
<li><b>Google Form\'dan aktar:</b> herkese açık bir Google Form bağlantısını yapıştırıp "Soruları getir"e basarsanız sorular forma dolar; kaydetmeden önce düzenlersiniz. Yalnızca sorular gelir, yanıtlar gelmez. Giriş isteyen (kuruma kısıtlı) formlar okunamaz; tablo ve dosya yükleme soruları aktarılmaz, atlananlar ekranda listelenir.</li>
<li><b>Taslağı kaydet</b> ile sonra devam edebilirsiniz. Hazırsanız <b>Onaya gönder</b>e basın.</li>
</ol>

<h3 id="onay">Onay süreci</h3>
<ul>
<li>Onaya giden anketi <b>anket yöneticileri</b> görür: Eğitim ana yöneticisi, hocalar ve Kanuniadmin hesabı. Uygun bulursa "Onayla ve yayınla"ya basar; anket yayına çıkar ve size e-posta gelir.</li>
<li>Düzeltme gerekirse yönetici bir not yazar; anket "Düzeltme istendi" durumuna geçer, notu e-postayla ve anket sayfasında görürsünüz. Düzenleyip yeniden onaya gönderirsiniz.</li>
<li>Onay beklerken <b>Onaydan geri çek</b> ya da <b>Düzenle</b> yapabilirsiniz. Yayına çıkan anketin soruları değiştirilemez.</li>
<li>Anket yöneticilerinin kendi anketleri onay beklemeden doğrudan yayına çıkar ("Yayınla").</li>
<li>Yayındaki anketi <b>Anketi kapat</b> ile kapatabilir, süresi dolmadıysa <b>Yeniden aç</b> ile açabilirsiniz. <b>Anketi sil</b> anketi ve bütün yanıtları kalıcı siler.</li>
</ul>

<h2 id="erisim">4. Kimler doldurur: üç seçenek</h2>
<div class="tablewrap"><table class="asi dosya"><thead><tr><th>Seçenek</th><th>Ne zaman</th><th>Nasıl çalışır</th></tr></thead><tbody>
<tr><td><b>Hesabı olan asistanlar</b> (varsayılan)</td><td>Asistanlara yönelik, tekrarın kesin önlenmesi gereken anketler</td><td>Hedef kitleye göre listede görünür. Herkes bir kez doldurur; hesap kimliğiyle denetlenir.</td></tr>
<tr><td><b>Hesapsız, tek ortak bağlantı</b></td><td>Hesabı olmayan kişiler (sahadaki aile hekimleri vb.) ve hızlı anketler</td><td>Bağlantıyı açan herkes doldurur. Tekrar doldurma tarayıcı çerezi ile engellenir; başka tarayıcı ya da gizli pencereyle yeniden doldurulabilir, bu yüzden kesin tekillik gerekmeyen anketlerde kullanın. Bot yanıtlarına karşı gizli alan ve süre denetimi vardır.</td></tr>
<tr><td><b>Hesapsız, kişiye özel tek kullanımlık bağlantılar</b></td><td>Hesapsız ama her kişinin bir kez dolduracağı anketler</td><td>Anket sayfasından istediğiniz sayıda bağlantı üretirsiniz (en çok 1000). Her kişiye ayrı bağlantı gönderin; bir bağlantı bir kez çalışır. Hangi bağlantının kullanıldığını görürsünüz ama yanıtlar bağlantıdan bağımsız, rastgele sırada saklanır.</td></tr>
</tbody></table></div>
<p class="sub">E-posta doğrulaması kullanılmaz. Hedef kitle filtresi yalnızca hesaplı seçenekte geçerlidir.</p>

<h2 id="paylas">5. Paylaş kutusu</h2>
<ul>
<li>Yayındaki anketin sayfasında <b>Paylaş</b> kutusu çıkar: anketin doğrudan bağlantısı, <b>Kopyala</b> ve <b>WhatsApp</b> düğmeleriyle. Bağlantıyı gruplara gönderin.</li>
<li>Hesaplı ankette bağlantıyı açan kişi giriş yapar (hesabı yoksa açar) ve doğrudan ankete düşer. Hesapsız ankette giriş istenmez.</li>
<li>Kişiye özel bağlantılı ankette kutu yerine <b>Kişiye özel bağlantılar</b> bölümü olur: sayı yazıp "Bağlantı üret"e basın, kullanılmamış bağlantıları "Hepsini kopyala" ile alın ya da <b>CSV indir</b> ile tablo olarak indirin. Bağlantılar anket yayına çıkınca çalışır.</li>
</ul>

<h2 id="sonuc">6. Sonuçlar ve CSV</h2>
<ul>
<li>Anketi açan kişi ve anket yöneticileri, anket sayfasındaki ya da listedeki <b>Sonuçlar</b> bağlantısından sonuçları görür.</li>
<li>Sonuçlar <b>en az 5 yanıt</b> gelene dek gösterilmez; az yanıtta kimin ne dediği tahmin edilebilir.</li>
<li>Seçmeli sorularda sayı ve yüzde çubukları, ölçekte dağılım ve ortalama, sayı sorusunda ortalama, ortanca, en az ve en çok değer, metin sorularında yanıt listesi gösterilir.</li>
<li><b>CSV indir</b> ile bütün yanıtlar Excel\'de (Türkçe ayarla) açılacak biçimde iner: bir satır bir yanıttır, çoklu seçimler " | " ile ayrılır.</li>
</ul>

<h2 id="gizlilik">7. Gizlilik</h2>
<ul>
<li>Yanıtlar ad, e-posta, zaman ya da IP adresi olmadan, rastgele sırada saklanır. Anketi açan kişi kimin ne yanıt verdiğini göremez.</li>
<li>Hesabınızda yalnızca hangi anketleri doldurduğunuz (sırasız) işaretlenir; böylece aynı anketi ikinci kez doldurmazsınız.</li>
<li>Ayrıntı için <a href="aydinlatma.php">aydınlatma metnine</a> bakın.</li>
</ul>

<h2 id="sorun">Sorun mu var?</h2>
<ul>
<li><b>Doğrulama e-postası gelmedi:</b> istenmeyen klasörüne bakın, giriş sayfasından yeniden gönderin (iki istek arasında en az 2 dakika beklenir).</li>
<li><b>Anket listemde yok:</b> hedef kitle sizi kapsamıyor, daha önce doldurmuşsunuz ya da süresi dolmuş olabilir. Profilinizdeki il, kurum ve başlangıç ayını denetleyin.</li>
<li><b>Sonuç görünmüyor:</b> 5 yanıt dolmamıştır.</li>
<li>Diğer sorular için site yöneticisine ulaşın: <a href="../hakkinda.html">Hakkımızda</a>.</li>
</ul>
<p>' . $giris . '</p>
</div>');
