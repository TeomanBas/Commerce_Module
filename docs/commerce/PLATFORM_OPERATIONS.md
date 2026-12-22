# CM-020–025 — Platform operasyonları

Bu PR önceki PR #24 üzerine inşa edilir. Kapsam Linux/WSL2 operatör araçları (Python 3.11+, OpenSSL, Git, MariaDB client), mevcut MVC-L/Twig ve bağımsız tek mağaza kurulumudur. Üretim dağıtımı, gerçek müşteri verisi ve otomatik network güncellemesi yapılmadı. Operatör komutları repodan ayrı, özel erişimli dizinlerde çalıştırılır.

## CM-020: Konfigürasyon sözleşmesi

- Release-owned: `upload/system/config/product.php`, `commerce_settings.php`, `commerce_themes.php`.
- Instance-owned: iki `config.php`, bağlantı bilgileri, ortam değişkenleri. Git, web export ve release dışı.
- Store-owned: DB `setting` tablosu; yönetim paneli mevcut yetki ve doğrulama akışlarını kullanır. Store ID sırasına göre legacy çözümleme admin/catalog aynı sınıftadır. Bilinmeyen eklenti ayarları korunur, dışa aktarılmaz.
- `CommerceSettings::schema()` ilk 8 anahtar için tip, scope, default tanımlar; `portable()` yalnız bu anahtarları ve typed değerlerini döndürür. Geçersiz değerler adlarıyla raporlanır, kaynak fiyat veya referans kur otomatik düzeltilmez. Scope metadata yalnız export sözleşmesidir, tüm legacy yazma yolları henüz migrate edilmedi.
- Satış/hesaplama para birimleri ayrı kalır. Kullanıcının fiyatı, vergi veya mevcut sipariş kaydı değişmez.

```bash
docker compose exec -T web php /var/www/html/system/commerce_cli.php settings
docker compose exec -T web php /var/www/html/system/commerce_cli.php health
```

Bunlar CLI-only ve read-only; export bir tam mağaza yedeği veya import değildir. Bilinmeyen/sır içeren ayarlar sorgudan ve çıktıdan hariç. Genişletilecek anahtarlar sözleşmeye eklenmeli; mevcut fiyat ve kur kuralları ayrıca doğrulanır.

## CM-021–023: Yedek, taşınabilirlik, restore

Önce bakım: trafik ve tüm yazan worker'ları durdurun; kaynak veritabanı/medya aynı anı temsil etmeli. Kaynak ve hedef için **ayrı, yetkisi tek DB ile sınırlı** MariaDB hesapları kullanın. Operatörün yalnız okuyabildiği (0600) `[client]` option dosyasını Git dışı hazırlayın; şifreyi komutta veya ortam geçmişinde paylaşmayın. Gerçek dump, güncel sipariş ve müşteri verisi ile entegrasyon sırları içerebilir. Dışa yayımlanmaz.

```bash
# Örnek: gerçek yolları ve kaynak sürümü/prefix'i değiştirin.
python3 scripts/platform/database-transfer.py --client-options /private/source.cnf dump \
  --database commerce_module --output /private/source.sql
python3 scripts/dev/portable-backup.py create --database /private/source.sql \
  --media upload/image/catalog --storage upload/system/storage \
  --version 0.1.0-dev --db-prefix cm_ --output /private/backup.zip
python3 scripts/dev/portable-backup.py verify /private/backup.zip
python3 scripts/dev/portable-backup.py restore-stage /private/backup.zip \
  --destination /private/restore-stage --version 0.1.0-dev --db-prefix cm_
```

Format 2 product/version/prefix ve dosya boyut/hash manifesti taşır; format 1 okunmaya devam eder (metadata yok). Medya + seçili `download`, `upload`, `marketplace` özel veri alt dizinleri taşınır; runtime cache/session/log, config/sırlar ve core vendor dosyaları dahil edilmez. Eklenti kodları ve ek klasörleri ayrıca envanterleyin; mevcut eklenti kaydı ve ilgili paketler tek başına çalışan kurulum garantisi değildir. Arşiv 0600, staging 0700; var olan hedefi ezmez. SHA-256 yalnız bütünlüğü doğrular, kaynak güvenini ispatlamaz; sadece güvenilir operatör dump'ını import edin. Şifreli saklama için mevcut GPG gibi bir araç ile operatör anahtar yönetimi kullanın (GPG otomatikleşmedi; şifrelenmemiş ara dosyaları da koruyun). Kurumsal retention ve anahtar kurtarma ayrıca onaylanır.

Hedefte aynı sürüm kodu, ayrı **boş** `cm_restore_*` DB ve yalnız o DB'ye yetkili kullanıcı sağlayın; hedefi henüz web'e açmayın. Başka DB'ye yazma yetkisi vermeyin. Geri yükleme, var olan DB'yi değiştirmez ve ikinci çalıştırmada dolu hedefi reddeder.

