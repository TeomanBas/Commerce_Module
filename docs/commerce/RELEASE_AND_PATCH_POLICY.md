# Bağımsız sürüm ve yama politikası

## Sürümleme

Commerce_Module kendi MAJOR.MINOR.PATCH sürüm numaralarını kullanacaktır. Başlangıç uyumluluk referansı OpenCart 4.1.0.4'tür; mevcut VERSION sabiti ve eklenti kontrolleri ayrı bir teknik görevle değerlendirilmeden değiştirilmez. Git tag'leri yalnızca doğrulanmış ürün sürümleri için oluşturulur.

Orijinal OpenCart updater, resmi yükleme paketlerini mevcut dosyaların üzerine yazabilir ve veritabanı yükseltme işlemleri uygulayabilir. Bu nedenle kullanılmaz. CM-004 ile admin `tool/upgrade` erişim yetkisini koruyan yerel durum ekranına dönüştürülür; `download` ve `install` HTTP 403 döndürür ve upstream sorgu/indirme/kurulum zinciri çalışmaz. Installer HTTP giriş noktası framework başlatılmadan önce yalnızca açıkça izin verilen temiz kurulum adımlarına ve tamamlanma ekranına erişim sağlar. Legacy upgrade betikleri kaynak referansı olarak tutulur ancak HTTP üzerinden çalıştırılamaz. Yapılandırılmış kurulum tekrar başlatılamaz; üretimde install dizini ayrıca kaldırılmalı veya web sunucusunda engellenmelidir. Marketplace, bildirim ve kurulum promosyonu bu görevin kapsamı dışındadır.

## Seçili dış yama süreci
1. Kaynak sürüm, resmi commit/PR veya güvenlik duyurusu ve etkilenen bileşeni belirle.
2. Kendi kodumuzun etkilenip etkilenmediğini, bağlı değişiklikleri ve veri şemasını incele.
3. Görev dalında yalnızca gerekli değişiklikleri uyarlayarak uygula. Otomatik Sync fork, upstream remote veya toplu sürüm merge/rebase yoktur.
4. İlgili hatanın çözüldüğünü ve regresyon olmadığını izole ortamda doğrula.
5. PR'a kaynak URL ve commit, etki, test, uyumluluk ve geri dönüş notunu ekle.
6. Maintainer onayı ve uygun sürüm kontrolünden sonra paketle.

## Yükseltme hedefi
Doğrulanmış sürümden paket üretilecek. Paket bütünlüğü/imza doğrulaması, sürüm uyumluluğu, bakım modu, dosya ve veritabanı yedeği, kontrollü migration, smoke test ve kod/veri geri dönüşü birlikte tasarlanacaktır. Üretim kimlik bilgileri ve kullanıcı verileri sürüm paketine dahil edilmez. CM-010 hedefi: yönetim paneli, TeomanBas/Commerce_Module deposundaki onaylı GitHub Release sürümlerinden üretilen paketleri alır; herhangi bir branch'in anlık kaynak kodu veya orijinal OpenCart dağıtımı güncelleme kaynağı değildir. Private depo erişimi için imzalı paketleri sunan kontrollü bir dağıtım katmanı veya dar kapsamlı yetkilendirme ayrı tasarlanır. Kurulumlara geniş yetkili GitHub token'ı gömülmez. Paket içindeki görünür ürün kimliği Commerce_Module'a ait olacak; yasal lisans ve kaynak bildirimleri korunacaktır. Otomatik updater henüz geliştirilmedi.

## Harici yama kayıtları
| Kaynak / commit | Etkilenen bileşen | Karar | Test / sürüm |
|---|---|---|---|
| [Twig v3.31.1](https://github.com/twigphp/Twig/releases/tag/v3.31.1), `6f6ec372231b53d1d564567a78beb8844cafa132` | twig/twig | CM-003A: v3.24.0 → v3.31.1; Composer ile seçili güncelleme | [Audit ve Docker smoke](https://github.com/TeomanBas/Commerce_Module/actions/runs/50510116002) başarılı / Unreleased |
| [Symfony CVE-2026-135803](https://symfony.com/blog/ghsa-6prc-h956-hxjq-filesystem-path-treats-any-prefix-before-as-a-root-letting-paths-escape-their-base-directory), [Filesystem v6.4.50](https://github.com/symfony/filesystem/tree/v6.4.50), `9c54f695d2fcfb0bb21c8003b7a038bc631aa2e9` | symfony/filesystem | CM-003A: v6.4.34 → v6.4.50; Composer ile seçili güncelleme | [Audit ve Docker smoke](https://github.com/TeomanBas/Commerce_Module/actions/runs/50510116002) başarılı / Unreleased |

CM-003A üretim komutu (PHP 8.1, Composer 2):

```bash
composer update twig/twig:3.31.1 symfony/filesystem:6.4.50 --with-dependencies --minimal-changes --no-interaction --no-plugins --no-scripts --prefer-dist
composer validate --no-check-publish --no-interaction
composer audit --locked --no-interaction
composer check-platform-reqs --no-interaction
```

`composer.json` değiştirilmedi; `composer.lock` ve izlenen vendor dosyaları birlikte üretildi. Başka paket sürümü değişmedi. 25 bildirimi raporlayan önceki audit, yamalı bağımlılıklarda 0 bildirim raporladı. PHP 8.3 Docker ortamında temiz kurulum, mağaza ve admin giriş/paneli, korumalı HTTP yolları ve Compose yeniden oluşturulduktan sonra veri kalıcılığı doğrulandı. Smoke betiği CM-003 görev dalından `2c58535ce4c75c1fa16502f304339377ca8b0586` referansıyla geçici olarak çalıştırıldı. Var olan canlı kurulum yükseltmesi ve bütün eklenti/tema senaryoları bu test kapsamına dahil değildir. Veri şeması ve uygulama çekirdeği değişmedi. Gerekirse yama commit'i `22c92ccf7acaf754b7bf4a1f92da8886a7e870e1` ayrı bir geri dönüş PR'ında revert edilebilir; bu işlem bilinen açıkları yeniden getireceğinden yalnızca güvenli alternatif sürümle birlikte değerlendirilmelidir.

CM-010 foundation: signed operator-staged release manifests are verified in admin. Remote download and installation stay disabled; see [Commerce core](COMMERCE_CORE.md).

### PR #24 bağımlılık yaması

Twig 3.31.1 → 3.32.1, upstream Twig commit 8e37d923b298a6a82023b741ec49db46bf443689. Composer ile üretilen lock/vendor diff kullanıldı; geçici hazırlık CI işi 50885511546, job 157067965135. Symfony/Twig güvenlik duyuruları ve Composer audit kontrolü; son PR CI ayrıca gereklidir. Vendor elle düzenlenmedi.

### CM-024
Format-2 imzalı kendi repo release artifact; tam Git SHA build, uyumluluk ve dosya allowlist, ayrı trust anchor. Managed Linux düzeninde operatör onayı/backup/lock/code-only switch/smoke/journal/rollback; DB migration gerektiren paket uygulanmaz, otomatik web updater kapalı. [Platform operasyonları](PLATFORM_OPERATIONS.md).
