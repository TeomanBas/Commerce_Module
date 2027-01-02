# Çekirdek değişiklik kaydı

Başlangıç: OpenCart 4.1.0.4, commit `3b0597ec91cae3de040a63fee3834a6d910372ea`.

CM-001 yalnızca dokümantasyon değişiklikleri içerir. `upload/`, veritabanı şeması, Composer ve mevcut workflow dosyaları değiştirilmedi.

CM-006A: `system/config/product.php` ve `system/library/product.php` bağımsız kimlik sözleşmesi; admin ve install ortak controller/Twig, mağaza header/footer, admin update status ve installer step_4/promotion ile ilgili görsel/yerel dil dosyaları. Varsayılan eski mağaza logo/ikon gösterimi değiştirilir, özel mağaza ayarları ve DB verisi korunur; promosyon için dış HTTP isteği yok. Orijinal VERSION/route/extension sözleşmeleri ve yasal kaynak atıfları korunur. PHP ürün sözleşmesi ve CI smoke; gerçek sonuç PR'da. Geri dönüş: ilgili PR revert (DB migration yok).

CM-006B: `system/library/external_services.php`, admin `marketplace/{marketplace,api,promotion,installer}.php`, `startup/notification.php` ve `common/column_left.php`: eski harici servisler sabit yerel politika ile devre dışı; eski marketplace/hesap route'ları yetkili isteklerde 403 JSON, promosyon ve haber isteği yapılmaz. Yerel ZIP yükleme, eklenti listesi, izinler ve mevcut bildirim verileri korunur. Ayar ve mağaza form controller'larında eski demo logo/ikon önizlemesi yerine yerel varsayılan kullanılır, mevcut kayıt değerleri ve özel resimler korunur. Eklentiyle çözülemez çünkü güvenlik sınırı core route'larındadır. Doğrulama: izole smoke GET/POST route retleri, dosya ve DB durumları, yerel yönetim ekranları; gerçek sonuç PR'da. Geri dönüş: ilgili PR revert yalnızca güvenlik incelemesi sonrası; harici servisler kendiliğinden etkinleştirilmemeli. Migration yok.

Her çekirdek değişikliği için kayıt:
- Görev / PR / commit / sürüm.
- Etkilenen dosya, route, event, veri sözleşmesi.
- Değişiklik gerekçesi; mevcut eklenti/ayar ile neden çözülemediği.
- Önceki ve yeni davranış, uyumluluk ve güvenlik etkisi.
- Gerçek test sonucu ve geri dönüş planı.
- Dış yama kaydı varsa kaynak referansı.

