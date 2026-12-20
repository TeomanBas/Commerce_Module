# Yerel geliştirme ve test — sorun giderme

Aşağıdaki adımlar, yerel geliştirme ortamına yöneliktir. Genel üretim, yedekleme veya güvenlik denetimi talimatı değildir. Hata kaynağını ayırmadan kaynak dosyalarını, Git geçmişini, Docker kimlik bilgilerini veya veritabanı volume'unu silmeyin.

## 1. Hangi katmanda sorun var?

| Belirti | İlk incelenecek katman |
|---|---|
| docker version Server bilgisi yok | Docker Desktop/WSL bağlantısı |
| error getting credentials / Exec format error | WSL Windows interop veya credential helper |
| load metadata, timeout, rate limit | Registry, ağ veya kimlik doğrulama |
| Port is already allocated | Host HTTP portu / Compose projesi |
| db unhealthy | MariaDB başlatma / mevcut volume |
| root@localhost, No such file or directory | Yanlış DB bağlantı host/kullanıcı |
| Access denied for user | DB parola, kullanıcı, yetki veya eski volume |
| config.php not writable | Linux dosya sahipliği/UID/GID |
| Mağaza açılıyor ancak kurulum tekrar geliyor | Boş/yanlış config, bağlı kaynak klasörü |
| Table 'commerce_module.cm_store' doesn't exist (1146) | Eski config ile boş veya farklı DB/prefix |
| Kurulum sayfası 403 | install.lock dosyası veya Apache erişim kuralları |

Herhangi bir hasar verici işlem yapmadan önce doğru klasörü ve Compose proje adını doğrulayın:

```bash
pwd
git status
git branch --show-current
grep -E '^(COMPOSE_PROJECT_NAME|DEV_HTTP_PORT|DB_DATABASE|DB_USERNAME)=' .env
docker compose ps
```

Loglarda sır veya kullanıcı verileri bulunabilir. Hata paylaşmadan önce ilgili satırları inceleyin, hassas bilgileri ayıklayın.

## 2. Docker Desktop çalışmıyor veya WSL tarafından görünmüyor

Windows PowerShell:

```powershell
wsl -l -v
wsl --version
```

Docker Desktop açık, WSL2 backend ve Linux containers etkin olmalıdır. Kullandığınız Debian dağıtımı için WSL Integration ayarını doğrulayın. Debian'da:

```bash
docker version
docker compose version
docker info
```

Sunucu bilgileri yoksa uygulama kaynak dosyalarını değiştirmeyin. Docker Desktop entegrasyonunu ve bağlantısını düzeltin. Sadece Windows'ta Docker Engine kuruldu diye Linux içinde ayrı bir Engine kurulması gerekmez.

## 3. WSLInterop ve Docker credential helper

Gözlenen hata:

```text
failed to solve: error getting credentials
fork/exec /usr/bin/docker-credential-desktop.exe: exec format error
```

Bu hata imaj metadata alma/kimlik doğrulama aşamasında oluşur. PHP uygulaması henüz çalışmadığından önce platform/kimlik katmanı incelenir.

Debian terminalinde:

```bash
ls -l /usr/bin/docker-credential-desktop.exe
/mnt/c/Windows/System32/cmd.exe /c ver
ls /proc/sys/fs/binfmt_misc/
```

`file` komutu kuruluysa ek teşhis için `file -L /usr/bin/docker-credential-desktop.exe` kullanılabilir; eksik olması tek başına credential hatasının nedeni değildir.

Windows cmd.exe de çalışmıyor ve WSLInterop kaydı yoksa Windows uygulaması çalıştırma entegrasyonu eksik/bozuk olabilir.

### Kalıcı çözüm için ilk kontroller

`/etc/wsl.conf` içindeki interop ayarını inceleyin. Ortam politikası Windows interop'u özellikle kapatıyorsa yetkili onay almadan açmayın.

```ini
[interop]
enabled=true
appendWindowsPath=true
```

Mevcut ayarları koruyun, ikinci interop bölümü eklemeyin. Gereken düzenlemeden önce ayar dosyasının yedeğini alın. Açık işlemleri kaydedip Windows PowerShell'den doğru dağıtımı durdurup yeniden başlatın:

```powershell
wsl --terminate Debian-Dev
wsl -d Debian-Dev
```

Bu örnek dağıtım adını kendi distribüsyon adınıza uyarlayın; terminate o dağıtımdaki çalışan işlemleri durdurur. Ardından cmd.exe testini tekrarlayın.

Sorun sürerse WSL sürümü, diğer çalışan dağıtımlar, systemd ve binfmt yapılandırması ayrıca incelenmelidir. Tüm WSL dağıtımlarını kapatan wsl --shutdown komutu diğer servisleri de durdurabilir; açık işler kaydedilip etkisi anlaşıldığında kullanılır. Kalıcı onarım doğrulanmadan sistem servislerini maskeleme veya rastgele binfmt kaydı ekleme işlemleri uygulanmaz.

Referans: [Microsoft WSL yapılandırma ve interop ayarları](https://learn.microsoft.com/windows/wsl/wsl-config).

### Yalnızca public imajlarla geçici çözüm

Yerel testte kullanılan PHP ve MariaDB imajları public olduğu için WSL credential sorunu onarılana kadar mevcut Docker kimlik bilgilerini değiştirmeden, **ayrı bir geçici CLI yapılandırması** kullanılabilir.

Yeni bir WSL terminali açıp:

```bash
export DOCKER_CONFIG="$(mktemp -d)"
printf '%s\n' '{"auths":{}}' > "$DOCKER_CONFIG/config.json"
docker version
docker compose version
```

Server veya Compose plugin bu yapılandırmayla görünmezse durun; varsayılan context/plugin erişimini inceleyin. Her ikisi çalışıyorsa doğru proje klasöründe:

```bash
docker compose build --pull
docker compose up --pull always -d
docker compose ps
bash scripts/dev/check.sh
```

Bu oturumda docker login çalıştırmayın; anonim registry limitleri uygulanabilir. Private registry erişiminde uygun credential helper yapılandırması gereklidir. Mevcut Docker config.json, kayıtlı credential ve Git SSH kimliği değiştirilmez. Geçici CLI yapılandırması aynı terminaldeki Docker komutlarını etkiler; terminali kapatınca ortam değişkeni kaybolur. Eski DOCKER_CONFIG yolu önceden ayarlanmışsa eski ortamla yeni oturumu karıştırmayın.

Geçici yöntem, gerçek WSLInterop onarımının yerine geçmez. Bkz. [Docker CLI config ve DOCKER_CONFIG](https://docs.docker.com/reference/cli/docker/) ve [credential store](https://docs.docker.com/reference/cli/docker/login/).

## 4. GitHub private repo: Permission denied

```bash
git remote -v
ssh -T git@github.com
git ls-remote origin HEAD
```

SSH parmak izini resmi GitHub kaydıyla karşılaştırın. Yetkili hesabın depoya erişimi olmalıdır. Windows'ta çalışan Git SSH anahtarı WSL'ye otomatik taşınmaz. WSL'de uygun SSH anahtarı/agent oluşturulabilir veya [PR test kılavuzundaki](PR_TEST_GUIDE.md) yerel klon yönteminden yararlanılabilir. Özel anahtar, GitHub token veya parolayı terminal loglarına eklemeyin. Git push için kimlik doğrulama gerekir; public Docker imajı indirmek farklı bir işlemdir.

## 5. Host portu veya Compose ortamı çakışması

Gözlenen belirtiler: port is already allocated, başka mağazanın açılması, iki klasörde aynı container'ların görünmesi.

```bash
grep -E '^(COMPOSE_PROJECT_NAME|DEV_HTTP_PORT)=' .env
printenv COMPOSE_PROJECT_NAME DEV_HTTP_PORT
docker compose ls
docker compose ps
```

Shell değişkenleri .env'nin üstüne geçebilir. Eski geçici değerleri kaldırmak için (bu değerlerin artık gerekmeyeceği doğrulandıysa):

```bash
unset COMPOSE_PROJECT_NAME DEV_HTTP_PORT
```

Ana ve test ortamlarının proje adlarını ve portlarını farklı seçin. Daha önce çalıştırılmış Compose projesinin adını değiştirmek yeni, ayrı container/volume oluşturur; eski volume'u taşımaz. Eski proje adını ve orijinal config'leri koruyun. Yeni üretilecek config HTTP portunu kurulum URL'sinden alır; kurulmuş sistemin HTTP_SERVER/HTTP_CATALOG değerleri port değişiminde gözden geçirilmelidir. Genel container/volume silme komutları kullanmayın.

## 6. DB bağlantı hataları

### root@localhost / No such file or directory

Örnek hata:

```text
Error: Could not make a database link using root@localhost!
Message: No such file or directory
```

PHP web container içindedir. localhost aynı container'ı ifade eder ve yerel MySQL socket aramasına neden olabilir. Compose DB servisinin adı db'dir; MySQLi host=db, port=3306 kullanılmalıdır.

Kurulum alanları:
- Username: .env DB_USERNAME (varsayılan commerce)
- Password: .env DB_PASSWORD
- Database: .env DB_DATABASE (varsayılan commerce_module)
- Root parola ve DB root kullanıcı adı uygulama hesabı değildir.

### Access denied / database not found

```bash
docker compose ps
docker compose logs --tail=100 db
```

DB servisi healthy olmalıdır. Mevcut volume ilk MariaDB init sırasında oluşturulan veritabanı/hesap bilgilerini saklar. .env içindeki MARIADB_* değerlerinin değişmesi mevcut hesapları otomatik yeniden oluşturmaz. Bkz. [MariaDB imaj ortam değişkenleri](https://mariadb.com/docs/server/server-management/automated-mariadb-deployment-and-administration/docker-and-mariadb/mariadb-server-docker-official-image-environment-variables).

Temiz test amaçlanıyorsa önce mevcut projenin ismini ve verilerini koruyup ayrı bir Compose proje adı ile kurulum yapın. Var olan veritabanına bağlanmak istiyorsanız orijinal .env ve config değerlerini doğrulayın. Parolayı komut argümanına yazmak yerine DB istemcisinin -p parola istemini kullanın. Sırları paylaşmayın.

### Mevcut kurulumda root DB hesabıyla kurulmuşsa

Bu bölüm **web yönetici hesabını değiştirmek için değildir.** MariaDB root hesabı ile uygulama bağlantısının sınırlı DB hesabına geçirilmesini anlatır. Web yönetici kullanıcı adı/parolası bağımsızdır.

Varsayılan adlarla mevcut DB'de uygulama hesabına erişimi doğrulayın:

```bash
docker compose exec db mariadb -u commerce -p commerce_module
```

Parola sorulduğunda .env DB_PASSWORD girilir. SQL istemcisinde:

```sql
SELECT CURRENT_USER(), DATABASE();
SHOW TABLES;
EXIT;
```

Mevcut kurulum başka bir DB adı veya kullanıcı kullanıyorsa komutu uyarlayın. Tablolar görünmüyorsa yapılandırmayı değiştirmeyin; DB yetkilerini ve hedef veritabanını inceleyin. Bu değişiklik mevcut tablo veya veriyi silmemelidir.

Yalnızca sır olmayan config sabitlerini kontrol edin:

```bash
grep -E 'DB_(HOSTNAME|USERNAME|DATABASE|PORT)' upload/config.php upload/admin/config.php
```

Her iki yapılandırmanın korumalı, repo dışında yedeğini alın:

```bash
BACKUP_DIR="$(mktemp -d "$HOME/commerce-config-backup.XXXXXX")"
cp -p upload/config.php "$BACKUP_DIR/catalog-config.php"
cp -p upload/admin/config.php "$BACKUP_DIR/admin-config.php"
chmod 600 "$BACKUP_DIR/catalog-config.php" "$BACKUP_DIR/admin-config.php"
printf 'Local backup: %s\n' "$BACKUP_DIR"
```

Her iki config dosyasını yerel bir editörde açın:

```bash
nano upload/config.php
nano upload/admin/config.php
```

DB_USERNAME değerini .env DB_USERNAME ve DB_PASSWORD değerini .env DB_PASSWORD ile eşleştirin. DB_HOSTNAME=db, DB_DATABASE ve DB_PORT=3306 doğru kalmalıdır. Sadece gerçekten değişmesi gereken sabitleri değiştirin. Parolaları terminal komut argümanı, Git, ekran görüntüsü veya PR'a eklemeyin.

```bash
docker compose exec -T web php -l /var/www/html/config.php
docker compose exec -T web php -l /var/www/html/admin/config.php
```

Mağaza ve yönetim paneli oturumunu tekrar doğrulayın. Hata varsa durun ve korumalı yedek üzerinden geri dönüşü değerlendirin. Root yönetim hesabını silmeniz gerekmez; normal uygulama bağlantısı artık bu hesabı kullanmamalıdır.

### Eski config ve boş veritabanı (1146)

DB volume'u silinip yeniden oluşturulduğunda bind mount içindeki config.php dosyaları kalır; uygulama kurulu sanılıp eksik tablo hatası verebilir. Önce DB tablosu/prefix durumunu inceleyin:

```bash
docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" "$MARIADB_DATABASE" -e "SHOW TABLES;"'
ls -l upload/config.php upload/admin/config.php
```

Veri korunacaksa doğru volume ve prefix'i bulun; temiz kurulum ya da reset çalıştırmayın. Yalnızca mevcut test verisinin silinmesine karar verildiğinde [yerel reset talimatını](LOCAL_DEVELOPMENT.md#temiz-kurulum-için-geliştirme-ortamını-sıfırlama) kullanın.

## 7. Kurulum dosyaları ve yazma izinleri

```bash
id
grep -E '^(DEV_UID|DEV_GID)=' .env
ls -ld upload/config.php upload/admin/config.php upload/image/cache
bash scripts/dev/check.sh
```

prepare.sh dosyaları mevcut değilse oluşturur. Dockerfile'ın Apache worker UID/GID değerleri yerel kullanıcıya göre ayarlanır. Compose build argümanları değiştiğinde yeniden build gerekir. Linux dosya sistemi altında normal kullanıcı hesabı ile çalışın.

Config içeriği veri bağlantı parolası içerdiği için `chmod 777` veya tüm kaynak dizinine recursive geniş izin vermeyin. Kullanıcı/grup eşleşmesi ve sadece gereken dosya/dizinlerin yazılabilirliği kontrol edilir. Config eksik veya eskiyse kaynağını doğrulayın; canlı veya veri tutan kurulumda dosyaları boşaltıp yeniden install çalıştırmayın.

## 8. Kurulum URL'si 403 ve mevcut kurulum

Yerel Apache yapılandırması upload/install.lock dosyası varken /install/ erişimini 403 ile kapatır. Kurulum tamamlandıktan sonra bu **beklenen güvenlik davranışıdır**. Ayrıca /system/ doğrudan HTTP üzerinden engellenir.

Mevcut kurulumda installer'ı tekrar açmak için kilidi gelişi güzel silmeyin. Bunun yerine [izole test ortamı](PR_TEST_GUIDE.md) hazırlayın. İlk temiz kurulumda kilit dosyası olmamalı; kurulum bitince oluşturulur. Eski config dosyaları doluysa uygulamanın doğrudan mağazaya gitmesi beklenebilir.

## 9. Güncelleme ve cache

Git pull sadece takip edilen kaynak dosyalarını günceller. DB volume, .env ve mevcut config.php dosyaları bağımsızdır. Dockerfile değişmişse yeniden build, Compose environment değişmişse ilgili container'ın yeniden oluşturulması gerekir:

```bash
docker compose config -q
docker compose up -d --no-deps web
```

PHP/Twig/CSS değişiklikleri bind mount ile görünür ancak cache olabilir. Önce ilgili uygulama cache davranışını ve logları inceleyin; bütün storage dizinini silmeyin.

Orijinal OpenCart updater kullanılmaz. Bağımsız paket güncelleme sistemi ve üretim dağıtımı ileriki görevler kapsamındadır.

## 10. Destek/PR hata bildirimi

Teknik hata raporu: işletim ortamı, branch/commit, kullanılan komut, sır içermeyen hata metni, beklenen davranış, gözlenen davranış, tekrar üretme adımları. Ekran görüntülerinde DB parolaları, token, e-posta ve kişisel veri kapatılır. Hatanın platform, Docker, kaynak kod, DB veya uygulama katmanında olduğuna dair kanıt eklenir; yalnızca tahminleri kesin sonuç olarak yazmayın.