```bash
python3 scripts/platform/database-transfer.py --client-options /private/target.cnf restore \
  --stage /private/restore-stage --database cm_restore_shop --confirm-empty-target cm_restore_shop \
  --version 0.1.0-dev --db-prefix cm_ --new-url https://shop.example.com/
```

Yeni tek mağazanın URL'si verildiyse yalnız default `config_url` yeniden bağlanır. Ek mağaza satırı varsa otomatik domain değiştirme reddedilir. DB session ve geçici müşteri/yönetici tokenları temizlenir; API anahtarları/ödeme/mail sırları ayrıca döndürülür. Kısmi import hatasında hedef izole kalır, araç otomatik DROP yapmaz. Yeni bir boş hedef hazırlayıp tekrar deneyin. Tablo ön eki **aynı kalır**; farklı prefix'e otomatik SQL/eklenti veri dönüşümü, HTML içindeki eski URL'ler ve diğer servis bağlantılarının taşınması ayrı kabul işidir. SQL dump tetikleyici/rutin/event içermez; bunları kullanan özel eklentiler ayrı geçiş planı ister.

```bash
# Hedef yollar ve bağlantılar. Şifre terminalde gizli olarak istenir.
python3 scripts/platform/instance-config.py --web-root /srv/shop/current \
  --storage /srv/shop/current/system/storage --url https://shop.example.com/ \
  --db-host localhost --db-user shopapp --db-name cm_restore_shop --db-prefix cm_ \
  --output /private/target-config
```

İki dosya private staging'de üretilir. Hedefin `config.php` ve `admin/config.php` konumlarına yalnız operatör tarafından kurulmalı; izinler web PHP kullanıcısına en az gerekli okuma düzeyinde verilmelidir. Medyayı `image/catalog`, özel klasörleri izinli runtime konumlarına kopyalayın; yeni cache/session/log yaratın. `vendor` release sürümüyle eşleşmeli; framework halen DIR_STORAGE/vendor autoload sözleşmesini kullanır. Installer'ı koruyun veya kaldırın; dosya, DB sayımları, yetkiler, alan adı, kur, ödeme ve sipariş smoke testlerinden sonra trafik açın. Mevcut kurulumda otomatik fiziksel taşıma yapılmaz.

## CM-024: İmzalı release ve kısıtlı kod aktivasyonu

Yalnız onaylı kendi repo sürümleri. Build girdisi tam Git commit SHA'sıdır; canlı checkout içindeki untracked dosyalar alınmaz. Allowlist core/admin/catalog, yerleşik extension, legal ve release-owned vendor/asset içerir; config, installer, müşteri medyası ve runtime storage dışarıda. Bu **update paketi**, temiz kurulum paketi değildir. Ürün kimliği sürümü imzalı hedefle aynı olmalı; sürüm numarasını ayrıca onaylayın.

```bash
python3 scripts/platform/release.py build --source . --commit <REVIEWED_GIT_SHA> \
  --version 0.2.0 --output /private/release.zip
python3 scripts/platform/release.py sign --archive /private/release.zip \
  --private-key /private/signing.pem --current 0.1.0-dev --version 0.2.0 \
  --output /private/signed-release
python3 scripts/platform/release.py verify --package /private/signed-release \
  --public-key /trusted/public.pem --current 0.1.0-dev
python3 scripts/platform/release.py stage --package /private/signed-release \
  --public-key /trusted/public.pem --current 0.1.0-dev --destination /private/candidate
```

Yayıncı anahtarı gerçek release ortamında ayrı ve owner-only; fixture dışında burada key oluşturulmaz. Signer `--migration-required` ile DB migration gerektiren paketi işaretler. Manifest format 2 ürün/repo, hedef ve kaynak sürüm, migration flag, boyut, SHA-256 içerir; RSA/OpenSSL SHA-256 imzası. Trust anchor paketten bağımsız, web kullanıcısının değiştiremediği dizinde olmalı; staging yanında gelen public.pem'e güvenilmez. Ön kontrol path traversal, symlink, case collision, dosya/dizin çakışması, şifreli ve aşırı büyük ZIP, ürün versiyonu, downgrade ve uyumluluk kontrolleridir. Yalnız yeni hedefe açılır; özel operatör staging ile çalışılır.

Yönetim > Sistem Güncellemeleri sayfasına paket (manifest.json, manifest.sig, release.zip) mevcut DIR_STORAGE/commerce-release dizinine yerleştirilerek ve deploy ortamında `COMMERCE_RELEASE_PUBLIC_KEY=/trusted/public.pem` tanımlanarak imza/uyumluluk durumu görüntülenebilir. Web arayüzü ağdan dosya çekmez veya uygulama dosyalarını yazmaz; eski HTTP download/install 403. Admin göstergesi tam paket stage onayı değildir; Python ön kontrol zorunlu. Eski format-1 manifest artık kabul edilmez; yeniden imzalanır.