| Görev | Çekirdek değişikliği | Doğrulama |
|---|---|---|
| CM-001 | Yok; dokümantasyon | Git diff ve bağlantı kontrolü |
| CM-002A | `upload/install/controller/install/step_3.php` ve `upload/install/view/template/install/step_3.twig`: web install/step_3 GET görünümünün DB host/kullanıcı/veritabanı varsayılanları açık ortam değişkenlerinden alınır, HTML attribute escape uygulanır; root varsayılanı kaldırılır. Eklenti/ayar aşaması öncesi çalıştığı için kurulum controller/view'ında hedefli değişiklik. POST/save, CLI, DB şeması ve dil anahtarları değişmedi. | Kaynak kapsamı, form alanları, YAML ve sır kontrolü; PHP/Twig çalıştırma ve temiz render doğrulaması bekleniyor. Geri dönüş: ilgili PR değişikliklerini geri al, web container'ı yeni Compose ayarlarıyla yeniden oluştur. |
| CM-004 | `upload/admin/controller/tool/upgrade.php` ve ilgili admin Twig/en-gb/fr-fr dil dosyaları: var olan route ve erişim izni korunur; yerel durum ekranı dışında işlem yok, download/install HTTP 403. `upload/install/index.php`, `upload/system/config/install.php` ve installer dil anahtarları: framework yüklenmeden önce kesin izin listesi, eski startup upgrade pre-action kaldırılır, legacy upgrade ve yapılandırılmış kurulumun tekrar başlatılması engellenir. Mevcut legacy betikler kaynak referansı olarak kalır. DB şeması, VERSION, Composer, Marketplace ve eklenti altyapısı değişmez. | `scripts/ci/smoke.py`: install.lock öncesi GET/POST legacy route reddi, kurulum sonrası yeniden kurulum reddi, config/diff/download listesi ve DB sayıları, yetkili admin salt okunur ekranı ve GET/POST reddi; gerçek CI sonucu PR'da. Geri dönüş ayrı incelemeli PR ile yapılır; upstream updater'ı tekrar etkinleştirmemek gerekir. |
| CM-005A | `upload/system/library/install_language.php`, `system/config/install.php`, installer startup/selector/model/header: açık hazır dil listesi, yerel seed varlığı ve okuma kontrolü, geçersiz dil isteğinin varsayılana dönmesi, HTML lang. Hazır EN/FR davranışı korunur. Türkçe çeviri dosyaları henüz tamamlanmadığı için varsayılan ve izin listesi değişmez; şema ve mevcut DB kayıtları değiştirilmez. | PHP dil anahtarı/placeholder kontrolü ve Docker dil seçimi regresyonu CI'a eklenir. Gerçek CI kanıtı PR'da. Geri dönüş: PR revert; veritabanı migration yoktur. |
| CM-005B | `upload/admin/language/tr-tr/` ve `upload/extension/opencart/{admin,catalog}/language/tr-tr/`: kaynak anahtarlar, biçim parametreleri ve entegrasyon sözleşmeleri değiştirilmeden 199 eksik PHP dil dosyası eklendi. `scripts/ci/check-locales.php --require-files` ile eksik PHP dosyası regresyonu engellenir. Kurulum izin listesi, DB şeması ve kayıtları değişmez. | Kaynak/çeviri anahtar ve placeholder kontrolü ile PHP syntax CI'da çalışır. Gerçek sonuç PR'da; görsel ve çok dilli DB kurulum testi bekleniyor. Geri dönüş: ilgili commit/PR revert. |
| CM-005C | `system/library/install_language.php`, `system/config/install.php`, `install/model/install/install.php`, `install/index.php`, `install/controller/install/step_3.php`, CLI kurulum betikleri ve `install/locale/*.sql`: aynı İngilizce temel ve dile özel INSERT kayıtları; en-gb ID 1, tr-tr ID 2, fr-fr ID 3; seçilen dil admin/catalog varsayılanı. SQL veri yükleyici çekirdek öncesinde çalıştığı için eklenti ile yapılamaz. Var olan uygulama tablosu saptanırsa temiz kurulum reddedilir, DROP işlemi kaldırılır. Şema ve teknik sözleşmeler aynı. | PHP locale gate ve Docker web-tr/web-en/CLI/cloud matrisi, dil tablosu, kayıt kimliği, SEO, yönetici ve mağaza dil seçimi, kalıcılık; gerçek sonuç PR'da. Var olan kurulumlara geriye dönük migration ayrı iş. Geri dönüş kod PR revert; test veritabanı temiz kurulumla yeniden oluşturulabilir, mevcut veri üzerinde seed çalıştırılmamalı. |

CM-006C: `install/opencart-en-gb.sql`, web/CLI kurulum ve `InstallLanguage`/ `Product` ile Turkey market seed, cm_ varsayılanı, legacy prefix guard ve demo KDV sınıfı atamasının kaldırılması. Mevcut DB için seed veya yeniden adlandırma migration'ı yoktur. Görsel PNG dosyaları, CKEditor yerel medya eklentisi, admin header, catalog header ve marketplace installer/installer_extension: görünür kaynak markası kaldırılır, yerel paket suffix ve XML dizini ile mevcut paket arşivlerine geri uyum. PHP namespace, teknik eklenti kodları, route'lar ve lisans/atıflar korunur. CI: temiz kurulum matrisi, eski prefix koruması, Türkiye ayarları ve gerçek yerel paket upload/install/xml/uninstall/delete, kontrol ekranları; gerçek sonuç PR'da. Rollback: incelemeli PR revert; yeni paketleri ve yeni prefix'li kurulumları eski kodla yeniden kurmayın, yedek ve ayrı upgrade değerlendirmesi gereklidir.

