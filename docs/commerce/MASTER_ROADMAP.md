# Ana yol haritası — 52 hedef

Tarih: 2026-12-21. [Baz çizgisi](CURRENT_STATE.md), [özellikler](FEATURE_MATRIX.md), [rakipler](COMPETITOR_ANALYSIS.md), [platform sözleşmeleri](PLATFORM_CONTRACTS.md). Tarihsel CM-001–011 numaraları yeniden kullanılmaz. Bu liste önceki sekiz aşamanın 50 maddesini korur; baz çizgisi regresyon uzlaştırma ve açık karar/varsayım görüşmesi eklenerek 52 hedef oluşturulmuştur. CM-012–063 yeni görev kimlikleri; plan onayı olmadan tamamlandı sayılmaz. P0 sürüm şartı, P1 ticari rekabet, P2 genişleme. Marketplace P0 işleri yalnız Marketplace yayın kapısıdır; ilk kararlı mağaza sürümü ücretli mağazaya bağımlı değildir. Fazlar tematik; bağımlılıklar önceliklidir, örneğin CM-032 P0 finans testleri tema tasarımını beklemez. Doküman PR'ı uygulama işi tamamlamaz.

## 1 — Analiz ve mimari

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-012 | Baz çizgisi ve açık regresyonlar | P0 | — | CURRENT_STATE.md F01–F03; CI, kur/silme | PR #23'ün ilgili 14 dosyası güncel develop ile karşılaştırılır; lisans ve audit hataları ayrı kod PR'ında çözülür; aynı head için tüm CI yeşil. |
| CM-013 | Kaynak denetimi ve özellik envanteri | P0 | 12 | admin/catalog/system/install, scripts/ci | Tüm ana özelliklerin route, şema ve test kanıtı matriste; bilinmeyen davranışlar açıkça işaretli. |
| CM-014 | Rakip benchmark | P1 | 13 | COMPETITOR_ANALYSIS.md | 8 resmi platform kaynağı; her kıyasın kapsam ve plan/eklenti sınırı yazılı. |
| CM-015 | Tema ve eklenti envanteri | P0 | 13 | extension/, view/, engine/loader.php | Yerleşik türler ve aktif/legacy paketler işlev, bağımlılık, risk ve uyumluluk durumuyla listelenir. |
| CM-016 | Config/data ADR | P0 | 13 | system/config/, setting, storage | Ayar sahibi, öncelik, scope ve secret sınırları onaylı; eski anahtarlar için geçiş haritası. |
| CM-017 | Klasör ve sözleşme standardı | P0 | 15,16 | ARCHITECTURE.md, PLATFORM_CONTRACTS.md | Mevcut upload yapısı korunarak tema/eklenti örneği ve çözümleme sözleşmesi onaylanır. |
| CM-018 | Yol haritası ve sürüm kapıları | P0 | 12–17 | ROADMAP.md, MASTER_ROADMAP.md | Tarihsel ID korunur, yeni ID tekil; P0 kapılar, PR test ve geri alma kriterleri tanımlı. |
| CM-019 | Karar ve ihtiyaç görüşmesi | P0 | 13,14 | MASTER_ROADMAP.md karar listesi | Ödeme, kargo, hosting, demo, editör, veri politikası kararları açık; sağlayıcı bilinmiyorsa sandbox/mock ve engel belirtilir. |

## 2 — Platform altyapısı

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-020 | Merkezi yapılandırma | P0 | 16,17 | system/config/, admin/model/setting/setting.php | Tip, varsayılan, scope, doğrulama, yetkilendirme ve override sırası tek servis; eski ayarlar yüklenir; sırlar API/export'ta görünmez. |
| CM-021 | Kalıcı veri ve medya | P0 | 20 | storage/, image/, config-dist.php | Sürüm dosyaları ve müşteri verisi ayrılır; dosya yolu/URL değişince medya korunur; public private ayrımı test edilir. |
| CM-022 | Yedekleme ve geri yükleme | P0 | 21 | admin/controller/tool/backup.php, storage | Tutarlı DB+dosya manifesti, şifreli opsiyon, checksum; temiz hedefte restore ve kayıt/medya doğrulama; geri dönüş denemesi. |
| CM-023 | Sunucular arası taşıma | P0 | 22 | install/, config-dist.php, storage | Yeni host/domain/path ve farklı DB prefix senaryosu; sırlar güvenli yeniden tanımlanır; eski oturumlar geçersiz. |
| CM-024 | İmzalı bağımsız updater | P0 | 20–23 | commerce_release.php, tool/upgrade.php, commerce_cli.php | Yalnız onaylı release; imza/hash/versiyon/uyumluluk/collision kontrolü, kilit+bakım+backup+ledger+smoke; bozuk paket ve kesinti rollback testi. |
| CM-025 | Sistem güvenliği ve sağlık | P0 | 12,20–24 | SECURITY.md, startup/, CI | Audit, yetki, rate limit, debug/escape, dosya izinleri, cron ve alarm; P0 bulgu açık değil, sağlık sayfası sır sızdırmaz. |