### Managed kod güncelleme ve geri alma (yeni düzen, Linux/WSL)
```text
/srv/shop/                      # operator-owned, no group/world write
  current -> releases/0.1.0-dev
  releases/0.1.0-dev/           # release code + own vendor, config, cache/session
  releases/0.2.0/              # next release
  data/media/                  # persistent, image/catalog symlink
  data/storage/{download,upload,marketplace}/  # persistent directories
  transition.json              # private journal
```

Bu fiziksel düzeni pilot ortamda hazırlamak gerekir. Önceki release'in image/catalog ve belirtilen storage alt dizinleri data altına symlink olmalı. Stable `current` yollarıyla oluşturulmuş config kullanılmalı. Üretim web root yalnız current; web sunucusu system/config/installer erişimini engellemeli, public medyada script çalıştırmamalı. Uygulama kullanıcısına kod yazma yetkisi vermeyin, runtime izinlerini ayrı ayarlayın. Araç custom extension dizini varsa reddeder; plugin lifecycle ve mevcut shared hosting/cPanel uyarlaması ayrı görevdir. Root private ve yalnız yerel operator tarafından kontrol edilir.

Trafik/worker durdurulmuş, doğrulanmış format-2 kaynak yedeği, yeni config seti, ayrı güven anchor ve operatör smoke komutu gerekir. Bu komut CI'da fixture'la denenmiştir; gerçek web sunucusunda deploy onayı değildir.

```bash
python3 scripts/platform/managed-update.py --root /srv/shop --offline-confirmed activate \
  --package /private/signed-release --public-key /trusted/public.pem \
  --backup /private/backup.zip --current-version 0.1.0-dev --db-prefix cm_ \
  --config-dir /private/target-config --smoke-command /private/smoke.sh
python3 scripts/platform/managed-update.py --root /srv/shop --offline-confirmed rollback
```

Process lock, signature, compatibility, backup, data layout, stable config preflight; yeni candidate, pending journal, atomik symlink değişimi, smoke (120 saniye sınırı), success state. Smoke hata verirse önceki pointer otomatik geri döner. İşlem ortasında kesinti/pending durumunda trafik kapalıyken rollback komutunu çalıştırın. **Yalnız DB migration içermeyen kod değişiklikleri** kabul edilir. DB/veri rollback yapılmaz; smoke testi yazma etkisi varsa izole hedef DB/medya restore gerekir. Web yöneticisinin release yayın anahtarı/repoya yazma erişimi olmaz. GitHub Release download hizmeti, key rotation, tam migration ledger, DB+code transactional restore ve otomatik staging sonrası üretime geçiş henüz yok.

## CM-025: Sağlık ve güvenlik

Ayarlar > Sistem Güncellemeleri mevcut sayfasında depolama yazılabilirliği, web kökü dışında storage, 512 MiB disk sınırı, installer koruması ve son 5 dakika rate worker heartbeat (kurun taze olup olmadığı değil) gösterilir. CLI JSON çıktısı yalnız durumlar; secret/path/ham hata içermez. Otomatik kur kapalıysa heartbeat disabled. Heartbeat hatası kur işlem sonucunu değiştirmez. `COMMERCE_DEBUG=1` yalnız geliştirme ortamında; varsayılan uygulama hata görünürlüğü kapalı, PHP/web sunucusu hata log/izinleri üretimde ayrıca denetlenmeli. GitIgnore release, trust ve heartbeat runtime dosyalarını dışarıda bırakır; daha önce track edilen sır varsa history inceleme ayrı görevdir. Otomatik alarm/rate freshness ve tüm yetki/çoklu eklenti testleri açık.

## Kabul ve kalan işler

| ID | Bu PR | Açık kabul |
|---|---|---|
| CM-020 | Ortak legacy adapter + 8 typed anahtar, secret-free export, mevcut save doğrulaması | Tüm legacy ayarlar/migration, import ve rol/scope yazma sözleşmesi |
| CM-021 | Managed release/shared data düzeni, private config staging | Var olan kurulum taşıma ve özel eklenti kodu/verisi, gerçek hosting |
| CM-022 | Dump + medya/özel storage bundle, checksum, yeni hedef restore ve DB import | Şifreli saklama/retention otomasyonu, gerçek tam restore ve zaman/record mutabakatı |
| CM-023 | Hedef config/domain, aynı prefix, DB session/token temizliği | Farklı prefix ve URL/eklenti tam migration, pilot |
| CM-024 | Pinned build, sign, verify, stage, offline code-only switch/smoke/rollback | GitHub release dağıtım servisi, migration journal, kesintide DB/data rollback |
| CM-025 | Health, worker heartbeat, debug opt-in, sınırlı secret-free export | Geniş yetki/güvenlik, rate freshness, alarm ve performans kabulü |

Test: `python3 scripts/ci/check-portable-backup.py`, `python3 scripts/ci/check-platform-operations.py` (lokal fixture); yeni PHP sözleşmeleri ve gerçek MariaDB isolated restore CI; tam Docker matrix ve PHPStan/Lint son commit ile doğrulanır. Bu aşama **üretime hazır** beyanı değildir. 