## CM-007–010
See [Commerce core](COMMERCE_CORE.md) for single source price/currency, native tax/shipping, rate scheduling, authorization and release verification. Original localization/menu locations, native checkout totals and flat shipping extension have been restored.

CM-007–010 installer polish: `install/step_1` controller, Twig and three locale files use a single localized start action without rendering the full licence inline. The original legal notices link, distributed licence text and attribution remain; step_2, language query and installation guards are unchanged. No schema change. CI tests locale start routes and accessible licence; revert these presentation changes independently if necessary.

CM-007–010 revision: product Data price uses one amount and one currency, existing tax class unchanged. Existing localization currency edit/list use direct quote and per-currency refresh mode; native reciprocal stays compatible. Source net price projection and source snapshot are additive. Docker-only scheduler runs CLI; production requires an explicit scheduler. Legal links relocated to ordinary header/account navigation. No upstream UI replication. CI and local reset guidance in PR; rollback requires reviewed code and database backup.

### CM-007 local-review follow-up
- Existing currency/settings controllers and rate service: automatic provider preview/safe pending persistence, transactional pre-sales base conversion, base-aware rate history, current-base write check. No new menus or shipping methods.
- Existing product detail and admin product form: avoid duplicated percentage labels and compact attribute-language selection with existing field names.
- Admin/installer headers and settings templates: responsive release PNG wordmarks, left mobile menu, no legacy theme screenshot; remove redundant visible legal navigation while retaining distributed notices and direct legal page. See COMMERCE_CORE.md.

## PR #24 — Aşama 1–5 kısmi uygulama

PR #23'ün 14 dosyası uzlaştırıldı; GPL kopyaları korundu. Composer Twig 3.32.1 güncellemesi. Yeni commerce_theme, commerce_shipping ve config/commerce_themes; catalog header ve temel tema eklentisi; mevcut marketplace installer ZIP yapısı koruması ve ağırlık tarife doğrulaması. Offline bundle ve CI testleri. Ayrıntılar PHASE_01_05_IMPLEMENTATION.md.

### CM-020–025 platform operasyonları
Admin/catalog startup setting ortak CommerceSettings adapter; mevcut admin kur saati ve desi girdi doğrulamaları schema'dan. System config default debug deploy opt-in. Commerce CLI settings/health ve rate heartbeat; mevcut tool/upgrade status bağımsız trust anchor + format 2, health göstergesi, HTTP yazma yok. Yeni Python operatör araçları layout/backup/restore/sign/stage/code switch; core schema değişikliği yok. Ayrıntılar [PLATFORM_OPERATIONS.md](PLATFORM_OPERATIONS.md).

### CM-026–031 tema/eklenti v1 pilotu
- Catalog event/theme.packaged (+ catalog action event): legacy DB/OCMOD sonrası allowlisted Twig çözümleme ve native fallback.
- Catalog common/header ve basic theme admin controller/view: ID bazlı manifest ve typed appearance.
- ExtensionPackage/marketplace installer: optional v1 manifest ve scope/compatibility kontrolü; legacy yollar korunur.
- İşletim ve risk sınırları: [Tema ve eklenti SDK](THEME_EXTENSION_SDK.md).

### CM-032–038 ticaret pilotu
- Order model: transaction + row lock, stock journal, first-confirmation snapshot, guarded pending-order update.
- Native offline payment, shipping selection/checkout, coupon: onay ve teklif doğrulaması, kupon sınırları.
- Ortak kurulum şeması ve commerce CLI: iki ek tablo, hash-onaylı stok CSV; üçüncü taraf paket sözleşmesi değişmez.
- Simülasyonlar canlı sağlayıcı değildir; kapsam, legacy restock ve kabul sınırları [TRADE_CORE_PILOT.md](TRADE_CORE_PILOT.md).

