# Rakip platform karşılaştırması

2026-12-21; aşağıdakiler üreticilerin resmi pazarlama ve geliştirici belgelerinden çıkarılan işlevsel referanslardır. Paket/ülke/eklenti gereksinimleri değişir; SaaS hizmetleri ile self-hosted çekirdek aynı kategori değildir. Fiyat, SLA, her planın kapsamı ve kapalı kaynak iç mimarisi doğrulanmadı. Ekran veya varlık kopyalamak amaç değildir.

| Platform | Resmi kanıt | Commerce_Module için çıkarım / ilgili hedef |
|---|---|---|
| IdeaSoft | [Özellikler](https://www.ideasoft.com.tr/ozellikler/), [paketler](https://www.ideasoft.com.tr/e-ticaret-paketleri/), [Plus](https://www.ideasoft.com.tr/plus-eticaret-paketleri/) — ödeme seçenekleri, pazaryeri bağlantıları, e-fatura/e-arşiv, tema ve tasarım seçenekleri. | TR ödeme/kargo/ERP/fatura sağlayıcıları ve işletim paneli; maliyet/plan garantisi yok. |
| Ticimax | [Entegrasyonlar](https://www.ticimax.com/entegrasyon-cozumleri/), [paketler](https://www.ticimax.com/e-ticaret-paketleri/) — ERP, tedarikçi XML ve kargo/pazaryeri akışları. | Harici kimlik eşleme, zamanlanmış import, sevkiyat ve takip numarası. |
| ikas | [Özellikler](https://ikas.com/tr/ozellikler), [tema editörü](https://support.ikas.com/tr/e-ticaret-sitenizi-temanizi-nasil-duzenleyeceginizi-ogrenin), [stok lokasyonları](https://support.ikas.com/tr/stok-lokasyonlari), [kargo ayarları](https://support.ikas.com/tr/kargo-ayarlari). | Taslak tema/önizleme/yayın, anlaşılır panel, depo ve bölge kuralları, kolay checkout. |
| Shopify | [Theme sections](https://shopify.dev/docs/storefronts/themes/architecture/sections), [app extensions](https://shopify.dev/docs/apps/build/app-extensions), [theme app extensions](https://shopify.dev/docs/apps/build/online-store/theme-app-extensions). | Şema tabanlı düzenlenebilir bloklar, tema slotlarına eklenti bileşeni; Twig korunur, Liquid kopyalanmaz. |
| WooCommerce | [Ürünler](https://woocommerce.com/document/managing-products/), [kargo bölgeleri](https://woocommerce.com/document/setting-up-shipping-zones/), [güncelleme](https://woocommerce.com/document/how-to-update-woocommerce/). | Bölge bazlı yöntemler, dosya+DB yedeği ve staging üzerinde yükseltme. |
| PrestaShop | [Tema ağacı](https://devdocs.prestashop-project.org/9/themes/concepts/theme-structure/), [tema hooks](https://devdocs.prestashop-project.org/9/themes/concepts/hooks/), [modül ağacı](https://devdocs.prestashop-project.org/9/modules/creation/module-file-structure/). | Paket standardı, display/action olay ayrımı, template override uyumluluğu. |
| Adobe Commerce | [Stok rezervasyonu](https://experienceleague.adobe.com/en/docs/commerce-admin/inventory/basics/order-status), [stok yönetimi](https://experienceleague.adobe.com/docs/commerce-admin/inventory/introduction.html), [B2B extension](https://experienceleague.adobe.com/en/docs/commerce-admin/start/resources/extensions). | Satılabilir stok, kaynak/depo, parça sevk/iade, şirket fiyatı/teklif; B2B özellikleri ilgili extension'a bağlı. |
| Shopware | [Extensions](https://developer.shopware.com/docs/guides/plugins/), [plugins](https://developer.shopware.com/docs/guides/plugins/plugins/), [apps](https://developer.shopware.com/docs/guides/plugins/apps/), [themes](https://developer.shopware.com/docs/guides/plugins/themes/). | Yerel güvenilir PHP plugin ile API/webhook üzerinden harici uygulama ayrımı; Twig tema kalıtımı ve lifecycle. |

## Yetkinlik bazında kıyas

| Boyut | Referans yetenek | Bizim açık iş |
|---|---|---|
| Katalog | WooCommerce ürün yönetimi, Ticimax XML | Toplu işlem, fiyat listeleri, varyant ve stok doğruluğu |
| Fiyat/kur | Kur ve kaynak fiyat yaklaşımı kendi gereksinimimiz; rakibin kapalı hesaplama algoritması bilinmiyor | Kaynak fiyat değişmez, satış para birimi gösterimi, exact rounding, snapshot |
| Sipariş/fulfillment | Adobe Commerce rezervasyon ve parça süreçleri | Durum, stok ledger, idempotent iade |
| TR kargo/ödeme/fatura | IdeaSoft, Ticimax, ikas entegrasyonları | Sağlayıcı seçiminden bağımsız sözleşme, sandbox ve mutabakat |
| Görsel düzenleme | Shopify sections, ikas tema editörü, Shopware kalıtımı | Tema şeması, fallback, preview/publish, slot ve asset pipeline |
| Eklenti | PrestaShop hooks, Shopify app extensions, Shopware ayrımı | Manifest, lifecycle, trust, API scope, bağımlılık ve imza |
| Taşıma/yükseltme | WooCommerce dosya+DB yedekleme/staging | Tam paket, restore rehearsal ve güvenli rollback |
| İşletim | IdeaSoft ve ikas entegre hizmet sunumu | Self-hosted işletim kılavuzu, health/alerts, destek kapsamı ayrı |
| B2B | Adobe Commerce şirket katalog/teklif | Fiyat listesi, onay ve rol ayrımı; cari/limit için ayrıca karar |
| Pazarlama | IdeaSoft/Ticimax/ikas özellik sayfaları | SEO kontrolleri, kampanya kuralları, feed ve analitik |

[Özellik matrisi](FEATURE_MATRIX.md) kendi sistemimizin durumunu, [ana plan](MASTER_ROADMAP.md) kabul testlerini belirtir. Rakip işlevi var diye birebir uygulama veya aynı ticari hizmet garantisi verilmez.
