# Tema ve eklenti sözleşmesi v1 (CM-026–031)

Bu çalışma PR #25 üzerine bağımlı aşama 3 pilotudur. Mevcut admin menüleri, route, dil, veri ve ödeme hesaplamaları korunur; yeni marketplace servisi yoktur. Yeni tema/görünüm ayarları DB'de tutulur; tema dosyaları müşteri ayarı değildir.

## Tema çözümleme

```
upload/catalog/view/
  template/                    # native fallback, checkout dahil
  theme/
    classic/theme.json
    classic/templates/common/home.twig
    modern/theme.json
    modern/templates/common/home.twig
    modern/assets/theme.css
    sample-theme/              # yalnız operatör tarafından imzalı paketle kurulur
```

Sözleşme alanları: schema_version=1, core_api=1, id, version, name, stylesheet, templates. ID küçük harfli ve kök içinde; sürüm üç sayısal bölüm; izinli route listesi `system/config/commerce_themes.php`. Manifest veya dosya geçersizse tema listeden çıkar; bilinmeyen aktif tema classic/native fallback kullanır. DB Twig override ve mevcut OCMOD değiştirilmiş route önceliklidir. Packaged view, dil verileri eklendikten sonra Twig ArrayLoader ile render edilir; hata/boş çıktı native Twig'e döner. ArrayLoader cache anahtarı içeriği kapsar. Raw Twig ve CSS güvenilir operatör kodudur, sandbox değildir. Sözleşme v1 render override için common/home, common/footer, product/category, product/search, information/information ile sınırlı; checkout, hesap ve admin değiştirilmez. Header/asset işlemi mevcut native route. Classic ve Modern ana sayfa kendi dosyalarından render edilir; diğer route'lar native fallback kullanır.