### CM-039–057 / 2026-12-23
- admin/common/header, workspace.js/css ve basic theme form/save. Menü mevcut rol çıktısından türetilir. Tarayıcı tercihleri ve theme_basic_layout eklenir. Geri dönüşte Classic seçilebilir.
- catalog/common/home, header, product, thumb ve modern tema. Ek ürün sorgusu sadece Modern içindir. Ürün JSON-LD fiyat hesaplamaz.
- install_language ve üç kurulum yolu. Yeni kurulum profili seçilir. Mevcut mağazalara seed veya migration çalıştırılmaz.
- scripts/hub isteğe bağlı yerel servis. Mağaza bu servisi çağırmaz. Durdurmak mağazayı etkilemez. Dışa aktarma salt okunur. Yerel veriler ve erişim anahtarları dağıtımın dışında tutulur.
- Doğrulama, sınırlamalar ve dönüş adımları [pilot rehberinde](EXPERIENCE_HUB.md).

- CM-040/042 düzeltmesi: Tasarım > Tema Düzenleyici artık kaynak dosya ağacı, Twig sandbox, SCSS derleme, canlı CSS/JS sunumu, profil bazlı özel kayıt ve önceki sürüme dönüş sağlar. Admin kabuğu ayrı çalışma alanıdır. Ayrıntılar [Tema çalışma alanı](THEME_WORKSPACE.md).

### CM-039–045 — panel görünüm regresyonu
- `admin/view/stylesheet/workspace.css`, `admin/view/template/common/{header,language}.twig`, `admin/view/javascript/workspace.js`: yönetim kabuğunda semantik gündüz/gece renkleri, marka/profil boyutu ve etkileşim durumları, ortak Bootstrap bileşenleri ve mobil yerleşim; mağaza görünümü ile ticaret iş mantığı değişmez.
- `scripts/ci/admin_ui.py`, `check-studio.py` ve Commerce CI: gerçek test kurulumunda salt okunur menü/form/sekme, kontrast ve taşma regresyon taraması.
- Geri alma: bu görünüm commit'ini geri çevir; veri şeması ve kayıtlı temalar değişmez.

- Yönetim navigasyonu aktif gerçek rotayı izler; doğrudan giriş, yenileme ve form rotalarında önceki oturum menüsü gösterilmez. Mod/geçiş sırasında çizim atomiktir; dashboard harita ve satış grafiği semantik renkler ve kullanılabilir genişlikle uyumlu çizilir. Yerleşik grafik Twig kaynakları dışında vendor JavaScript dosyaları değiştirilmez.


### PR #28 — Aktif mağaza tema çalışma alanı / sözleşme v2
`design/theme` aktif store=0 profilini sunucudan belirler; manager/activate/upload aynı erişim kökü ve değişiklikte iki izin kullanır. Core workspace yalnız storefront source path sözleşmesi, profil/dosya/sürüm hash'i, 10 kayıt geçmişi ve runtime sandbox. Existing view event için bilinçli boş çıktı whitespace ile temsil edilir; Loader sözleşmesi değiştirilmez. Yeni `CommerceThemeArchive` v2 ZIP'i private upload dizinine kurar, imzalı operatör CLI v1 ve v2'yi doğrular. Paket ve kullanıcı kayıtları ayrı, veritabanı şeması değişmez. `catalog/common/header` ve `common/theme_asset` mevcut store varlık zincirine JS ve v2 varlıkları ekler. Menüde exact route önce seçilir; yönetim panelinin genel tasarımı değişmez. Rollback öncesi aktif özel temayı yerleşik temaya döndürün; private upload dizinini silmeyin. Bkz. THEME_WORKSPACE.md, THEME_EXTENSION_SDK.md ve CI smoke/ZIP denetimleri.

- CM-040/052 ZIP uyumluluğu: `CommerceThemeArchive` ve `scripts/platform/theme-package.py` gerçek ZIP araçlarının eklediği boş, bildirilen dosyanın üst dizini olan kayıtları doğrulayıp yok sayar. Dosya, içerik, manifest, storage ve imza sınırları korunur; yeni alan veya migration yok. Python kabul/ret fixture ve HTTP smoke genişletildi. Geri dönüş: ilgili commit revert; önceden kurulmuş tema kaynaklarını etkilemez.