## 3 — Tema ve eklenti altyapısı

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-026 | Tema manifest/çözümleyici | P0 | 17,20,21 | catalog/view/, template/twig.php, event/theme.php | İki bağımsız tema, ID/sürüm/sözleşme doğrulaması; fallback ve cache anahtarı; eski override'lar korunur. |
| CM-027 | Tema paket yükleme/değiştirme | P0 | 26,25 | extension installer, extension/theme | Güvenli ZIP staging, uyumluluk, etkin tema atomik seçimi; hatalı tema önceki temayı bozmaz. |
| CM-028 | Tema özelleştirme/önizleme | P1 | 26,27 | admin/design/theme, catalog/view | Şema tabanlı renk/font/layout ve slot; yetkili taslak preview, publish, eski ayara dönme, güncellemede koruma. |
| CM-029 | Eklenti manifest ve lifecycle | P0 | 17,20,24,25 | extension_package.php, marketplace/installer.php, event.php | Kur/etkinleştir/durdur/yükselt/kaldır; bağımlılık, imza, migration ve path guard; yarım kurulumu geri al. |
| CM-030 | Mevcut eklenti uyarlama | P0 | 15,29 | extension/opencart/ | Tüm 61 controller tür bazında retain/replace/disable; totals, currency, payment ve shipping smoke; eski paket geçişi belgeli. |
| CM-031 | Tema/eklenti uyumluluk SDK | P1 | 26–30 | loader.php, event.php, extension contracts | Versioned hook ve view-model, örnek tema+eklenti, test harness ve uyumsuz sürüm reddi; kırıcı ABI değişimi duyurulur. |

## 4 — Ticaret çekirdeği

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-032 | Sipariş ve fiyat tutarlılığı | P0 | 12,25 | cart/, checkout/confirm.php, checkout/order.php | Kaynak fiyat değişmez; EUR→USD/TRY, variant/option, indirim, sıralı vergi ve kuruş mutabakatı; ödeme sonrası immutable snapshot; eşzamanlı test. |
| CM-033 | Stok ve depo | P0 | 32 | catalog/model/checkout/order.php, product | Ledger ve tek depo rezervasyon; iki paralel sipariş son ürünü iki kere satamaz; kısmi iade ve retry stok hareketini tekrarlamaz; çok depo ayrı genişleme. |
| CM-034 | Ürün yönetimi / toplu işlem | P0 | 32,33 | admin/catalog/product, option, filter, attribute | Varyant SKU/barkod, maliyet, fiyat listesi, özel alan/satış modu; CSV dry-run, hatalı satır raporu ve tekrar import idempotent. |
| CM-035 | Sağlayıcı bağımsız ödeme | P0 | 19,32,33 | checkout/payment_method, extension/payment | Mock authorize/capture/refund; callback imzası, tutar/kur kontrolü, replay ve sıra dışı event testleri; gerçek sağlayıcı seçilmeden canlı yayın yok. |
| CM-036 | Kargo ve teslimat | P0 | 19,32,33,29 | checkout/shipping_method, extension/shipping | Bölge/desi/ağırlık/ücretsiz/teslim alma, tutar ve vergi; quote değişiminde yeniden hesap; taşıyıcı sandbox takip, duplicate shipment ve iptal. |
| CM-037 | İade, iptal ve faturalama | P0 | 32–36 | admin/sale/returns, order, adapter | Kısmi/tam iptal, iade, refund ve sevk miktarları mutabık; e-belge sağlayıcı mock ve gerçek kabul, hukuki gereklilik ayrıca doğrulanır. |
| CM-038 | Kampanya ve B2B | P1 | 32–35 | extension/total, customer_group, marketing/coupon | Öncelik/çakışma/limit, bayi onay ve fiyat listesi, kampanya+iade testleri; ticari hesaplar için ayrı onay. |

