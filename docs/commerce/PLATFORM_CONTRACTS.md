# Platform sözleşmeleri (taslak ADR)

Bu belge hedef tasarımıdır, uygulanmış API veya dizin değildir. MVC-L, Twig, existing routes, DB settings, loader ve event korunur. Fiziksel dizin taşımak için ayrı ADR, backwards compatibility ve migration PR gerekir. Her kurulum bağımsızdır; SaaS tenant kontrol düzlemi yoktur. [Ana plan](MASTER_ROADMAP.md).

## Configuration ve data (CM-020–021)
Tek ConfigRepository mantıksal erişim noktası önerilir; tek fiziksel dosya tüm veriyi barındırmaz. Varsayılanlar release-owned; environment bağlantı ve secret; DB mağaza/user/theme/extension değişkenleri. Öncelik: schema default < release/store defaults < store DB override < izinli kullanıcı UI tercihleri; yalnız deploy-owned anahtarlar için env override. Request değerleri konfigürasyon kaynağı değildir. Her key için tipi, scope, enum/range, default, sahip modül, sensitive flag, migration alias, validation ve izin kaydı. Mevcut `config_currency` hesaplama referansı, `config_sale_currency` satış ve ödeme gösterimi; seçim kaynak fiyatı değiştirmez. Merkezi config servisinin legacy config adapter'ı eski route ve eklentileri bozmamalı.

```text
upload/                         # mevcut public entry, PHP ve asset kökü
  system/config/                # versioned defaults, product identity
  install/locale/               # mevcut dil seed (temiz kurulum)
  extension/                    # legacy + paket kayıtları
  catalog/view/                 # native fallback tema
  image/                        # mevcut medya yolu (compatibility)
<private-runtime>/              # hedef, deploy tarafından belirlenir
  config/                       # instance secrets/connection, git ignored
  storage/{backups,logs,cache,sessions,updates,uploads}/
  packages/{themes,extensions}/ # trusted staged source, public asset ayrı
  data/{defaults,demo,migrations}/ # mantıksal gruplar; release kaynakları ayrı tutulur
```

`<private-runtime>` dış web root; paylaşımlı hosting uyumluluğu doğrulanmadan zorunlu yeni dizin düzeni yok. Medya ID/path portable; absolute host path/URL persist etmeme veya güvenli rewrite. DB data authoritative; export typed JSON only for nonsecret keys; credentials yeniden bağlanır. Demo seed izole, unique namespace, reversible ve CLI/web parity; mevcut gerçek veriye uygulanmaz.

## Tema sözleşmesi (CM-026–028,031,040,042)
Mevcut `catalog/view/template` native fallback ve DB override yolu korunur. Tema paketi örneği:
```text
commerce-default/
  theme.json
  config/{defaults.json,settings-schema.json}
  templates/{common,product,checkout,account,information,cms}/
  layouts/
  components/
  sections/
  assets/{css,scss,js,fonts,images}/
  language/{tr-tr,en-gb,fr-fr}/
  preview.png
```
Manifest: id (namespace), version, schema_version, compatible_core, parent, required_slots, assets, checksum/signature metadata. Çözümleme: yetkili preview draft > mağaza override (revizyonlu) > etkin tema > parent zinciri (cycle guard) > native fallback; legacy DB Twig override kontrollü migration ile eşlenir. Explicit template route allowlist. Asset URL ve cache key store/theme/version/locale/revision içerir; taslak ayrı, yayın atomik. Theme view-model API fiyat/kur/vergi hesaplamaz; yalnız backend hesap özeti. Slot sözleşmesi display-only, eklenti iş mantığı event/service. Kullanıcı değişiklikleri DB override/delta, release dosyası üzerine yazılmaz. Şema tabanlı editor blok/renk/font/spacing; raw Twig/JS yalnız güvenilir yetkili geliştirici; XSS/CSRF/secret leak testleri. Paket arşivleri public root'a körlemesine açılmaz.

## Eklenti sözleşmesi (CM-029–031)
Mevcut `upload/extension/opencart` korunur; `.cmext.zip` kabulü ve eski kayıtlı `.ocmod.zip` geçişi belgelenir. Yeni örnek paket:
```text
vendor-bilnex/
  extension.json
  install.json                   # geçici legacy adapter gerekiyorsa
  admin/{controller,model,view,language}/
  catalog/{controller,model,view,language}/
  services/
  events/
  migrations/
  config/
  assets/
  tests/
```
Manifest: immutable ID, version, schema/core/PHP constraints, dependency/conflict IDs, entrypoints, migrations, declared capabilities, author attribution, package hash ve signature. Örnek ID commerce.bilnex (gerçek API sözleşmesi ayrı). install→enable→disable→upgrade→uninstall ve data retention; dependency graph cycle guard, locks, staged immutable paths, registry state, idempotent migrations, failure cleanup; core dosya override varsayılan yasak. Güvenilir yerel PHP eklenti full process yetkisine sahip olabilir, manifest bunu sandbox yapmaz. Harici app için scoped API, webhook ve credential revoke; ayrı servis. Eklentinin route/menü/cron/event kayıtları kaldırma ve disable ile temizlenir. Eski XML override'ları test et ve kontrollü adaptör; string isim değiştirmek yeterli değil.