### Birleşik 01–11 — ilk geliştirme dilimi
- Admin startup, Cart/User ve user/group yönetimi: mevcut access/modify izinlerini daraltan HTTP verb + controller.method allowlist. Mevcut gruplar opt-in uyumlu; yeni grup formunda strict önceden seçili. Grup 1 dışında hesap/grup mutasyonu kısıtlı, kendi sahip hesabı düşürülemez. Dahili çağrılar, kayıt/alan bazlı yetki, kapsamlı UI ve audit henüz tamamlanmadı. Eski koda dönüşten önce strict grupları gözden geçirin; eski sürüm action listesini uygulamaz.
- Admin header/settings: bağımsız config_admin_logo (raster catalog dosyası; güvenli fallback). Yerleşik dünya haritası dashboard render'ından, sidebar sipariş istatistiği ve sorguları kaldırıldı; rapor rotaları korunur.
- Tema çalışma alanı: v2 pakette isteğe bağlı config.json/data.json, yalnız herkese açık tema içeriği; Twig cm_theme_config, cm_theme_data ve sınırlı cm_site. Mevcut tema dosyaları korunur. Admin ZIP export: yeni paket kimliği, paket kaynakları ve başarılı kaydedilmiş override'ların kilitli snapshot'ı, public JSON. v2 desteklemeyen düzenlenmiş SCSS kaynakları varsa işlem reddedilir, sessiz veri kaybı olmaz. Bu henüz tema taslak/önizleme, binary medya, tam dosya ağacı taşıma veya mağaza geneli config/data migration değildir.
- Python offline ZIP imza/doğrulama aracı ve PHP ZIP yükleme aynı public JSON sözleşmesini uygular. Rollback: eski paket yükleyici JSON dosyalarını desteklemez; önceki temaya geçin, özel storage verisini koruyun. Şema migration yok.

- Native extension.json isteğe bağlı permissions listesi kendi eklenti controller dosyalarına scope edilir; metadata hiçbir gruba otomatik izin vermez. Diğer lifecycle ve migration sınırları değişmedi. BUILTIN_EXTENSION_INVENTORY.md geçiş kontrol listesi, otomatik toplu namespace taşıması değildir.
- Weight shipping admin: kaydetmeden salt okunur tarife hesaplama ve POST save/preview denetimi. Preview vergisiz referans para biriminde, mağaza ağırlık birimindeki ücretlendirilebilir ağırlıkla çalışır; sağlayıcı API veya takip sistemi değildir.

- Private theme-drafts kaynakları, dosya bazlı draft_revision ve live base revision ile saklanır; draft endpoint ve publish ayrı HTTP action izinleridir. Yayın sırasında mevcut workspace save doğrulama/lock/revision koruması kullanılır. Storefront preview ve multi-file atomic publish henüz yok.

- PR #30 devamı: CommerceWorkspace yayınlanan override kayıtlarını hash-adresli immutable özel JSON ve tek atomik published.json index olarak saklar. İlk yazmada eski kayıt biçimi korunarak lazy geçiş yapılır. Tekli ve toplu yayın aynı kilit/revision/validasyon yolunu kullanır; dosya başına history korunur. design/theme.publishAll ek bağımsız action, AJAX editöründe toplu onay. CI HTTP fixture geçersiz/stale batch, canlı çatışma, bütün dosyaların birlikte görünmesi ve restore kontrol eder. Şema değişikliği yok. Rollback öncesi storage/DB yedeği alın, eski kod yeni index'i okumaz.

- PR #30 devamı: CommerceThemeArchive/Python signed validator v2 declared raster media ve self-contained SCSS+compiled CSS taşıma, catalog common/theme_media ve Twig cm_theme_media. PHP import compiler eşleşmesi ve medya türü/boyutu, export kaynak/derleme bütünlüğü; arşiv ve path sınırları korunur. Yeni source türleri eski okuyucuyla uyumlu değildir. Şema değişikliği yok.
- PR #30 üstü tema lifecycle: CommerceThemeLifecycle private marker/lock, CommerceTheme::available ayrı seçilebilirlik denetimi, admin design/theme ve legacy theme/basic ortak kilidi, setting modelinde tüm seçili mağazaları denetleyen sorgu. DB şema değişikliği yok; arşivli özel paket kimliği ve kaynakları korunur. Geri dönüşte eski kod archive.state işaretini tanımaz.
