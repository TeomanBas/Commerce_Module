# Güncel kaynak denetimi — 2026-12-21

İncelenen dal: `develop`, sabit commit [8e0ca5f](https://github.com/TeomanBas/Commerce_Module/commit/8e0ca5f4737c8aa7eb4b693189ee817e363aa32c). Git tree recursive envanteri 6.935 giriş, truncated=false. Kaynak incelemesi seçili 75 dosya, katalog/yönetim/eklenti/test yollarının envanteri, PR #22–23 ve develop CI günlükleri üzerinden yapılmıştır. Tüm PHP/JS satırlarının güvenlik denetimi değildir; yerel uygulama kurulumu, tarayıcı testi, yük testi ve canlı ödeme yapılmamıştır. Bir dosyanın mevcut olması özelliğin üretimde doğrulandığı anlamına gelmez.

Durumlar: **M** mevcut kaynak; **K** kısmi/yerleşik temel, ek test veya geliştirme; **E** hedef yetenek için kanıt yok; **B** doğrulanmış engel; **?** test gerektiren risk. P0 sürüm engeli, P1 ticari gelişim, P2 genişleme. [Özellik matrisi](FEATURE_MATRIX.md), [ana plan](MASTER_ROADMAP.md).

## Öncelikli bulgular

| ID | Öncelik / kanıt | Bulgular, etki ve işlem |
|---|---|---|
| F01 | P0 B | [#23](https://github.com/TeomanBas/Commerce_Module/pull/23) merge hedefi `feature/cm-007-commerce-core`, develop değil. [#22](https://github.com/TeomanBas/Commerce_Module/pull/22) develop'a birleştirilmiş. [Karşılaştırma](https://github.com/TeomanBas/Commerce_Module/compare/8e0ca5f4737c8aa7eb4b693189ee817e363aa32c...2674ff053fb83df7a3305d88c8ecb0278b0a1e1a) diverged: +2/-3 commit, ortak ata 657fce1961e702f0c975e319cbcea1697ca6a688; 14 dosyalık #23 düzeltmesi eski dalda. Develop `upload/system/library/commerce_rates.php:254–297` tüm grup için eksik kurda hata atıyor ve merkezi master switch kontrolü yok; `upload/system/commerce_cli.php:93–111` boş çalışmada da cache siliyor. Currency silme controller/model seçili kayıtlar için atomik toplu silme kullanmıyor. Ayrı düzeltme PR'ında yalnızca #23 değişikliklerini güncel develop'a uyarlayıp test et; dalı körlemesine merge etme. |
| F02 | P0 B | [Commerce CI 50845069230](https://github.com/TeomanBas/Commerce_Module/actions/runs/50845069230) başarısız; web-tr, web-en, cli smoke: “Public licence copy missing”. `scripts/ci/smoke.py:954–958` tam lisans metnini bekliyor; develop `upload/legal/LICENSE.txt` 2 karakter ve GPL başlığı yok. Yasal dosyanın tam, değiştirilmemiş kopyasını geri getir; arayüz markası ayrı karar, test kaldırılmayacak. |
| F03 | P0 B | Aynı koşuda Composer audit Twig için CVE-2026-156285, -156286, -156287, -156288 raporladı; PHP syntax 1533 dosya, 0 hata. Bunlar CI tarafından raporlanan duyurular; Commerce_Module'a özel istismar edilebilirlik henüz doğrulanmadı. Uygun güvenli sürümü resmi duyuru/Composer üzerinden doğrula, lock ve vendor tutarlılığını CI ile test et. |
| F04 | P0 ? | `upload/catalog/model/checkout/order.php:92–109,196+,789+` sipariş, ürün, toplam ve stok için ayrı SQL işlemleri yapıyor; bu metotlarda atomik işlem/row lock veya idempotency sınırı görülmedi. `addHistory` 861–871/938–948 stok çıkarır/ekler. Paralel son ürün satın alımı, tekrarlı durum bildirimi, yarıda hata ve stok iadesi eşzamanlılık testleri gerekli. |
| F05 | P0 ? | `upload/catalog/controller/checkout/confirm.php:232,280–282` anlık satış kuru ve mevcut siparişi günceller; `startup/currency.php:16–21` satış para birimi değişince order_id ve yöntemleri siler. Geçmiş onaylı/ödenmiş siparişi değiştirmeme, ödeme sırasında kur değişimi ve admin düzenleme testleri yok. Fiyat/tax/kur snapshot ve kuruş mutabakatı şart. |
| F06 | P0 K | `upload/system/library/commerce_release.php` sadece yerel manifest/RSA imza ve arşiv hash kontrolü. `admin/controller/tool/upgrade.php` indirme/kurulum kapalı. İmza anahtarı güven sınırı, paket içerik manifesti, kurulum planı, geri dönüş ve kesinti kurtarma tasarlanmalı. |
| F07 | P0 K | `upload/admin/controller/tool/backup.php` tablo bazlı satır gruplarıyla SQL export/restore; kullanıcı tabloları normal seçimden hariç; restore TRUNCATE/INSERT çalıştırıyor. Bu tam taşıma veya tutarlı snapshot değil. Üretimde doğrulanmış tam yedek, izole restore ve DB+medya+config uyumu olmadan kullanılabilirlik iddiası yok. |
| F08 | P0 ? | `upload/admin/controller/marketplace/installer.php:450–530` paket dosyalarını kademeli yazar, traversal segmentini atlar; bazı alanlar image/storage'a yönlenir. Tam paket ön doğrulaması, boyut/dosya sayısı, symlink/collision, staging, rollback, imza ve bağımlılık testleri gerekir. Bu gözlem uzaktan istismar kanıtı değildir. |
| F09 | P0 ? | `upload/system/library/template/twig.php:96–110` autoescape=false, debug=true; DB Twig override `catalog/controller/event/theme.php`. Bağlama göre escape ve güvenilir tema sınırı doğrulanmalı, debug üretimde kapatılmalı. Körlemesine global escape değiştirme; HTML alanlarını allowlist/sanitization ile test et. |
| F10 | P1 K | `docs/commerce/COMMERCE_CORE.md` eski ve yeni kur davranışlarını ardışık anlatıyor; bazı açıklamalar geçersiz; `ROADMAP.md` CM007–012 planı gerçekleşen PR kapsamlarıyla çakışıyor. Tarihsel kayıt korunup yeni kimlikler [ROADMAP.md](ROADMAP.md) ile ayrılır. |
| F11 | P1 K | `upload/image/catalog/demo/` eski cihaz/marka resimleri, ortak SQL seed ve yerel SQL ekleri mevcut. Yeni boş kurulum + isteğe bağlı demo paketleri; gerçek veriye zarar vermeden temizleme. |
| F12 | P1 K | `upload/admin/controller/common/column_left.php` statik permission kontrollü menü; startup permission access kontrolü var. Dinamik menü kayıtları, per-action modify, audit ve kullanıcı tercihleri testlerle genişletilmeli. |

### CI ve kanıt sınırı
- [Lint 50845069096](https://github.com/TeomanBas/Commerce_Module/actions/runs/50845069096) başarılı.
- Commerce CI: cloud başarılı, cli/web-tr/web-en başarısız, syntax/dependency job başarısız. Önceki #23'ün 10 başarılı job'u **mevcut develop başarısı sayılmaz**.
- `scripts/ci/check-commerce.php`, `check-commerce-db.php`, `check-locales.php`, `check-product.php`, `smoke.py`: fiyat/kur, vergi, locale, imza, paket, temiz kurulum ve reset testleri için temel. Güncel PR'larda aynı commit üzerinde yeniden çalıştırılmalı.
- Bu dokümantasyon PR'ı F01–F12'nin uygulama düzeltmelerini içermez; açık bulgular ayrı işlerle giderilecek.

## Gerçek dosya ağacı ve bağımlılıkları

```text
upload/
  admin/{controller,model,view,language}/
  catalog/{controller,model,view,language}/
  catalog/view/{template,javascript,stylesheet}/
  extension/opencart/{admin,catalog,install.json}
  extension/ocmod/
  system/{engine,config,helper,library,storage}/
  system/commerce_cli.php
  install/{controller,model,locale,language,view}/
  install/{opencart-en-gb.sql,opencart-fr-fr.sql}
  image/{catalog,commerce}/
docker/dev/
scripts/{ci,dev}/
.github/workflows/
```

PHP MVC-L, Twig, MySQL/MariaDB, event/loader, Composer lock + bundled vendor, Bootstrap/jQuery/SCSS, local Apache/PHP 8.3 ve MariaDB 10.11. `upload/` web root; `config-dist.php` örnekleri ve yerel config'ler, DB settings ve release identity ayrı. Docker Compose yerel amaçlı; bind mount uygulama dosyaları ve DB named volume. Üretim storage, scheduler ve web sunucusu konfigürasyonu ayrı kabul gerektirir.

## Yerleşik eklenti envanteri

`upload/extension/opencart/admin/controller/` altında 61 PHP controller: API 2, CAPTCHA 1, currency 2, dashboard 8, fraud 1, module 13, payment 4, report 15, shipping 5, theme 1, total 9 (dosya sayısıdır, ticari olarak doğrulanmış eklenti sayısı değildir).

- Kargo: flat, free, item, pickup, weight. Mevcut geo-zone ve ağırlık ayarları; taşıyıcı API kanıtı yok.
- Ödeme: bank_transfer, cheque, cod, free_checkout. Gerçek sanal POS ve refund callback canlı kabulü yok.
- Totals: coupon, credit, handling, low_order_fee, reward, shipping, sub_total, tax, total; sıralama ve kur/vergi tutarlılığı kritik.
- Modüller: account, banner, bestseller, blog, category, featured, filter, html, information, latest, special, store, topic.
- Currency ECB/Fixer legacy kolları; yeni rate engine ile uyum ve harici ağ kontrolü.
- Theme basic; rapor/dashboard ve captcha koruma; event/cron/modification yolları; legacy paket geçişi `extension_package.php`.
- Katalog CMS article/topic/comment ve abonelik modelleri var, genişletilebilir ancak bu görevde uçtan uca test edilmedi.

## Sonraki denetim
Kaynak koduna değişiklikten önce her hedef için ilgili dosyalar, route izinleri, şema, fixture ve negatif testler seçilir. Üretime çıkış öncesi F01–F09 kapatılır veya kanıtlı risk kabulü yapılır (güvenlik/lisans/finans engelleri istisnasız çözülür).

## Baz çizgisinden sonraki PR #24

Bu denetim sabit develop commitine aittir; sonrasında uygulanan ve açık kalan maddeler [uygulama kaydında](PHASE_01_05_IMPLEMENTATION.md) izlenir.