## 5 — Görünüm ve kullanılabilirlik

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-039 | Admin tasarımı | P1 | 20,25,31 | admin/view, common/column_left.php | Özgün responsive panel; erişim/modify sunucu tarafı; klavye ve rol bazlı görev senaryoları. |
| CM-040 | Özgün mağaza teması | P1 | 26–28,32 | catalog/view, themes contract | 2 farklı tema ile kategori/arama/ürün/hesap/checkout; para, locale, mobil, boş/hata durumları ve görsel regresyon. |
| CM-041 | Menü, filtre, tablo tercihleri | P1 | 39 | admin/common, list view | Kayıtlı filtre/sütun/sıra, kullanıcı scope; gizlenen menü güvenlik sınırı değildir; rol değişiminde erişim kapanır. |
| CM-042 | Görsel tema editörü | P1 | 28,31,40 | theme schema, admin/design | Blok ekle/sırala/sil, preview, undo/publish; izin, schema, sanitization; theme update custom ayarı korur. |
| CM-043 | Kurulum sihirbazı | P1 | 20–24,25 | install/, cli_install.php, cli_cloud.php | Web/CLI aynı defaults ve ön kontrol; boş DB/var olan DB guard; dil, config, demo seçimi; güvenli hata. |
| CM-044 | Demo veri setleri | P1 | 43 | install/locale, image/catalog/demo | Varsayılan boş; orijinal demo yerine hakları uygun örnekler; TR/EN/FR, varyant, vergi ve kur senaryosu; demo ID temizliği gerçek kayda dokunmaz. |
| CM-045 | Mobil ve erişilebilirlik | P1 | 39–44 | admin/catalog Twig/CSS | Klavye/focus/label/kontrast, 320px–desktop, checkout ve panel kritik akışları; ölçümlü Lighthouse/manual doğrulama. |

## 6 — Entegrasyon ve pazarlama

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-046 | REST API ve webhook | P0 | 25,29,32 | catalog/controller/api/, admin/user/api.php | Versioned scope/credentials, pagination, idempotency, outbox, imza, retry/DLQ; sır ve kişisel veri redaksiyonu; OpenAPI. |
| CM-047 | Bilnex entegrasyonu | P1 | 34,46 | integration adapter | Dokümante API erişimi ve sandbox; SKU eşleme, otorite kuralı, dry-run, fiyat/stok/sipariş retry ve mutabakat. |
| CM-048 | Muhasebe/e-belge | P1 | 37,46 | invoice adapter | Sağlayıcı sözleşmesi, idempotent belge, iptal/iade, PDF/veri erişimi; geçerli mevzuat ve sandbox onayı. |
| CM-049 | Pazaryeri entegrasyonları | P2 | 33,34,46 | integration adapter | Bir sağlayıcı pilot; ürün eşleme, kanala stok/fiyat, sipariş ve iptal senkronu; retry ve rate limit. |
| CM-050 | SEO ve pazarlama | P1 | 34,40,46 | design/seo_url, marketing, cms | Canonical, sitemap, redirects, structured data, feed, consent, SEO kontrol puanı (sıralama garantisi değil); e-posta/SMS izinleri. |
| CM-051 | Gelişmiş raporlar | P1 | 32,33,37,46 | admin/report, extension/report | Satış, iade, kâr, stok ve müşteri raporu; çoklu kur geçmiş oranı; export yetkisi ve toplam mutabakat. |

## 7 — Marketplace

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-052 | Merkezi tema kataloğu | P2 | 27,31,42,46 | external service + local manager | Arama, filtre, preview, manifest, bağımsız kurulumda indir/onayla; katalog hizmeti yokken mağaza çalışır. |
| CM-053 | Merkezi eklenti kataloğu | P2 | 29–31,46 | external service + local installer | Uyumlu sürüm ve bağımlılık keşfi, explicit install, offline fallback. |
| CM-054 | Geliştirici yönetimi | P2 | 52,53 | marketplace service | Kimlik ve rol, yayıncı sahipliği, inceleme kuyruğu, hesap erişim iptali. |
| CM-055 | Paket imzalama ve güvenlik | P0 | 24,25,29,52,53 | signing service/registry | İmzalı immutable artifact, key rotation/revocation, malware/dependency incelemesi, kötü paket ve downgrade reddi. |
| CM-056 | Lisans ve satın alma | P2 | 54,55 | marketplace billing/entitlements | Ücretsiz/ücretli entitlement doğrulaması; GPL/üçüncü taraf hakları ve sözleşmeler ayrı incelenir; outage mevcut mağazayı kilitlemez. |
| CM-057 | Tema/eklenti güncellemesi | P2 | 24,31,55 | local extension manager | Uyumluluk check, backup, migration, rollback; müşteri ayarları korunur; revocation uyarısı. |

## 8 — Kararlı sürüm

