# Commerce_Module — yerel geliştirme kılavuzu

Bu kılavuz, Windows + WSL2 Debian + Docker Desktop üzerinde boş bir çalışma kopyasından ilk kuruluma ve günlük kod geliştirmeye kadar izlenecek adımları tanımlar. Linux üzerinde uygun Docker Engine ve Compose v2 ile aynı proje komutları kullanılabilir; Windows/WSL adımları atlanır.

Bu ortam **yalnızca yerel geliştirme ve test içindir**. Üretim dağıtımı, bağımsız güncelleme sistemi, tüm platform uyumluluğu ve kapsamlı güvenlik denetimi ayrı görevlerdir.

## İçindekiler

1. [Projenin kapsamı ve mimarisi](#1-projenin-kapsamı-ve-mimarisi)
2. [Windows ve WSL2 hazırlığı](#2-windows-ve-wsl2-hazırlığı)
3. [Private Git deposuna erişim](#3-private-git-deposuna-erişim)
4. [Ana geliştirme ortamını kurma](#4-ana-geliştirme-ortamını-kurma)
5. [Ortam değişkenleri ve dosyalar](#5-ortam-değişkenleri-ve-dosyalar)
6. [Docker servisleri ve kurulum](#6-docker-servisleri-ve-kurulum)
7. [İlk uygulama kabul testi](#7-ilk-uygulama-kabul-testi)
8. [Günlük geliştirme ve bakım](#8-günlük-geliştirme-ve-bakım)

Ek kılavuzlar:
- [Pull Request için bağımsız test ortamı](PR_TEST_GUIDE.md)
- [Sorun giderme](TROUBLESHOOTING.md)
- [Teknik yerel kurulum referansı](LOCAL_DEVELOPMENT.md)
- [Git akışı](DEVELOPMENT.md)
- [Güvenlik](SECURITY.md)

## 1. Projenin kapsamı ve mimarisi

Commerce_Module, OpenCart 4.1.0.4 kaynak tabanından bağımsız geliştirilir. Kendi depo, sürüm ve değişiklik geçmişine sahiptir. Harici güvenlik/düzeltme yamaları seçilerek incelenir; upstream deposuyla otomatik senkronizasyon yapılmaz. Lisans ve kaynak bildirimleri korunur. Orijinal uygulama güncelleyicisini çalıştırmayın. Bkz. [sürüm ve yama politikası](RELEASE_AND_PATCH_POLICY.md).

### Teknoloji bileşenleri

| Bileşen | Görev |
|---|---|
| Git / GitHub | Kaynak geçmişi, branch, issue ve PR |
| WSL2 Debian | Linux geliştirme terminali ve kaynak dosyaları |
| Docker Desktop / Compose v2 | Yerel servislerin yönetilmesi |
| PHP 8.3 / Apache | Uygulama ve HTTP sunucusu |
| MariaDB 10.11 | Kalıcı uygulama verileri |
| Twig | Görünüm şablonları |
| VS Code | Kaynak kod düzenleme (isteğe bağlı WSL uzaktan çalışma) |

PHP ve MariaDB imajları belirtilen sürüm ailesindedir; çekilen gerçek yama sürümü zamanla değişebilir. İlk kurulum için XAMPP, Windows PHP, Apache veya ayrı bir MariaDB kurmak gerekmez.

```text
Windows tarayıcı / VS Code
         |
WSL2 Debian çalışma kopyası (~/projects altında)
         |
         +---- upload/ ---- bind mount ---- web (Apache + PHP)
         |                                     |
         |                                Compose dahili ağı
         |                                     |
         +---- .env ---------------------- db (MariaDB)
                                               |
                                          db_data volume
```

Ana uygulama kodu `upload/` altındadır; Apache web root olarak yalnızca bu dizini yayınlar. Bind mount sayesinde kaynak değişiklikleri container içinde görünür. MariaDB verileri host kaynak klasörü yerine named volume'da saklanır. Tarayıcı host'ta `localhost:8085` ile web servisine bağlanır; veritabanının host'a yayınlanan portu yoktur. PHP container'ı MariaDB'yi Compose ağında `db:3306` ile bulur.

### Kaynak yapısı

```text
Commerce_Module/
  AGENTS.md
  README.md
  docker-compose.yml
  .env.example
  .env                     # Yerel, Git'e eklenmez
  docker/dev/
    Dockerfile
    site.conf
    development.ini
  scripts/dev/
    prepare.sh
    check.sh
  docs/commerce/
  upload/
    admin/                 # Yönetim: controller/model/view/language
    catalog/               # Mağaza: controller/model/view/language
    extension/             # Eklentiler
    install/               # Kurulum
    system/                # Framework ve storage
    image/
    config.php             # Yerel, Git'e eklenmez
    admin/config.php       # Yerel, Git'e eklenmez
    install.lock           # Yerel Apache kurulum erişim kilidi
```

Daha ayrıntılı mimari: [ARCHITECTURE.md](ARCHITECTURE.md). Kod düzenlemeden önce [AGENTS.md](../../AGENTS.md) okunur.

## 2. Windows ve WSL2 hazırlığı

Gereksinimler: Windows üzerinde WSL2, Debian dağıtımı, Docker Desktop (WSL2 backend, Linux containers), Git ve tercihen VS Code. WSL2 veya Docker kurulu değilse resmi kurulum belgeleri takip edilir:
- [Microsoft WSL kurulum](https://learn.microsoft.com/windows/wsl/install)
- [Docker Desktop WSL2 backend](https://docs.docker.com/desktop/features/wsl/)

### Windows PowerShell

```powershell
wsl -l -v
```

Dağıtım adı kurulumdan kuruluma değişir. Örneğin Debian-Dev kullanılıyorsa:

```powershell
wsl -d Debian-Dev
```

Docker Desktop'u başlatın. Settings > Resources > WSL Integration bölümünde kullandığınız Debian dağıtımının etkinleştirildiğini kontrol edin. Docker Engine'i aynı dağıtımda ikinci kez kurmaya veya ikinci bir daemon başlatmaya gerek yoktur.

### Debian terminali

```bash
whoami
id
git --version
docker version
docker compose version
docker info
```

- Komutları normal Linux kullanıcı hesabından çalıştırın; `prepare.sh` UID/GID 0 ile çalışmaz.
- `docker version` istemci ve sunucu bilgilerini göstermelidir.
- Docker Desktop Linux engine'e bağlanılmalıdır. Docker ve Compose komutları doğru çalışmadan proje kurulumuna geçmeyin.
- Bu kılavuzda WSL terminali için Bash kullanılır. MINGW64/Git Bash Windows terminalidir; WSL ile aynı dosya izinlerine sahip değildir.

Kaynak kodu `~/projects` gibi Linux dosya sistemi üzerinde tutun. Windows diskini `/mnt/c` veya `/mnt/d` üzerinden kullanmak mümkün olsa da bind mount performansı, dosya izinleri ve değişiklik olayları farklı olabilir. Bkz. [Docker WSL2 iyi uygulamalar](https://docs.docker.com/desktop/features/wsl/best-practices/).

## 3. Private Git deposuna erişim

Repo: https://github.com/TeomanBas/Commerce_Module. Repo erişimi için yetkili GitHub hesabı kullanılır. WSL ve Windows SSH yapılandırmaları ayrı olabilir.

### SSH doğrulaması

```bash
ssh -T git@github.com
```

İlk bağlantıda sunucu parmak izini GitHub'un resmi kaydıyla karşılaştırın. Başarılı kimlik doğrulama mesajı shell erişimi sunulmadığını belirtir; komutun çıkış kodu 1 olabilir. Bu durumda GitHub istemci kimliği doğrulanmış olabilir. Bkz. [GitHub SSH bağlantı testi](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/testing-your-ssh-connection).

WSL'de kullanılabilir bir anahtar yoksa örnek olarak ayrı bir geliştirme anahtarı oluşturabilirsiniz. Önce mevcut anahtar dosyalarının üzerine yazılmayacağını kontrol edin:

```bash
mkdir -p ~/.ssh
chmod 700 ~/.ssh
ls -la ~/.ssh
# Aşağıdaki hedef henüz mevcut değilse:
ssh-keygen -t ed25519 -C "commerce-module-wsl" -f "$HOME/.ssh/id_ed25519_commerce"
eval "$(ssh-agent -s)"
ssh-add "$HOME/.ssh/id_ed25519_commerce"
cat "$HOME/.ssh/id_ed25519_commerce.pub"
```

Anahtar için güçlü bir passphrase belirleyin. Yalnızca `.pub` uzantılı açık anahtar içeriğini GitHub hesabındaki Settings > SSH and GPG keys > New SSH key bölümüne ekleyin. Özel anahtar dosyasını veya passphrase'i paylaşmayın. ssh-agent yeni oturumda tekrar başlatılabilir; gerekli olduğunda anahtarı yeniden ekleyin. Aynı terminalde `ssh -T git@github.com` ile kimliği doğrulayın. [GitHub SSH anahtarı oluşturma ve ekleme](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/generating-a-new-ssh-key-and-adding-it-to-the-ssh-agent).

HTTPS ile klonlama da mümkündür; GitHub oturum doğrulaması için uygun güvenli kimlik bilgisi yöneticisi kullanın. PAT veya parolayı clone URL'sine ya da komut geçmişine yazmayın.

### Windows'ta zaten güncel klon varsa

Yeniden indirme yerine, Windows Git Bash'te geçerli develop dalını güncelleyin:

```bash
git status
git switch develop
git pull --ff-only origin develop
```

Sonrasında Debian'da örnek Windows kaynak yolu yerine kendi gerçek yolunuzu kullanarak yerel kopyayı klonlayabilirsiniz. Bu işlem mevcut çalışma klasörünü silmez:

```bash
mkdir -p ~/projects
cd ~/projects
git clone --no-hardlinks --branch develop /mnt/d/projects/Commerce_Module Commerce_Module
cd Commerce_Module
git remote set-url origin git@github.com:TeomanBas/Commerce_Module.git
git status
```

Yerel klon Windows GitHub kimlik bilgilerini WSL'ye otomatik aktarmamaktadır; sonraki fetch/push için WSL kimlik doğrulaması gerekir. Bu yöntemde örnek yolu ve hedef dizinin boş olup olmadığını önceden kontrol edin.

## 4. Ana geliştirme ortamını kurma

Kaynak henüz indirilmemişse Debian terminalinde:

```bash
mkdir -p ~/projects
cd ~/projects
git clone --branch develop git@github.com:TeomanBas/Commerce_Module.git Commerce_Module
cd Commerce_Module
git status
git remote -v
git branch --show-current
git log -1 --oneline
```

Var olan klonda yeniden git clone çalıştırmayın; onun yerine çalışma ağacını kontrol edip güncelleyin.

```bash
git status
git switch develop
git pull --ff-only origin develop
```

Yerelde kaydedilmemiş değişiklik varsa durun ve ilgili işi ayrı branch/commit ile inceleyin. `git reset --hard`, `git clean -fdx` veya zorla checkout ile yerel çalışmayı silmeyin.

VS Code WSL uzantısı kuruluysa depo kökünde `code .` ile açabilirsiniz. Açılan terminalin Linux ortamında olduğunu ve doğru klasörü kullandığını doğrulayın.

## 5. Ortam değişkenleri ve dosyalar

Depo kökünde:

```bash
bash scripts/dev/prepare.sh
```

Bu betik eksik `.env`, `upload/config.php` ve `upload/admin/config.php` dosyalarını oluşturur. İki ayrı rastgele veritabanı parolası üretir, mevcut dosyaların üzerine yazmaz. Template config dosyaları boş olabilir; kurulum onları doldurur.

### Varsayılan geliştirme .env bilgileri

| Değişken | Beklenen varsayılan | Açıklama |
|---|---|---|
| COMPOSE_PROJECT_NAME | commerce_module_dev | Container, ağ ve volume kapsamı |
| DEV_HTTP_PORT | 8085 | Host üzerinden web erişim portu |
| DEV_UID | yerel id -u | Apache worker ile kaynak sahibi uyumu |
| DEV_GID | yerel id -g | Apache worker grup uyumu |
| DB_DATABASE | commerce_module | Uygulama veritabanı |
| DB_USERNAME | commerce | Uygulama DB hesabı |
| DB_PASSWORD | rastgele | Uygulama hesabının DB parolası |
| DB_ROOT_PASSWORD | farklı rastgele | DB yönetim hesabının parolası |

Gerçek `.env` dosyası Git tarafından takip edilmez. `.env.example` yalnızca şablondur, gerçek parolalar içermez. Aynı klasörde Git branch değişimi yapıldığında gerçek `.env` ve config dosyaları yerinde kalır. Ayrı bir klonda prepare.sh yeni yerel yapılandırma oluşturur.

Varsayılanları görmek için sadece sır olmayan alanları yazdırın:

```bash
grep -E '^(COMPOSE_PROJECT_NAME|DEV_HTTP_PORT|DEV_UID|DEV_GID|DB_DATABASE|DB_USERNAME)=' .env
git check-ignore .env upload/config.php upload/admin/config.php upload/install.lock
```

Gerçek DB parolasını almak gerekirse terminalde yalnızca yerel olarak `grep '^DB_PASSWORD=' .env` çalıştırılabilir. Çıktıyı mesaj, ekran görüntüsü, PR, log veya Git'e aktarmayın. `docker compose config` interpolasyonla sırları gösterebilir; biçim kontrolü için `docker compose config -q` tercih edilir.

Aynı Compose projesine ait önceki veritabanı volume'u varsa prepare.sh veya `.env` değişikliği, mevcut DB hesabının parolasını otomatik değiştirmez. Yeni temiz test için ayrı proje adı, port ve çalışma klasörü kullanın.

## 6. Docker servisleri ve kurulum

```bash
docker compose config -q
docker compose build --pull
docker compose up --pull always -d
docker compose ps
bash scripts/dev/check.sh
```

İmaj indirme ve PHP eklentilerinin derlenmesi ilk çalıştırmada zaman alabilir.

| Servis | Beklenen durum |
|---|---|
| web | Running / Up; yerel HTTP 8085 |
| db | Running / healthy; dahili 3306 |

`check.sh` PHP sürümünü, Apache configtest, gerekli PHP uzantılarını, DB healthcheck, worker yazma izinlerini, giriş noktalarının PHP lint'ini ve Composer autoload'u kontrol eder. Bu kontrol geçse bile tarayıcı kurulumu ve kullanıcı akışlarının ayrıca test edilmesi gerekir.

### İlk kurulum

Host tarayıcısında http://localhost:8085/ açılır. Web root config boş ise kurulum sihirbazı açılmalıdır.

| Alan | Değer (varsayılan geliştirme yapılandırması) |
|---|---|
| DB Driver | MySQLi |
| Hostname | db |
| Username | commerce |
| Password | .env içindeki DB_PASSWORD |
| Database | commerce_module |
| Port | 3306 |
| Prefix | oc_ |

Kullandığınız .env farklıysa ilgili değerleri uyarlayın. **localhost, web PHP container'ının kendisidir; MariaDB ayrı db servisindedir.** DB bağlantısı için root değil, uygulama DB hesabı kullanılır.

CM-002A / PR #6 develop'a birleştirildi. Güncel develop ile Docker kurulumunda host, kullanıcı ve database ortamdan önceden doldurulur; parola elle girilir. Eski CM-002 kaynak kopyasında eski localhost/root varsayılanları görünürse ilgili alanları elle düzeltin veya geliştirmenin dahil olduğu güncel develop'a geçin. Bkz. [PR test kılavuzu](PR_TEST_GUIDE.md). Docker dışında host localhost, kullanıcı ve database boş varsayılanı uygulanmıştır; gerçek Docker dışı çalışma ayrıca doğrulanacaktır.

Yönetici hesabı için bağımsız bir kullanıcı adı, güçlü test parolası ve gerçek kişisel veri içermeyen test e-postası (ör. admin@example.test) belirleyin. MariaDB root, MariaDB uygulama hesabı ve web yönetici hesabı farklı kimliklerdir.

### Kurulum tamamlandıktan sonra

Kurulumun son sayfasının tamamlandığından emin olun. Yerel kaynak `upload/install/` dizinini silmeyin; Apache kilidi kullanın:

```bash
touch upload/install.lock
curl -I http://localhost:8085/install/
curl -I http://localhost:8085/system/storage/
```

Beklenen kodlar 403'tür. Bu koruma hazır Docker Apache yapılandırmasında geçerlidir; normal bir hosting/üretim sunucusunda aynı davranış otomatik değildir. Yönetim güvenlik penceresinde install silme, storage taşıma ve admin dizini yeniden adlandırma işlemlerini bu bind mount çalışma kopyasında yapmayın. Kaynak dosyaları değiştirebilir veya silebilirler. Orijinal OpenCart updater'ı çalıştırmayın.

- Mağaza: http://localhost:8085/
- Yönetim paneli: http://localhost:8085/admin/

Farklı HTTP portu kullanıyorsanız adresleri o porta uyarlayın. Kurulumdan sonra port veya host değiştirildiğinde config dosyalarındaki HTTP_SERVER/HTTP_CATALOG değerlerinin de değerlendirilmesi gerekir.

## 7. İlk uygulama kabul testi

- [ ] docker compose config -q ve build başarılı.
- [ ] docker compose ps: web Up, db healthy.
- [ ] bash scripts/dev/check.sh başarılı.
- [ ] Temiz veritabanında kurulum tamamlandı, DB bağlantısı uygulama hesabıyla yapıldı.
- [ ] Mağaza ana sayfası açılıyor.
- [ ] Yönetim giriş ve dashboard açılıyor.
- [ ] Kurulum kilidi sonrası /install/ ve /system/storage/ HTTP 403.
- [ ] docker compose port web 80 çıktısı sadece 127.0.0.1'i gösteriyor; db 3306 host'a yayınlanmıyor.
- [ ] down/up sonrasında test verisi ve tamamlanmış kurulum korunuyor.
- [ ] git status yalnızca amaçlanan kaynak değişikliklerini gösteriyor.

Gerçek test sonuçlarını işaretleyin ve issue/PR'a kullanılan branch/commit, PHP ve MariaDB sürümüyle kaydedin. Yalnızca gözlemlediğiniz sonucu başarılı olarak raporlayın.

## 8. Günlük geliştirme ve bakım

### Çalışan ortamda

```bash
git status
docker compose ps
docker compose logs --tail=100 web db
docker compose exec -T web php -v
docker compose exec -T db mariadb --version
bash scripts/dev/check.sh
```

PHP, Twig, CSS ve dil dosyalarında düzenlemeler bind mount üzerinden görünür; cache veya derleme davranışı ilgili bileşene bağlıdır. Dockerfile değiştiğinde build, Compose ortamı değiştiğinde container yeniden oluşturma gerekir.

### Durdurma ve tekrar başlatma

```bash
docker compose down
docker compose up -d
```

Normal down, db_data named volume'u kaldırmaz ve kaynak/config dosyalarını silmez. Tekrar açıldığında mevcut kurulum korunur. `docker compose down -v` kapsamındaki volume'ları siler; veri kaybı doğurabilir. Genel docker system prune veya volume temizliği geliştirme rutini değildir.

### Yeni görev

Bir issue oluşturun, develop dalının güncel olduğundan emin olun, görev dalını açıp değişiklik ve testleri hazırlayın. PR için ayrı bir çalışma klasöründe temiz test yöntemi tercih edilir. Ayrıntılar: [PR_TEST_GUIDE.md](PR_TEST_GUIDE.md).

Geliştirme ortamı veya Docker kimlik doğrulaması çalışmazsa [TROUBLESHOOTING.md](TROUBLESHOOTING.md) kılavuzuna geçin.
