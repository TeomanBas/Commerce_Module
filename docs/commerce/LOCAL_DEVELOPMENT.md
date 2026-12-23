# Yerel geliştirme ortamı (CM-002)

Bu yapı yalnızca yerel WSL2/Linux geliştirme ve test içindir. Üretim kurulumu değildir. PHP 8.3 (Apache) ve MariaDB 10.11 sürüm aileleri başlangıç adayıdır; temiz kurulumla doğrulanacaktır. İmajlar yeniden çekildiğinde ilgili ailedeki yama sürümü değişebilir. Çalışma sürümlerini test raporuna kaydedin; üretim imaj sabitlemesi ve bağımlılık denetimi ayrı yapılacaktır.

## Gereksinimler

- WSL2 / Debian veya Linux, normal kullanıcı hesabı, Git, Docker Engine ve Compose v2.
- Geliştirme deposunu Linux dosya sistemi içinde (ör. ~/projects) tutun; /mnt/c altında izin ve performans farklılıkları olabilir.
- Bundled Composer bağımlılıkları kullanılmaktadır; bu aşamada composer update çalıştırılmaz.

## İlk başlatma

Depo kökünde, temiz bir çalışma kopyasında:

```bash
docker version
docker compose version
bash scripts/dev/prepare.sh
docker compose config -q
docker compose build --pull
docker compose up --pull always -d
docker compose ps
bash scripts/dev/check.sh
```

prepare.sh yalnızca eksik .env ve iki config.php dosyasını oluşturur; içeriği olan dosyaları değiştirmez. PHP worker UID/GID değerleri yerel kullanıcı ile eşleşir. .env iki ayrı rastgele DB parolası içerir; paylaşılmaz ve Git'e eklenmez. Mevcut bir kurulum veya volume ile farklı .env değerlerini karıştırmayın. Eski örnek tools/Dockerfile bu Compose yapılandırması tarafından kullanılmaz.

## Tarayıcıdan kurulum

http://localhost:8085/ adresini açın. Port .env içindeki DEV_HTTP_PORT ile değiştirilebilir; kurulumdan sonra adresi değiştirirseniz oluşturulan HTTP_SERVER değerlerini de incelemek gerekir.

Kurulum sihirbazında DB host (db), kullanıcı ve database alanları Docker ortam değişkenlerinden önceden doldurulur. Parola boş ve düzenlenebilir kalır; yalnızca DB_PASSWORD değerini girin. Docker dışında host localhost, kullanıcı ve database boş gelir; bu alanlar kuruluma göre doldurulmalıdır. DB bilgileri:

| Alan | Değer |
|---|---|
| DB Driver | MySQLi |
| Hostname | db |
| Port | 3306 |
| Username | commerce |
| Password | .env dosyasında DB_PASSWORD |
| Database | commerce_module |
| Prefix | cm_ |

.env değerlerini değiştirdiyseniz tablodaki ilgili değerleri uyarlayın. Root kullanıcısını kullanmayın. DB_PASSWORD değerini yerel olarak `grep '^DB_PASSWORD=' .env` ile okuyabilirsiniz; çıktısını paylaşmayın. Yönetim hesabına kendi güçlü test parolanızı ve gerçek kişisel bilgi içermeyen test e-postasını girin (ör. admin@example.test).

Kurulumun son sayfası tamamlandıktan sonra, depo kökünde:

```bash
touch upload/install.lock
curl -I http://localhost:8085/install/
```

Beklenen HTTP kodu 403. Kilit, yerel Apache yapılandırmasında kurulum URL'lerini engeller; kaynak install klasörü silinmez. Mağaza: http://localhost:8085/ — yönetim: http://localhost:8085/admin/. Admin güvenlik penceresinde install klasörünü silme, storage taşıma ve admin klasörünü yeniden adlandırma işlemlerini bu geliştirme kopyasında yapmayın. Bind mount nedeniyle bunlar takip edilen kaynak dosyalarına dokunabilir. Orijinal uygulama güncelleyicisini de çalıştırmayın.

## Mevcut kurulumda DB hesabı

