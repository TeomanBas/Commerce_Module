# CM-003 — GitHub Actions

## İş akışları

- `.github/workflows/Lint-4.yml`: mevcut PHPStan ve kod stili matrisi korunur.
- `.github/workflows/commerce-ci.yml`: develop/main hedefli PR, develop/main push ve uygun olduğunda manuel çalıştırma. Üretim deploy veya otomatik merge yoktur.

| Kontrol | Kapsam |
|---|---|
| PHP syntax | Git'te takip edilen upload PHP kaynakları, bundled vendor hariç |
| Bash/Python syntax | Geliştirme betikleri ve smoke testi |
| Composer | Lock doğrulaması ve bilinen bağımlılık duyuruları (audit --locked); tüm uygulama veya JS güvenlik denetimi değildir |
| Docker | Build, Compose config, healthcheck, check.sh |
| Web install | Temiz, boş DB ve config; DB varsayılanları, boş parola ve uygulama hesabıyla kurulum |
| HTTP smoke | Mağaza, yönetim oturumu ve dashboard, install/storage/config erişim engeli |
| CM-004 updater izolasyonu | install.lock öncesi legacy installer GET/POST route reddi, yapılandırılmış kurulumun tekrar başlatılamaması, admin durum ekranı, yetkili GET/POST reddi, dosya/DB snapshot kontrolleri |
| CM-005 yerelleştirme | Türkçe 311 PHP dil dosyasının kaynak anahtarları ve biçim parametrelerinin karşılaştırılması; eksik dosya CI hatasıdır. Etkin Türkçe için SQL ve bayrak varlıkları, ortak seed planı ve uygunsuz dil reddi zorunludur. |
| Çok dilli kurulum (CM-005C) | Dört ayrı temiz DB: web Türkçe varsayılanı, web İngilizce seçimi, CLI Türkçe, cloud CLI Fransızca. Dil ID'leri, anahtar kayıtların eşleşmesi, SEO, varsayılan ayarlar, mağaza/admin dil değişimi ve yeniden kurulum reddi. |
| Kalıcılık | down/up sonrasında test admin kaydı ve uygulama erişimi |

## İzolasyon ve güvenlik

Workflow read-only repository yetkisiyle çalışır, checkout credential persist edilmez. Her GitHub-hosted runner işi için commerce_module_ci_<run_id>_<attempt> Compose proje adı kullanılır. prepare.sh rastgele DB parolaları oluşturur; smoke testi rastgele test admin parolası kullanır. Gerçek sırlar veya üretim verisi gerekmez. Smoke testi yalnızca loopback HTTP ve özel CI proje adına uygulanır; boş olmayan config veya DB'ye install yapmaz. Workflow son adımı yalnızca geçici runner projesinin volume'unu siler. Yerel geliştirme projesinde down -v kullanılmamalıdır.

Sonuçlar GitHub Actions ve PR Checks alanından izlenir. Hata halinde job/step adı ile sır içermeyen özet incelenir; HTML/JSON yanıt gövdeleri, .env, DB dump ve oturum token'ları loglanmaz. Composer audit başarısızlığı güvenlik incelemesi gerektirir; görmezden gelinmez.

## Yerel tekrar üretme

Yeni, bağımsız bir klon ve benzersiz boş DB volume kullanın; [PR_TEST_GUIDE.md](PR_TEST_GUIDE.md) adımlarını izleyin. Test projesi adı commerce_module_ci_ ile başlamalı; portu boş bir yerel porta ayarlayın (örn. 8087). Varsayılan DB_USERNAME=commerce ve DB_DATABASE=commerce_module korunur.

```bash
bash scripts/dev/prepare.sh
# .env içinde benzersiz CI proje adı ve boş HTTP portu belirle.
nano .env
docker compose config -q
docker compose up -d --build --wait --wait-timeout 180
bash scripts/dev/check.sh
python3 scripts/ci/smoke.py
docker compose down
docker compose up -d --wait --wait-timeout 180
python3 scripts/ci/smoke.py --verify-existing
docker compose down
```

## İnceleme

PR'da Lint ve Commerce CI sonuçlarını kontrol edin. Otomatik testler başarılı olsa bile değişikliğe özgü kabul testleri gerekir. Branch protection / required status check ayarları bu PR ile değiştirilmez; ilk başarılı koşular ve geçerli GitHub plan/izinleri incelendikten sonra ayrı kararla ayarlanabilir. Docker dışı hosting, kapsamlı güvenlik, ödeme, regresyon veya yükseltme testleri bu başlangıç kapsamı dışındadır.