## Yedek ve güncelleme (CM-022–025)
- Tam yedek: maintenance veya tutarlı snapshot, DB schema+data, medya, seçili config, extension/theme paketi ve ayarları, sürüm/manifest/hash. Sırlar ayrı şifreli veya yeni kurulumda tekrar girilir; audit/retention, download yetkisi. Session/cache/log gereksiz içerik dışarıda.
- Restore: boş izole hedef, manifest/sürüm/yol/prefix kontrolü, import ve media hash, domain değişimi, URL işleme, yeni secrets, session invalidate, smoke ve rollback. Var olan DB overwrite explicit confirmation; tek SQL dosyası tam yedek değildir.
- Update: yalnız onaylı GitHub Release artifact distribution, TLS ve ayrı güven anchor; private repo geniş token install'a konulmaz. Signature/hash + expected product/repo/version + compatibility + file allowlist + no traversal/symlink/collision/oversize, anti-rollback/revocation politikası. Sürümler core/tema/eklenti ayrı; dependency preflight. Process lock, stop workers, maintenance, backup doğrulama, staged apply veya atomik release switch (hosting yeteneğine göre), migration journal, smoke, reopen. Hata halinde önceki kod+DB+data tutarlı restore; irreversible migration öncesi explicitly reviewed backup. Kesintide aynı planı güvenli devam/rollback.
- Current local signed inspection `commerce_release.php`; otomatik apply yok. Üretim update button yalnız tüm kapılar geçince etkinleşir. Health: worker heartbeat, rate freshness, disk, yedek/son başarılı restore, release status, sır içermez.

## Sipariş ve entegrasyon sözleşmeleri (CM-032–038,046–051)
- Money: source amount/currency + fixed reference quote + sale currency; exact decimal/minor-unit boundary ve explicit rounding; seçili kur/vergiler/indirim/teslimat anlık quote id. Finalized order immutable; düzeltme ayrı audit event/credit/refund. Fixed charges tanımlı base, sıralı tax priority ile bağımlı matrah; mevzuat ve bölge testleri ayrı.
- Inventory: tek depo önce, ledger/reservation/dedupe; available=on-hand-reserved; expiry, partial release, shipment ve return quantity. DB transaction/locking, nonnegative ve retry testleri. Çok depo ayrı additive genişleme.
- Payment adapter: quote, create/authorize/capture/refund/status + verified callback; provider transaction ID, idempotency key, amount/currency compare, replay protection, state transition. PAN/CVV saklama yok; provider hosted/tokenized flow. Sağlayıcı belirsiz; gerçek ödeme açılmaz.
- Shipping adapter: quote(address, cart, currency), shipment, cancel, tracking, return; package length/weight/desi, zones, free threshold, tax and shipping snapshots. External timeout/retry/pending, explicit partial shipment, duplicate prevention.
- API: versioned scope ve rotatable secret, cursor pagination, rate limit, OpenAPI, outbox/queue with retry+DLQ; mapping external ID; webhook signed timestamp/replay check, reconcile. Fiyat/stok authority conflict policy, audit redaction. İlk sağlayıcılar karar listesine bağlı.
- Admin: mevcut menüleri koru, gereksiz paralel menü yok; role-based access/modify, dynamic menu registry yalnız navigation. UI tercihleri kullanıcı bazında, business settings store bazında; keyboard/mobile, field validation, localization.
- Marketplace: merkezi index/service bağımsız, installer offline çalışır. Ürün listesi, publisher verification, package review, signed immutable releases, revocation, license/attribution; storefront merkezi servis kapansa bile çalışır.

## CM-020–025 uygulama notu
İlk uygulama ve sınırları: [Platform operasyonları](PLATFORM_OPERATIONS.md). Tek config fiziksel dosyası yerine izinli schema/legacy DB adapter; güvenilir operatör stage ve code-only managed release switch. Gerçek migration, dağıtım ve restore kabulü tamamlanmadan genel updater etkinleştirilmez.

## CM-026–031 uygulama notu
Tema/eklenti v1 pilot sözleşmesi, operator imzalı tema kurulumu, iki tema ve kaynak örnekleri: [Tema ve eklenti SDK](THEME_EXTENSION_SDK.md). Bu belge kapsam ve açık kabul kapılarını ayırır; tam marketplace veya üçüncü taraf PHP imza/upgrade sistemi değildir.
