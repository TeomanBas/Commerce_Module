# Yerleşik dil desteği

CM-005, mevcut MVC-L dil sözleşmesini korur. Dil paketleri eklenti değil sürüm kaynaklarının parçasıdır. Temel kaynak `en-gb` dizinleridir. Türkçe çeviriler mevcut İngilizce anahtarlardan yeniden hazırlanır; harici bir dil arşivi kullanılmaz.

## Dosya sözleşmesi
- `upload/install/language/<code>/`
- `upload/admin/language/<code>/`
- `upload/catalog/language/<code>/`
- `upload/extension/opencart/{admin,catalog}/language/<code>/` (yerleşik eklenti)
- `upload/install/opencart-<code>.sql` (yalnızca temiz kurulum başlangıç verisi)

Her dil, kaynak PHP dosyalarını aynı göreli yolda ve aynı aktif anahtarlarla karşılar. UTF-8, doğru HTML ve printf parametreleri korunur; anahtarlar, route'lar, teknik isimler ve lisans metni değiştirilmez. Yerel tarih/sayı biçimleri `default.php` içindedir. Türkçe tarih sayısal kullanılır; PHP date() ay/gün adlarını kendiliğinden çevirmediği için uzun tarih de sayısaldır.

## Yeni dil hazırlama ve etkinleştirme
1. Dil kodunu (örn. `de-de`) seç, aynı dosya yapısını oluştur ve özgün çeviri yap.
2. `php scripts/ci/check-locales.php de-de` mevcut dosyaların anahtar ve printf biçimini kontrol eder; eksik dosyaları raporlar.
3. Yerleşik eklentiler dahil bütün dosyaları, bayrak dosyalarını ve yerel SQL başlangıç verisini tamamla. Dillerin DB tanımları, sabit kimlikleri ve ilişkili açıklama kayıtları incelenir. Kurulum SQL'i mevcut kurulum yükseltme betiği değildir.
4. `php scripts/ci/check-locales.php de-de --complete` eksik dosya ve seed kontrolünü zorunlu hale getirir.
5. `upload/system/config/install.php` dosyasındaki `install_languages` listesine yalnızca tamamlanmış dili ekle. Varsayılanı değiştirmek gerekiyorsa aynı dosyadaki `language_code` ayarını değiştir. Dil kodu hiçbir zaman doğrudan istekten dosya yolu olarak kullanılmaz.
6. İzole temiz kurulum, admin/mağaza dil seçimi, veri seti, izinler, güncelleme reddi ve kalıcılık testleri başarılı olmadan yayımlama. Mevcut kurulumlara dil ekleme işlemi ayrı, veri koruyan migration ile ele alınır.

## CM-005A durumu
112 PHP dosyası / 311 İngilizce kaynak PHP dosyası: kurulumun 10/10, mağaza çekirdeğinin 86/86 ve admin ortak arayüzünün 16/120 dosyası; locale varsayılanları, giriş, hata ve sistem güncellemeleri dahil. 1721 aktif anahtar. Türkçe bayrak görselleri kurulum, admin ve mağaza dil dizinlerinde yer alır. Henüz geri kalan 104 admin ve 95 yerleşik eklenti çevirileri ve Türkçe SQL seed hazırlanmadı. `tr-tr` kurulumda seçilemez; EN/FR ve mevcut varsayılan korunur. Bu ara çalışma tek başına tamamlanmış Türkçe ürünü değildir. CI tamamlanana kadar draft PR olarak tutulur. CLI kurulum akışının Türkçe aktivasyon ve SQL uyumluluğu sonraki aşamada ayrıca doğrulanacaktır.
