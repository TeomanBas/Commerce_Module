# Test stratejisi

CM-002 yerel Docker ortamı ve CM-002A kurulum varsayılanları yerel olarak çalıştırıldı. CM-003 otomatik kontroller ve izole temiz kurulum smoke testi ekler; gerçek Actions sonuçları PR üzerinde doğrulanır. Bkz. [LOCAL_DEVELOPMENT.md](LOCAL_DEVELOPMENT.md) ve [CI.md](CI.md). Aşağıdakiler planlanan kabul testleridir.

| Alan | Kabul kriteri |
|---|---|
| Kaynak kod | İlgili PHP lint, mevcut statik analiz ve değişikliğe uygun testler |
| Kurulum | Temiz test veritabanında install, admin oturumu, mağaza açılışı |
| Dil | tr-tr/en-gb seçimleri, anahtarlar, placeholder ve SQL veri seti |
| Yetki | İzinli ve izinsiz doğrudan route, GET/POST ve modül işlemleri |
| Katalog | Ürün, varyant, fiyat, stok, kategori, arama ve filtre |
| Sepet/sipariş | Tutar hesapları, ödeme test ortamı ve hata/tekrar durumları |
| Tema | Masaüstü/mobil render ve temel kullanıcı akışı |
| Eklenti/API | Event tetikleme, veri doğrulama ve hata sözleşmeleri |
| Yükseltme | Önceki sürümden mevcut veriyle geçiş, yedekleme ve geri yükleme |
| Güvenlik | İlgili auth/izin, girdi, oturum, dosya ve bağımlılık kontrolleri |
| Yayın | Paket bütünlüğü, lisans bildirimleri, sır bulunmaması ve smoke test |

PHP lint örneği: `php -l upload/index.php`. Lint başarısı işlevsel test veya güvenlik denetimi değildir.

## PR test raporu
Çalıştırılan komut, ortam/sürüm, gerçek sonuç, test edilmemiş alan, nedeni ve varsa geri dönüş planı. Doküman değişikliğinde Markdown yolları, bağlantılar, kapsam ve diff kontrolü yeterli olabilir.