Eklentiler > Eklentiler > Temalar > Varsayılan Mağaza Teması: seçilen tema ve her tema için vurgu rengi (#RRGGBB veya boş), kart yoğunluğu normal/compact. Renk örneği tarayıcıda önizlenir; mağaza ancak Kaydet ile değişir. Kullanıcı custom seçenekleri DB'de theme_basic_options altında ID bazlı saklanır. Aktif seçimi değiştirmek diğer temanın ayarını silmez. Kaydet, mevcut modify izni ile doğrulanır; geçersiz input saklanmaz. Bu henüz tam storefront preview/draft publish, slot editor veya revision history değildir.

## İmzalı tema paketi (operator-only)
Örnek kaynak: `sdk/examples/theme-starter/`. Örnekleri Git'e işlenmiş kaynak olarak tutun. ZIP içinde yalnız theme.json, manifestte belirtilen templates/<route>.twig, isteğe bağlı assets/theme.css. Arşiv dosyası doğrudan RSA SHA-256 imzasıyla doğrulanır; ayrı, operatörce sağlanan güven anahtarı kullanılır. Kötü yol, symlink, uyumsuz API, eksik/fazla dosya, boyut ve var olan ID reddedilir. İçerik ve imza aynı private snapshot üzerinden kontrol edilir. PHP, JS, XML ve core dosyalar bu theme sözleşmesinde yok. İmzalı CSS/Twig de güvenilir kod olarak incelenmeli.

```bash
# Paketleme örneği, ayrı güvenilir yayın ortamında:
(cd sdk/examples/theme-starter && zip -r /private/sample-theme.zip theme.json templates assets -D)
openssl dgst -sha256 -sign /private/theme-signing.pem -out /private/sample-theme.sig /private/sample-theme.zip
python3 scripts/platform/theme-package.py verify --archive /private/sample-theme.zip --signature /private/sample-theme.sig --public-key /trusted/theme.pem
python3 scripts/platform/theme-package.py install --archive /private/sample-theme.zip --signature /private/sample-theme.sig --public-key /trusted/theme.pem --theme-root upload/catalog/view/theme
```

ZIP dizin girişleri kabul edilmediği için -D kullanılır. Kurulum operator-owned gerçek theme root'ta kilit altında yeni ID'ye atomik rename yapar; eski tema veya ayarlar değiştirilmez. Yönetim panelinden seçim ayrı ve yetkilidir. Sürüm yükseltme v1'de overwrite yapmaz; yeni ID ile pilot yapılabilir. Önceki temaya dönmek için panelde önceki ID'yi kaydedin. Tema dizinleri üretimde PHP kullanıcısına yazılabilir olmamalı, Twig dosyalarının HTTP erişimi engellenmeli. Özel temaların yedek/restore ve managed updater ile birlikte taşınması henüz otomatik değil; operatör özel paket envanterini korumalı. Yeni tema aynı ID altında otomatik upgrade/rollback açık.

## Eklenti sözleşmesi
Mevcut .cmext.zip ve zaten kayıtlı eski paketler korunur. `install.json` JSON nesne olmalıdır. İsteğe bağlı extension.json ile yeni sözleşme: schema_version=1, core_api=1, id (paket dosya adı ile aynı), version (x.y.z), min_php (8.1+), dependencies ve migrations boş listeler. Yalnız admin/catalog/system altındaki eklentiye ait dosyalar; ortak image, OCMOD/modifications, runtime storage/vendor ve core override reddedilir. Paket metadata ve yapı uyumu yükleme/çıkarma öncesinde doğrulanır. Dependency ve migration içeren paketler desteklenmediği için reddedilir (sessiz yoksayılmaz). Mevcut legacy installer'ın kayıt/kur/kaldır/sil ve yerleşik eklenti enable/disable iş akışı değişmez. Yeni PHP paketlerinin imza/trust enforcement, registry upgrade, migration ledger, rollback ayrı hedef; yerel yetkili PHP eklentisi full process yetkisindedir. Manifest imza veya güvenlik garantisi değildir. Örnek sözleşme dosyaları sdk/examples/extension-starter/ içindedir; çalışır ticaret eklentisi değildir.

## Yerleşik uyumluluk planı (CM-030)
Baz çizgisi CURRENT_STATE.md 61 admin controller. Bu PR hiçbir yerleşik paketin ID veya route'unu değiştirmez.
| Tür | Sayı | Karar / kabul |
|---|---:|---|
| API | 2 | mevcut; kapsam ve eski uzak servis kapısı korunur |
| CAPTCHA | 1 | mevcut; gerçek doğrulama senaryosu açık |
| Currency | 2 | mevcut; kur CI regresyonu |
| Dashboard | 8 | mevcut; admin görsel ve izin testi açık |
| Fraud | 1 | mevcut; sağlayıcı sandbox açık |
| Module | 13 | mevcut; native layout/slotlar korunur, tüm modüller iki temada ayrı kabul |
| Payment | 4 | mevcut; gerçek provider ve mutabakat açık |
| Report | 15 | mevcut; finansal rapor mutabakatı açık |
| Shipping | 5 | mevcut; quote/taşıyıcı kabulü açık |
| Theme | 1 | mevcut basic yönetim sayfası genişletildi |
| Total | 9 | mevcut; fiyat/sepet/checkout regresyonları |
Toplam 61. Bu bir controller-tür envanteridir; 61 eklentinin ayrı işlev testi tamamlandı denemez.

## Test ve kalan kapılar
- Python: `python3 scripts/ci/check-theme-package.py`. İmza bozulması, tehlikeli yol, reserved ID, uyumsuz manifest, eksik/fazla dosya, mevcut tema ezilmemesi.
- PHP: `php scripts/ci/check-platform.php`, manifest uyumluluğu, şema, template fallback, CSS injection ve extension ID/shared path.
- Docker HTTP: tema seç, gerçek modern Twig marker, accent, geçersiz kaydın reddi, classic'e dön ve özel ayar korunması. Legacy installer fixture korunur.
- CM-026: iki manifest ve bağımsız home. Tüm bağımsız şablon/parent zinciri/tema cache e2e açık.
- CM-027: imzalı operator install, panel seçim/fallback; admin ZIP upload/upgrade ve gerçek hosting kabul açık.
- CM-028: iki typed ayar, yerel örnek preview, per-theme persist; gerçek draft preview/publish/undo açık.
- CM-029: optional v1 manifest + mevcut lifecycle; PHP imza/upgrade/dependency/migration/rollback açık.
- CM-030: tür bazlı inventory ve mevcut smoke; her controller ve eski müşteri paketi kabulü açık.
- CM-031: v1 örnek manifest/theme ve test harness; versioned event/view-model SDK ve working example extension açık.


## PR #28 — Sözleşme v2: mağaza dosya ağacı

V1 ve imza doğrulaması korunur. `schema_version: 2`, `core_api: 1` olan ZIP; manifestte bildirilen herhangi bir storefront Twig route veya include dosyasını, isteğe bağlı `assets/theme.css`, `assets/storefront.css`, `assets/storefront.js`, `assets/custom.css`, `assets/custom.js` ve iç içe `assets/custom/**/*.css|js` dosyalarını içerebilir. `assets` dizisinde theme.css dışındaki dosyalar ayrı ayrı belirtilir. Boş Twig dosyaları geçerlidir. Manifest v1'deki sınırlı route listesi v1 için aynen geçerlidir. Yeni v2 runtime Twig, workspace sandbox ile render edilir. Mevcut legacy DB override kayıtları yeni özel workspace kaydı olmadığında önceliğini korur.

Örnek: `sdk/examples/theme-workspace-starter/`. Python operatör aracı imzalı v1/v2 paketini doğrular ve yönetilen tema köküne kurar. Panelin Mağaza Temaları ekranı yalnız v2 kaynak ZIP'ini güvendiğiniz mağaza tasarım yöneticisi yetkisiyle özel storage'a kurar; hiçbir sunucu kodu kabul edilmez, otomatik aktivasyon veya mevcut paket üzerine yazma yapılmaz. Panel içe aktarması marketplace imzası kontrolü değildir; imzalı dağıtım için operatör aracı kullanılmalıdır.

Hem imzalı v1/v2 operatör doğrulamasında hem panel v2 yüklemesinde ZIP araçlarının ürettiği açık klasör girdileri isteğe bağlıdır. Yalnızca bildirilen dosyaların gerçek, boş üst dizin kayıtları kabul edilir; ek/boş bağımsız dizinler, traversal, bağlantı, yinelenen ve veri içeren dizin girdileri reddedilir. Klasörler yalnız doğrulama metadatasıdır, ayrı dosya olarak kurulmaz. Sınırlar: 4502 toplam girdi, 2104 dosya girdisi, önceki 16 MiB sıkıştırılmış / 32 MiB açılmış veri sınırları korunur.


### Native extension action metadata
İsteğe bağlı permissions listesi örneği: `["GET extension/sample-extension/module/example.index", "POST extension/sample-extension/module/example.save"]`. Beyanın extension ID kapsamı ve ilgili admin/controller dosyasının pakette bulunması doğrulanır, tekrarlar ve yabancı rotalar reddedilir. Beyan otomatik izin, method uygulama doğrulaması veya güvenli PHP sandbox değildir. Strict gruplara sahip yönetici açık izin verir; bağımlılık/migration/marketplace lifecycle geliştirmeleri açık. Bkz. BUILTIN_EXTENSION_INVENTORY.md.

### V2 ek sunum kaynakları

Manifest `media` listesi en fazla 100 `media/<relative>.png|jpg|jpeg|webp` dosyasını bildirir (256 KiB, 2048×2048 sınırı). SVG ve diğer ikili dosyalar kapalıdır. Twig `cm_theme_media` map'i sunar. Self-contained SCSS kaynakları `assets/custom.scss` veya `assets/custom/...` altında assets listesine eklenebilir; her kaynak için zorunlu `compiled/<sha256(path)>.css` girişi vardır. PHP import derleyip karşılaştırır; offline signed verifier kaynak ve CSS'in varlığını, yasak Sass importlarını, raster başlık/boyutlarını ve imzayı doğrular. Raw Sass public route'a çıkmaz. Paket export mevcut kaynak ile derlenmiş CSS'i birlikte üretir; eski okuyucular ek kaynakları kabul etmez.