DB root hesabı uygulama bağlantısı için kullanılmamalıdır. İlk kurulumda root kullanılmışsa veritabanını sıfırlamayın. DB servisinin sağlıklı olduğunu ve .env içinde tanımlı uygulama kullanıcısının mevcut uygulama veritabanına bağlanabildiğini doğrulayın (ör. varsayılan değerlerle `docker compose exec db mariadb -u commerce -p commerce_module`, parola isteminde DB_PASSWORD, ardından `SELECT CURRENT_USER(), DATABASE();` ve `SHOW TABLES;`). Hesap erişimi doğrulanırsa yapılandırmaların yerel, korumalı yedeğini alın. `upload/config.php` ve `upload/admin/config.php` dosyalarındaki DB_USERNAME ve DB_PASSWORD değerlerini uygulama hesabına göre düzenleyin; host db, database ve port değerlerini koruyun. Mevcut veri tabanı farklı adla kurulmuşsa, uygulama hesabı o veritabanına yetkilendirilmeden config değiştirmeyin. Parolaları Git'e, komut satırı argümanlarına veya paylaşılan çıktılara eklemeyin. Mağazayı ve yönetim panelini tekrar doğrulayın. Uygulama yönetici hesabı DB kullanıcısından ayrıdır.

Yeni Compose environment değerlerinin web container'a aktarılması için `docker compose up -d --no-deps web` ile web servisini güncelleyin. DB volume'u korunur.

## Günlük çalışma ve durdurma

```bash
docker compose up -d
docker compose logs --tail=100 web db
bash scripts/dev/check.sh
docker compose down
```

PHP/Twig/CSS kaynak değişiklikleri bind mount üzerinden görünür. Uygulama cache davranışını ayrıca dikkate alın. DB verileri db_data named volume içinde kalır; down tek başına volume silmez. `docker compose down -v` DB verisini siler; yeni bir izole kurulum için açık karar ve gerekli yedek olmadan çalıştırmayın. Yeni deneme boyunca eski config dosyalarını veya install.lock dosyasını gelişigüzel kaldırmayın.

## Temiz kurulum için geliştirme ortamını sıfırlama

**Yalnızca gözden çıkarılabilir yerel test verisi için.** `reset.sh` veritabanı volume'unun tüm verisini kalıcı olarak siler; DB yedeği oluşturmaz. Gereken verileri önce yedekleyin.

```bash
bash scripts/dev/reset.sh
# Ekranda gösterilen RESET <proje-adı> ifadesini aynen yazın.
docker compose up -d --build
```

Betiğin çalışması için Python 3 ve Docker Compose v2 gerekir. Sadece yerel Unix soketini, `commerce_module_*` proje adını, beklenen bind mount ve loopback portunu, Compose volume etiketlerini ve mevcut container'ların çalışma klasörünü kabul eder. Başka proje/dizin veya uzak Docker endpoint'i saptanırsa işlem durur.

Yalnızca seçilen projenin container'ları/ağı durdurulur ve kendi `db_data` volume'u silinir. İki yerel config.php boşaltılır, `install.lock` kaldırılır; .env, Git dosyaları, medya ve storage korunur. Sonrasında web adresini açarak yeniden kurulum yapılabilir. Global Docker prune çalıştırılmaz. Config dosyaları boşken yeni volume henüz başlatılmadıysa temiz kurulum ekranı normaldir.

## Otomatik kur güncellemeleri

Compose içindeki `rates` servisi web'den bağımsız olarak her 15 dakikada güvenli CLI kontrolünü çalıştırır. Yeni kurulumda Para Birimleri ekranındaki kurlar başlangıçta manuel; bir otomatik kur türü seçince ve genel otomatik kur güncellemesi açık olduğunda zamanı gelince güncellenir. Üretim için ayrı scheduler gerekir; bkz. [Commerce core](COMMERCE_CORE.md).

```bash
docker compose logs --tail=50 rates
```

## Kabul testi

- [ ] Docker build, healthcheck, check.sh başarılı.
- [ ] Temiz veritabanında sihirbaz tamamlandı.
- [ ] Mağaza ana sayfası, yönetim login ve dashboard açıldı.
- [ ] DB portu host'a yayınlanmıyor; HTTP yalnızca loopback üzerinde.
- [ ] Kurulum URL'si kilit sonrası 403; /system/storage/ HTTP üzerinden erişilemiyor.
- [ ] down / up sonrasında mevcut test verisi korunuyor.
- [ ] git status yalnızca bilinçli kaynak değişikliklerini gösteriyor.

Bu sonuçlar gerçek ortamdan alındıktan sonra işaretlenir.
