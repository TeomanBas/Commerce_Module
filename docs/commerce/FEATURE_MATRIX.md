# Özellik matrisi — develop 8e0ca5f

M = kaynak mevcut (üretim onayı değil), K = kısmen hazır/ek doğrulama, E = hedef yetenek için mevcut kanıt yok, B = hata/engel. Yol adları ilgili inceleme başlangıç noktalarıdır, tek başına kapsamlı runtime kanıtı değildir. [Güncel denetim](CURRENT_STATE.md), [rakip referansları](COMPETITOR_ANALYSIS.md).

| Alan | Durum | Kaynak ve mevcut kapsam | Eksik / test | Hedef |
|---|---|---|---|---|
| Kurulum ve lokalleştirme | K | `upload/install/model/install/install.php`, `system/library/install_language.php`, `install/locale/`; TR/EN/FR seed, cm_, boş DB koruma | güncel CI kırık; boş/demo seçimi, eski kurulum yükseltme | 012,043–044 |
| Marka | M | `upload/system/config/product.php`, `system/library/product.php`, `image/commerce/` | store brand ayrı; yasal kopya F02 | 012,020 |
| Katalog ve ürün | M | `upload/admin/controller/catalog/product.php`, `admin/model/catalog/product.php`; kategori, üretici, attribute, option, filter, download, review, abonelik | varyant SKU, özel alan, maliyet, toplu export/import | 032,034 |
| Para birimi | B | `upload/system/library/commerce_price.php`, `commerce_rates.php`, `admin/controller/localisation/currency.php`; kaynak ve hesaplama/satış ayrımı | #23 ayrı dal, manuel/auto cross-rate, cron canlı ağ, fixed option/discount | 012,032 |
| Vergi | K | `upload/system/library/cart/tax.php`, localisation/tax_class ve tax_rate; net/running, geo-zone, müşteri grubu | minor-unit, sabit vergi, kupon ve iade, hukuki matrah doğrulama | 032,037 |
| Sepet/checkout | K | `upload/system/library/cart/cart.php`, `catalog/controller/checkout/confirm.php` | fiyat/kur snapshot, değişim ve paralel ödeme | 032,035,058 |
| Sipariş | K | `upload/catalog/model/checkout/order.php`, `admin/controller/sale/order.php`: history, toplam, order product, status | atomiklik, idempotency, immutable finalized records | 032 |
| İade | K | `upload/admin/controller/sale/returns.php`, return status/reason/action | kısmi iade, refund/stock/sevk mutabakatı | 037 |
| Stok | K | `upload/system/library/cart/cart.php`, checkout/order addHistory | ledger, rezervasyon ve eşzamanlılık; çoklu depo | 033 |
| Kargo | K | `upload/extension/opencart/admin/controller/shipping/` (flat/free/item/pickup/weight), checkout/shipping_method | desi, taşıyıcı adapter, takip, parça sevk, iade | 036 |
| Ödeme | K | `upload/extension/opencart/admin/controller/payment/` (bank transfer, cheque, COD, free), checkout/payment_method | PSP sandbox, taksit, callback/refund/transaction, gerçek sağlayıcı belirsiz | 035 |
| Fatura/e-belge | E | native order/invoice prefix ve çıktı altyapısı | yerel e-belge entegrasyonu, doğrulanmış mali süreç | 037,048 |
| Müşteri ve B2B | K | `upload/admin/controller/customer/`, custom_field, group, approval, GDPR | şirket/bayi fiyatı, teklif/onay/cari | 038 |
| Kampanya | K | `upload/admin/controller/marketing/coupon.php`, product_discount, extension/total coupon/credit/reward | rule priority, combo, limits, refunds | 038 |
| CMS/blog | M | `upload/admin/controller/cms/`, `catalog/view/template/cms/` | işlev testi; forum kapsam dışı | 040,050 |
| SEO | K | `upload/admin/controller/design/seo_url.php`, catalog routing ve ürün meta verisi | canonical/sitemap/feed/redirect/schema/consent doğrulama, puanlama | 050 |
| Rapor | K | `upload/extension/opencart/admin/controller/report/` 15 controller | kâr, tarihsel kur ve iade mutabakatı | 051 |
| Bildirim | K | `upload/admin/controller/mail/`, catalog olayları | kuyruk, izleme, şablon, izinler, SMS | 046,050 |
| API | K | `upload/catalog/controller/api/` 9 controller; `admin/controller/user/api.php` | scoped versioned API, webhook/outbox, retry ve logs | 046 |
| ERP, Bilnex, pazaryeri | E | genel API ve cron/event başlangıcı | adapter, mapping, sandbox, reconciliation | 047–049 |
| Tema | K | `upload/catalog/view/template/`, `admin/controller/design/theme.php`, `catalog/controller/event/theme.php`, basic extension | manifest, loader resolution, preview, slot, safe override | 026–028,040,042 |
| Eklenti | K | `upload/extension/opencart/install.json`, `system/library/extension_package.php`, marketplace/installer, event/loader | manifest, registry, lifecycle, trust, dependency, rollback | 029–031 |
| Admin yetki | K | `upload/admin/controller/common/column_left.php`, startup/permission, user/user_permission | action-level matrix, audit, saved views, security | 025,039,041 |
| Configuration | K | `upload/system/config/`, config-dist, DB setting | typed unified API, layer/scope, export/validate, secrets | 020 |
| Medya/storage | K | `upload/image/`, `upload/system/storage/`, local bind mounts | kalıcı private/public ayrımı ve update exclusion | 021 |
| Taşıma/yedek | K | `upload/admin/controller/tool/backup.php`, `docker-compose.yml` | tutarlı full snapshot, encrypted archive, restore/domain rehearsal | 022–023 |
| Updater | K | `upload/system/library/commerce_release.php`, `admin/controller/tool/upgrade.php`, commerce_cli | remote signed artifact, migration ledger, rollback | 024 |
| Güvenlik/CI | B | `scripts/ci/`, `.github/workflows/`; develop CI başarısız | F01–F09, 2FA/permission/audit/health, dependency audit | 012,025,059 |
| Tema/eklenti mağazası | E | legacy remote marketplace izole, yerel installer mevcut | bağımsız katalog, trust/review, entitlement/update | 052–057 |
| Mobil | K | Bootstrap/responsive tema temeli | admin/checkout mobile ve erişilebilirlik testleri; native uygulama ayrı kapsam | 045 |
| AI / forum / multi-tenant | E | bu yetenekler için denetimde kanıt tespit edilmedi | ilk kararlı ürün kapsamı dışı | gelecekte ADR |

## Eklenti karar matrisi (ilk sınıflandırma)

| Tür | Karar | Kabul |
|---|---|---|
| api/coupon/reward, totals | Koru ve test et | fiyat, vergi ve iade tutarlılığı |
| captcha/fraud | Koru, bağımlılık ve abuse incele | güvenlik ve erişilebilirlik |
| currency ECB/Fixer | İncele, legacy paralel update önle | master switch, provider hata, manual korunur |
| dashboard/reports | Koru, yeni admin UI'ya taşı | role, tarihsel kur, doğru toplam |
| module | Koru, theme slot sözleşmesine uyarla | iki tema ve locale |
| payment | Yerleşik offline yöntemleri koru; PSP adapter ekle | sandbox ve reconcile |
| shipping | Mevcut yöntemleri koru; ortak quote/shipment sözleşmesi | bölge, vergi ve tracking |
| theme/basic | Uyumluluk/fallback olarak koru | migration ve görsel test |
| modification/legacy archive | Geçici uyum katmanı; riskli override'ı sınıflandır | signed/checked packages, çakışma raporu |
