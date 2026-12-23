# Bağımsız Pull Request test ortamı

Ana geliştirme ortamında çalışan kurulum ile incelenecek değişikliğin temiz kurulumunu ayırmak için her PR için ayrı yerel klon ve Docker Compose proje adı kullanılabilir. Yeni bir GitHub repo veya fork gerekmez. Ana kaynak depo aynıdır.

## 1. Branch, issue ve PR nedir?

| Kavram | Görev |
|---|---|
| main | İncelenmiş kararlı sürüm kaynakları |
| develop | Onaylanan aktif geliştirmeler |
| feature/*, fix/*, docs/* | Tek bir göreve ait değişiklik dalı |
| origin/branch | Uzak dalın yerel takip referansı |
| Issue | Teknik görev, kabul kriterleri, sonuç |
| Pull Request | Dalın develop ile karşılaştırılması, test ve birleştirme incelemesi |

Bir PR kabul edildiğinde ilgili commit'ler develop'a alınır. Bu işlem kendi başına yerel Git kopyasını, Docker container'ını, veritabanını veya web sitesini güncellemez. Kullanıcı/maintainer onayı olmadan otomatik merge veya üretim deploy yapılmaz.

Yerel dal ile çalışma klasörü aynı kavram değildir: aynı Git klonunda `git switch` takip edilen dosya içeriklerini değiştirir fakat Git dışı .env/config dosyaları ve Docker volume'larına dokunmaz. Bu yüzden ilk kurulum testleri için ayrı yerel klon daha kolaydır. Git worktree de ayrı çalışma ağacı sağlayan bir seçenektir, ancak bu kılavuz klon yöntemini tercih eder.

## 2. Ana ve test ortamını ayırma

| Ayar | Ana geliştirme | Örnek test |
|---|---|---|
| Yerel klasör | ~/projects/Commerce_Module | ~/projects/Commerce_Module_Test |
| Dal | develop | fix/cm-002a-installer-db-defaults |
| COMPOSE_PROJECT_NAME | commerce_module_dev | commerce_module_test_cm002a |
| DEV_HTTP_PORT | 8085 | 8086 |
| DB_DATABASE | commerce_module | commerce_module |
| DB_USERNAME | commerce | commerce |
| DB_PASSWORD | ayrı rastgele | ayrı rastgele |
| DB_ROOT_PASSWORD | ayrı rastgele | ayrı rastgele |
| DEV_UID / DEV_GID | yerel kullanıcı | aynı yerel kullanıcı |
| DB dahili host/port | db:3306 | db:3306 |
| DB named volume | commerce_module_dev_db_data | commerce_module_test_cm002a_db_data |

```text
Tek private GitHub deposu
   |                         |
   | develop                 | PR branch
   v                         v
Commerce_Module          Commerce_Module_Test
  .env                     .env
  upload/config.php        upload/config.php
  admin/config.php         admin/config.php
  web :8085                web :8086
        |                        |
    db (dahili ağ)           db (ayrı dahili ağ)
        |                        |
    dev_db_data              test_db_data
```

Docker proje adı container/ağ/volume isimlerini kapsamlandırır. Proje adı farklı olmadığı sürece klasörü farklı adla klonlamak **tek başına yeterli değildir**, çünkü prepare.sh her yeni .env'ye commerce_module_dev yazar. Compose proje adını önceden ayarlayın. Port da başka yerel servisle çakışmamalıdır. DB adları/DB kullanıcıları aynı olabilir; volume ve ağlar ayrıdır. Bkz. [Docker Compose proje adı](https://docs.docker.com/compose/how-tos/project-name/).

Her yeni temiz test için benzersiz proje adı kullanın (ör. görev numarası ve deneme numarası ekleyin). Daha önce kullanılmış bir proje adında volume kalmış olabilir; yeni .env parolası eski DB hesabını değiştirmez. Farklı testler aynı anda çalışacaksa farklı HTTP portları seçin.

## 3. PR dalını ayrı klasöre indirme

Önce PR'ın **base develop** ve doğru head dalı olduğunu GitHub'da doğrulayın. Örnek: [PR #6](https://github.com/TeomanBas/Commerce_Module/pull/6), CM-002A kurulum DB varsayılanları.

Debian terminalinde (SSH erişimi hazır olmalı; bkz. [ilk geliştirme kılavuzu](DEVELOPMENT_GUIDE.md)):

```bash
mkdir -p ~/projects
cd ~/projects
git clone --branch fix/cm-002a-installer-db-defaults --single-branch \
  git@github.com:TeomanBas/Commerce_Module.git Commerce_Module_Test
cd Commerce_Module_Test
git branch --show-current
git status
git log -1 --oneline
```

Beklenen dal fix/cm-002a-installer-db-defaults. Bu örnek dal birleştirildikten sonra uzak depodan silinmiş olabilir. Bu durumda geçmişteki değişikliği yeniden denemek için PR commit'ine uygun kontrollü checkout yapın veya yeni PR için gerçek head dalını kullanın; eski dalın var olduğunu varsaymayın.

Yalnızca test için klonlanan kopyada ana develop'a push yapmayın. Daha önce tek branch ile klonlanmış test klasörünü başka görev için gelişigüzel yeniden kullanmak yerine yeni bir klasör seçin. Varsa eski test kurulumu ve volume'u önce kaydedin; otomatik olarak silmeyin.

### GitHub SSH erişimi WSL'de yoksa

Öncelikle WSL için güvenli SSH erişimi yapılandırın. Alternatif olarak, Windows tarafında yetkili Git istemcisiyle PR dalını fetch edip **yerel branch** oluşturduktan sonra WSL'de iki yerel kopya arasında clone yapabilirsiniz. Git Bash'te kaynak deponun doğru klasöründe:

```bash
git fetch origin
git branch --list fix/cm-002a-installer-db-defaults
# Yalnızca yerel dal yoksa:
git branch --track fix/cm-002a-installer-db-defaults origin/fix/cm-002a-installer-db-defaults
```

Yerel dal önceden varsa head commit'ini origin dalıyla karşılaştırın; farklıysa zorla üstüne yazmayın. Sonra WSL'de (örnek kaynak yolunu gerçek yola uyarlayın):

```bash
cd ~/projects
git clone --no-hardlinks --single-branch --branch fix/cm-002a-installer-db-defaults \
  /mnt/d/projects/Commerce_Module Commerce_Module_Test
cd Commerce_Module_Test
git remote set-url origin git@github.com:TeomanBas/Commerce_Module.git
git log -1 --oneline
```

Yerel Windows klonundaki commit'i PR head commit'i ile karşılaştırın. Bu yöntem SSH özel anahtarını kopyalamaz ve kaynak Git deposunu değiştirmez.

## 4. İzole ortamı hazırlama

Test çalışma klasöründe:

```bash
pwd
git branch --show-current
bash scripts/dev/prepare.sh
nano .env
```

Yalnızca örnek olarak şu iki ayarı değiştirin; başka bir test aynı adı veya portu kullanıyorsa benzersiz değer seçin:

```dotenv
COMPOSE_PROJECT_NAME=commerce_module_test_cm002a
DEV_HTTP_PORT=8086
```

prepare.sh tarafından oluşturulan diğer ayarları ve iki rastgele parolayı koruyun. Ana ortamın .env veya config dosyalarını kopyalamayın. MariaDB hesapları volume ilk oluşturulduğunda hazırlanır.

Kontrol:

```bash
grep -E '^(COMPOSE_PROJECT_NAME|DEV_HTTP_PORT|DB_DATABASE|DB_USERNAME)=' .env
docker compose ls
docker volume ls --filter name=commerce_module_test_cm002a_db_data
```

Yeni, temiz kurulumda bu isimle DB volume henüz olmamalı. Volume zaten varsa mevcut veriyi incelemeksizin silmeyin; yeni bir proje ismi seçin.

Terminalde daha önce `export COMPOSE_PROJECT_NAME` veya `export DEV_HTTP_PORT` yapıldıysa bu değerler .env'deki ayarları ezebilir. Sır olmayan değerleri `printenv COMPOSE_PROJECT_NAME DEV_HTTP_PORT` ile kontrol edin; bu değişkenler bu oturumdaki eski bir geçici ayardan geliyorsa `unset COMPOSE_PROJECT_NAME DEV_HTTP_PORT` ile kaldırın. `-p` argümanı da proje ismini ezebileceği için testte tutarlı biçimde .env kullanın.

### Servisleri oluşturma (yerel deploy)

```bash
docker compose config -q
docker compose up -d --build
docker compose ps
bash scripts/dev/check.sh
```

İmajların tazelenmesi özellikle isteniyorsa `docker compose build --pull` ve ardından `docker compose up --pull always -d` çalıştırın. WSL kimlik yardımcı programı hatası varsa [sorun giderme kılavuzuna](TROUBLESHOOTING.md) bakın.

Tarayıcı:
- Ana ortam (çalışıyorsa): http://localhost:8085/
- Test ortamı: http://localhost:8086/

Port örnekte verilmiştir; kendi .env değeriniz farklıysa adresi ona göre değiştirin.

## 5. CM-002A örneği: varsayılan DB bilgilerini test etme

İlgili görev [#5](https://github.com/TeomanBas/Commerce_Module/issues/5), PR [#6](https://github.com/TeomanBas/Commerce_Module/pull/6). CM-002 kaynak tabanında web kurulum template'inde sabit localhost ve root değerleri vardı. CM-002A değişikliği develop'a birleştirildi. Docker web servisine yalnızca sır içermeyen üç kurulum ortam değişkeni verilir:

```text
.env içindeki DB_USERNAME ve DB_DATABASE
            |
docker-compose.yml (COMMERCE_INSTALL_DB_HOST=db,
                    COMMERCE_INSTALL_DB_USERNAME,
                    COMMERCE_INSTALL_DB_DATABASE)
            |
upload/install/controller/install/step_3.php
            |
upload/install/view/template/install/step_3.twig
            |
Tarayıcı: düzenlenebilir başlangıç değerleri
```

Parola HTML'e otomatik basılmaz; DB_PASSWORD yerel .env'den elle girilir. Root parolası web environment'a eklenmez. Docker dışında host localhost, kullanıcı ve database boş (düzenlenebilir) olarak uygulanır; bu ortamın gerçek runtime testi ayrıca yapılacaktır. POST/save, CLI kurulum, mevcut DB şeması ve mevcut config'ler bu görevde değiştirilmez.

### Beklenen değerler

| Alan | Docker testinde | Docker dışında (ayrı doğrulama) |
|---|---|---|
| DB Driver | MySQLi (mevcut davranış) | MySQLi / mevcut driver mantığı |
| Hostname | db | localhost |
| Username | .env DB_USERNAME (commerce) | boş |
| Database | .env DB_DATABASE (commerce_module) | boş |
| Password | boş, elle girilir | boş |
| Port | 3306 | 3306 |
| Prefix | oc_ | oc_ |

Bu alanlar zorunlu sabit değerler değildir; kurulum formunda düzenlenebilir. Parolayı `grep '^DB_PASSWORD=' .env` ile sadece test ortamında yerel olarak okuyun. Önceki geliştirme ortamının parolasını kullanmayın.

### Manuel kabul testi

- [ ] PR head SHA beklenen commit ile aynı.
- [ ] Ortam kontrol betiği başarılı, web Up ve db healthy.
- [ ] Sihirbaz temiz DB ile başlıyor.
- [ ] Docker host/kullanıcı/database varsayılanları doğru, form düzenlenebilir.
- [ ] Parola input başlangıç değeri boş; HTML'de DB/root parolası yok. Sayfa kaynağını veya parolaları paylaşmayın.
- [ ] Test DB uygulama hesabıyla kurulum tamamlanıyor (root kullanmayın).
- [ ] Mağaza ana sayfası açılıyor; yönetim login ve dashboard çalışıyor.
- [ ] Kurulum sonucu config dosyalarındaki DB_HOSTNAME/DB_USERNAME/DB_DATABASE/DB_PORT doğru; DB_PASSWORD yazdırılmaz.
- [ ] Kurulum klasörü silinmeden kilitleniyor; storage erişimi engelleniyor.
- [ ] down/up sonrasında kurulum ve veriler korunuyor.
- [ ] Ana develop ortamının DB volume'u ve yapılandırmaları değişmedi.
- [ ] Docker dışı varsayılanlar ve Twig attribute escaping özel karakterleri ayrıca test edildi.
- [ ] git status yalnızca bilinçli kaynak değişikliklerini gösteriyor.

Erişim ve kalıcılık testleri:

```bash
grep -E 'DB_(HOSTNAME|USERNAME|DATABASE|PORT)' upload/config.php upload/admin/config.php
touch upload/install.lock
curl -I http://localhost:8086/install/
curl -I http://localhost:8086/system/storage/
docker compose port web 80
docker compose port db 3306
docker compose down
docker compose up -d
docker compose ps
git status
```

Kurulum bittikten sonra ilk iki HTTP kontrolü 403 vermelidir. web portu 127.0.0.1:8086 olmalı, DB portu host'a yayınlanmamalıdır (db port komutu yayınlanmış port bulamadığını bildirebilir). down/up sonrası mağaza ve yönetim tekrar açılmalıdır. Örneğin oluşan test ayarı veya izole test ürünü korunmuş olmalıdır. Doğrulama için gerçek veri değil test verisi kullanın.

### Test durumunu nasıl kaydederiz?

CM-002 temelinde geliştirme kurulumu, CM-002A dalında ise temiz yerel kurulum, mağaza ve yönetim oturumu maintainer tarafından çalıştığı bildirildi. Bu bir manuel test bildirimidir; henüz gözlemlenmemiş tüm kontrollerin başarıyla tamamlandığını göstermez. Tam otomatik CI CM-003'ün konusudur. Docker dışı kurulum, özel karakter escape kontrolü ve alınmamış check.sh/erişim/volume test çıktıları bekleyen doğrulamalar olarak raporlanır.

Issue/PR'a sır içermeyen şu şablonla rapor ekleyin:

```text
Görev ve PR:
Test edilen branch / head SHA:
İşletim ortamı / PHP / MariaDB / Docker Compose sürümü:
Kullanılan test projesi ve HTTP portu:
Başarılı kontroller:
Başarısız kontroller ve sır içermeyen hata özeti:
Henüz test edilmemiş alanlar:
Ana çalışma ortamına etkisi:
İnceleme kararı:
```

`docker compose config`, config dosyası içeriği, .env, kişisel veri ve gerçek parolalar PR'a eklenmez.

## 6. İnceleme ve merge

1. PR sayfasında Files changed, base/head ve commit'i inceleyin.
2. Kabul kriterlerine göre test sonuçlarını kaydedin; bekleyen doğrulamalar açıkça belirtilir.
3. Kritik eksik varsa düzeltme istenir, yeni commit geldiyse aynı görev dalında yeni head yeniden test edilir. Tek branch test klonunda `git pull --ff-only origin fix/cm-002a-installer-db-defaults` örneği kullanılabilir.
4. Maintainer onayından sonra PR develop'a birleştirilir. Ana branch'e doğrudan merge/push yapılmaz. Issue'yu ancak kabul koşulları tamamlanınca kapatın.
5. Ana geliştirme klonuna geçip güncel develop alın:

```bash
cd ~/projects/Commerce_Module
git status
git switch develop
git pull --ff-only origin develop
docker compose up -d
```

Compose web environment'ı değiştiyse `docker compose up -d --no-deps web` ile web yeniden oluşturulur. Dockerfile da değiştiyse build gerekir. Mevcut .env, config ve DB volume'u korunur. Yeni installer varsayılanlarını görmek için mevcut kurulumu silmeyin; temiz test ortamında doğrulayın.

## 7. Test ortamını durdurma ve saklama

Yanlış Compose projesini durdurmamak için klasör ve proje adını doğrulayın:

```bash
cd ~/projects/Commerce_Module_Test
pwd
grep '^COMPOSE_PROJECT_NAME=' .env
docker compose ps
docker compose down
```

Bu komut test container'ları ve ağı durdurur/kaldırır, DB volume'unu silmez. Sonradan aynı .env, config ve volume ile yeniden çalıştırılabilir. Ana ortamı etkilemez; kapsamlandırma doğruysa.

`docker compose down -v` veri volume'larını kalıcı biçimde siler. Yalnızca gerçekten atılacak izole test ortamı, doğru proje adı ve gerekli yedek doğrulandıktan sonra ayrı, açık karar ile kullanılmalıdır. Genel volume prune, system prune veya kaynak klasörünü silme rutin test adımı değildir.

Yeni bir test için önceki kurulum üzerinde reinstall yapmaktansa yeni klasör/benzersiz proje adı kullanın.
