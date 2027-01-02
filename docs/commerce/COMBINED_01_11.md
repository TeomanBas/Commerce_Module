# Birleşik geliştirme: yol haritası 01–11

Tek geliştirme dalı, tek draft PR, 11 kabul kapsamı. Base: develop 3c96511b341039757bab8659f9f96045ec4886f6. Bu belge iş takip kaydıdır, sürüm kabulü veya üretim güvenliği beyanı değildir.

| Kapsam | Güncel durum | Kalan kabul |
|---|---|---|
| 01 Yetki | İlk HTTP method/route allowlist, sahip grup koruması, negatif unit fixtures | CI strict rol negatif senaryoları ve tema yükleme/etkinleştirme arayüz izinleri eklendi; form verisi/alan/kayıt bazlı kontrol, dahili route ve sistem izinleri, audit, işlem matrisi |
| 02 Admin | Bağımsız değiştirilebilir logo, harita ve sidebar istatistiği çıkarıldı | Canlı görünüm ve rol regresyonu, ek panel kullanım kolaylığı |
| 03 Config/data | Tema public config.json/data.json, sınırlı site context | Merkezi mağaza ayarlarının tam tipli envanteri, import/export, secrets yönetimi ve migration |
| 04 Theme package | V2 ZIP upload + public JSON, paket/override snapshot, declared raster media ve bağımsız SCSS kaynak/derleme taşınabilirliği | Bağımlılıklar, tüm yerleşik fallback dosya ağacı ve medya düzenleme UI |
| 05 Draft | İzole per-file draft, ayrı publishAll izni, revision kontrollü tek dosya ve toplu yayın; tek immutable index geçişi | Gerçek storefront preview, draft backup/migration ve geçmiş nesnelerin offline bakımı |
| 06 Lifecycle | Mevcut dosya restore/undo, paket media/ ve SCSS kaynak hiyerarşisi; özel paketler için geri alınabilir arşiv, seçili tema koruması ve ortak yaşam döngüsü kilidi | Tema upgrade, kalıcı silme politikası ve medya düzenleme UI |
| 07 Storefront | Yeni bağımsız Studio Market ana sayfası ve ortak stil, üç dilli 4 yeni demo ürün ve 2 kategori, özgün görseller | Tüm storefront sayfalarında özel template, görsel QA ve erişilebilirlik |
| 08 Extensions | Native manifest v1 isteğe bağlı namespaced HTTP action beyanı doğrulanır; otomatik yetki vermez | Bağımsız SDK, event/permissions/lifecycle/compatibility ve güvenli migrations |
| 09 Critical port | Önceki yerleşik eklentiler korunur | Ödeme, kargo, totals, güvenlik/kur kritik işlevlerini sınıflandır ve port et |
| 10 Remaining port | 61 yerleşik admin controller envanteri ve sınıflandırması güncellendi | Tüm uzantıları ürünleşme/deprecation ve uyumluluk testlerine göre değerlendir |
| 11 Shipping | Önceki tarifeler, desi ve native checkout korunur; kaydetmeden tariff preview | Sipariş sevkiyat durumu, servis/teslimat, taşıyıcı adapter ve gerçek sandbox testleri |

## ACL geçişi

- Grup 1, mevcut sahip grubu korumasıdır. Hesap/grup yazma bu ilk dilimde yalnız sahip grup içindir. Var olan gruplar action alanı eklenmedikçe eski erişim davranışını korur; yeni role formu strict'i seçili açar.
- Strict listesinde yöntemi ve tam route'u ayrı ayrı girin: GET catalog/product.index, GET catalog/product.form, POST catalog/product.save. Route access zorunlu; controller modify kontrolü ayrıca yürür. Boş liste korumalı HTTP girişlerini kapatır. Login/logout ve mevcut temel framework istisnaları korunur.
- HTTP action denetimi her field mutasyonu, model, queue, event veya public API denetimi anlamına gelmez. Menü ve form tuşlarının tamamı henüz granular sonuçları yansıtmaz.
- Tema paketi yükleme ve etkinleştirme ayrı HTTP action izinleridir; legacy tema ayarları da profil veya durum değiştirildiğinde aynı etkinleştirme iznini ve design/theme modify iznini ister. Eşzamanlı ayar yazımı/aktivasyon için lifecycle kilidi ayrı kabul maddesidir.
- Rollback'te eski kod action alanını kullanmaz, bu nedenle strict grupların route izinleri ve erişimi önce gözden geçirilmeli.

## Tema dosyaları

- config.json: public tasarım/ayar değeri; data.json: public metin/liste içerikleri. Her biri JSON nesnesi, 64 KiB sınırı. Yalnız açıkça yazılan tema verileri paketlenir. Gizli bilgi veya PII koymayın; anahtar kontrolü DLP değildir.
- Twig: `{{ cm_theme_config.accent|e }}`, `{{ cm_theme_data.headline|e }}`, `{{ cm_site.name|e }}`. Bağlama uygun escape kullanın. cm_site yalnız adı, dili, satış para birimini okur. Dinamik katalog fiyat ve checkout core'da kalır.
- Manifest'te isteğe bağlı `"config":"config.json"` ve `"data":"data.json"`; dosyalar ancak bildirilmişse kabul edilir.
- Tema yöneticisinden ZIP export yeni bir ID üretir; aktif temayı veya kaynaklarını değiştirmez. Paket kaynakları ve kaydedilmiş düzenlemeler snapshot alınır; değişmemiş native core fallback'lar kopyalanmaz. En az bir Twig gerekir. Bağımsız SCSS kaynakları ve doğrulanan compiled CSS birlikte taşınır; bildirilen PNG/JPEG/WebP medya korunur. İçe aktarma otomatik aktivasyon değildir.
- V2 ZIP imzası offline operatör yolu için ayrı trust anchor gerektirir. Panel yüklemesi zaten yetkili, güvenilen tema yazarına açıktır; HTML/CSS/JS'nin güvenilir kaynak olması gerekir. Tema sandbox PHP eklenti sandbox'ı değildir.
- Eski sürüme dönüş: yerleşik tema seç, storage'ı silme; yeni veri/paket biçimi eski kod tarafından desteklenmeyebilir.

## Test
- PHP ve Docker yerel yürütücüde yok. Python statik derleme, Node sözdizimi ve imzalı ZIP fixture'ları yerel çalıştırılır; gerçek PHP ve Docker GitHub Actions'ta doğrulanır.
- Geliştirme sırasında CI sonuçları yalnız ilgili commit için geçerlidir. PR son SHA tüm zorunlu işler başarılı olmadan ve açık kabul maddeleri kapanmadan hazır değildir.

- Taslak kayıtları ayrı private theme-drafts dizininde tutulur. Yayınlanana kadar runtime ve ZIP dışa aktarımı yalnız live kaynakları okur. Tek dosya veya tüm kayıtlı taslaklar için doğrulama ve revision kontrolünden sonra tek published.json index atomik olarak değiştirilir. Önceki immutable kayıtlar ve eski workspace dosyaları okunabilir kalır; mağaza preview ve bakım/taşınabilir yedek kabulü açık.

- Studio Market, yeni studio demo kurulumlarında seçilir. Classic ve Modern profilleri ve mevcut mağazaların kataloğu korunur. Dört özgün oluşturulmuş görsel demo amaçlıdır, gerçek markalı ürün iddiası yoktur.

- Stack PR: theme lifecycle, #30 üstüne kurulur; yeni PR önce #30 dalına, #30 tüm kabul tamamlanınca develop dalına alınır. Arşiv yalnız geri alınabilir işaret, fiziksel silme değildir.