| ID | Hedef | Öncelik | Bağımlılık (CM-) | Yollar / çalışma alanı | Kabul kriteri |
|---|---|---|---|---|---|
| CM-058 | Uçtan uca ticaret kabulü | P0 | 32–37,40 | scripts/ci + sandbox | Ürün→sepet→ödeme→stok→fatura→sevk→iade; TRY/EUR/USD, dil, vergi ve negatif senaryo; gerçek seçilmiş sağlayıcı onayı. |
| CM-059 | Performans ve güvenlik kabulü | P0 | 25,58 | CI + load/security checklist | Ölçüm hedefleri onaylı; dependency audit yeşil; concurrency, permission, package ve backup testleri başarılı. |
| CM-060 | Pilot bağımsız kurulum | P0 | 23,24,58,59 | staging deployment | Gerçekçi anonim veri ile temiz kurulum ve yükseltme, restore, domain taşıma, cron/kur; yazılı operatör kabulü. |
| CM-061 | Kullanıcı/geliştirici kılavuzları | P0 | 31,43,60 | docs/commerce | Kurulum, admin, tema/eklenti SDK, API, backup, güvenlik ve troubleshooting doğrulanmış adımlar. |
| CM-062 | Sürüm paketleri | P0 | 24,59–61 | GitHub Releases | Tekrarlanabilir imzalı paket, SBOM, changelog ve migration/rollback manifesti; GPL/attribution eksiksiz. |
| CM-063 | v1.0.0 yayın kararı | P0 | 58–62 | release gate | P0 kapalı, CI aynı commit yeşil, pilot ve operatör onayı, geri dönüş planı; ileri Marketplace özellikleri ayrı teslim edilebilir. |

## Açık kararlar (sorumlu: maintainer)
- İlk gerçek ödeme sağlayıcısı belirsiz; seçilene kadar mock, canlı satış engeli.
- Kargo sağlayıcısı, gönderi anlaşması, iade/teslim alma, desi ve bölge tarifesi?
- Hedef hosting: Docker/VM, paylaşımlı hosting veya her ikisi? PHP/MariaDB sürüm matrisi, cron ve storage erişimi?
- Tema düzenleyicide hangi bölümler serbest, hangi checkout elemanları sabit? İlk referans tema ve demo sektörü?
- Eklenti modelinde sadece güvenilir yerel PHP mi, harici API uygulamaları da mı? Legacy paket desteğinin süresi?
- Depo/rezervasyon politikası, backorder, iade, finansal rounding ve sabit vergi referansı? Hukuki/vergisel doğrulama ayrı.
- Yedek saklama süresi, hedef RPO/RTO, şifreleme anahtarı ve nasıl saklanacak? Güncelleme kanalı ve anahtar rotasyonu?
- Bilnex API/sandbox şartları, veri sahipliği, pazaryeri sırası; B2B fiyat ve cari süreçleri?
- Blog/kurumsal CMS gelecekte ayrı modül olarak genişletilecek; forum ve multi-tenant ilk kararlı kapsam dışında.

## Her PR için bitiş şablonu
1. Baz commit, ilgili CM/F bulgusu, dosyalar ve bağımlılıklar. Uygulama kodu değişikliği core modification kaydına geçer.
2. DB migration gerekiyorsa tekrar çalıştırma, eski kurulum ve restore testi; yeni seed ayrı. Temiz kurulum ve yükseltme ayrı senaryolar.
3. Ürün/fiyat/kur/vergiler için fixture, permission negatif testi ve ilgili e2e/CI. Gerçek servis yoksa mock/sandbox ve kalan engel belgelenir.
4. Değişen paketlerin ABI, UI, dil ve izin kontrolü; erişilebilirlik; özet ve geri alma.
5. PR base develop, head SHA test sonucu; merge sonrası develop SHA karşılaştırması ve yeşil CI. Otomatik merge/deploy yok.

## Uygulama PR #24

CM-012–045 ilerleme ve kalan kabul koşulları [Aşama 1–5 uygulama kaydında](PHASE_01_05_IMPLEMENTATION.md). Görevler bu tabloda otomatik kapatılmaz.

## Platform ve tema altyapısı takip PR'ları

PR #25: [Platform operasyonları](PLATFORM_OPERATIONS.md). CM-026–031 aday uygulaması: [Tema ve eklenti SDK v1](THEME_EXTENSION_SDK.md). Bu bağlantılar tamamlanma onayı değildir; kalan kabul koşulları belgelerde.

## Ticaret çekirdeği takip PR'ı

CM-032–038 kısmi aday uygulaması: [Ticaret çekirdeği pilotu](TRADE_CORE_PILOT.md). Sağlayıcı, kalıcı rezervasyon, yönetim paneli, finansal/iade kabulü ve diğer açık koşullar karşılanmadan görevler kapatılmaz.

### CM-039–057 uygulama notu · 2026-12-23
[Arayüz ve yerel entegrasyon pilotu](EXPERIENCE_HUB.md) her madde için mevcut işlevi ve kalan kabul koşulunu ayırır. Kontrollerin geçmesi canlı sağlayıcı, mevzuat, ücretli paket veya erişilebilirlik onayı sağlamaz. Yukarıdaki bağımlılık ve yayın koşulları korunur.
