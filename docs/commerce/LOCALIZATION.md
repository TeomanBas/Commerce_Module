# Yerleşik diller

## Kaynak sözleşmesi

`en-gb` PHP dosyaları anahtar sözleşmesidir. Türkçe (`tr-tr`) aynı MVC-L yapısı içinde yer alır, bağımsız yüklenen bir eklenti değildir. Her yeni dil aşağıdaki dizin yapısını izler:

- `upload/install/language/<kod>/`
- `upload/admin/language/<kod>/`
- `upload/catalog/language/<kod>/`
- `upload/extension/opencart/admin/language/<kod>/`
- `upload/extension/opencart/catalog/language/<kod>/`

Kaynak dil anahtarları ve biçim parametreleri (örn. `%s`, `%d`) korunur. Teknik kod, URL, JSON ve sağlayıcı isimleri tercüme edilmez; görünen ürün kimliği merkezi ürün sözleşmesinden gelir. Üç ana dil dizininde dil simgesi bulunur. Çevirileri UTF-8 olarak kaydedin.

## CM-005B kapsamı ve kabul sınırı

311/311 PHP dil dosyasının Türkçe karşılığı hazırlandı. Dış pazar entegrasyonu gibi gerçek üçüncü taraf adları bu aşamada değiştirilmedi. PHP dosyalarının mevcut olması, veritabanındaki içeriklerin çevrildiği veya Türkçenin kurulumda seçilebilir olduğu anlamına gelmez.

`php scripts/ci/check-locales.php tr-tr --require-files` kaynak dosya, anahtar ve biçim parametresi kontrolünü zorunlu kılar.

## Kurulum aktivasyonu (sonraki aşama)

- SQL başlangıç verisi, dil tablosu ve yerelleştirmeye bağlı tablolar için ayrı gözden geçirilmiş veri hazırlanmalıdır. Kimlikler, sipariş/iade/abonelik durumlarının referansları ve mevcut dil kayıtları korunmalıdır.
- Türkçe ve İngilizce'nin aynı kurulumda çalışması; dil seçiminden sonra eksik ürün, kategori, ülke, bölge, durum ya da SEO kaydı oluşmaması test edilmelidir.
- SQL verisi ve üç dil simgesi tamamlandıktan sonra `--complete` kontrolü zorunlu olmalıdır.
- `system/config/install.php` içindeki açık izin listesi ve varsayılan dil ancak temiz web ve CLI kurulumları doğrulandıktan sonra değiştirilmelidir.
- Mevcut kurulumlara yeni dil ekleme/varsayılanı değiştirme işlemi, temiz kurulum SQL'ini tekrar çalıştırmak yerine ayrı, veri koruyan migration veya mevcut dil yönetimi üzerinden yapılmalıdır.

Yerel kurulum ve regresyon testleri için [CI.md](CI.md) ve [PR_TEST_GUIDE.md](PR_TEST_GUIDE.md) belgelerini kullanın.
