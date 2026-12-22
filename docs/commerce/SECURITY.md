# Güvenlik politikası

Bu dosya hedeflenen güvenlik süreçlerini belirtir; bir denetim sonucu veya üretime hazır olma beyanı değildir.

- Sırlar, gerçek config/.env, token, anahtar, veritabanı dökümü, log, yedek ve kişisel veri Git'e eklenmez.
- Geliştirme/test, staging ve üretim ortamları ayrı tutulur; minimum gerekli yetkiler uygulanır.
- Girdiler doğrulanır; çıktılar kullanım bağlamına göre escape edilir. Veri sorguları güvenli erişim kalıplarını izler.
- Admin, API, dosya yükleme ve bütün yazma işlemlerinde sunucu tarafı erişim ve CSRF şartları değerlendirilir.
- Ödeme ve diğer entegrasyonlar test ortamında, gerçek sırlar olmadan doğrulanır.
- PHP, Composer ve diğer bağımlılıkların destek/güvenlik duyuruları incelenir; lock dosyası ve uyumluluk kontrolleri yapılır.
- Üretimde web root, storage, dosya izinleri, kurulum erişiminin kaldırılması, HTTPS ve hata/log görünürlüğü ayrıca doğrulanır.
- Güvenlik bildirimi herkese açık issue'ya hassas veri veya istismar ayrıntısı yazmadan maintainer ile güvenli kanalda değerlendirilir.
- Güncelleme ve yayın öncesi kritik bulgular incelenir, ilgili düzeltmeler test edilir.
- CM-004: orijinal uygulama updater'ı devre dışıdır; bağımsız updater CM-010 kapsamındadır. Admin download/install ve installer legacy upgrade/reinstall HTTP girişleri kapalıdır. Üretimde installer'ın web erişimi ayrıca engellenir.

Dış yama akışı: [RELEASE_AND_PATCH_POLICY.md](RELEASE_AND_PATCH_POLICY.md).

- CM-020–025: hata görünürlüğü yalnız açık COMMERCE_DEBUG=1 geliştirme opt-in; web updater yazma kapalı. İmzalı paket için deploy-owned bağımsız COMMERCE_RELEASE_PUBLIC_KEY, paket içi key reddi, offline stage ve code-only managed switch. Yedekler private, SQL import yalnız doğrulanmış izole boş hedef. [Operasyon kılavuzu](PLATFORM_OPERATIONS.md); tam güvenlik kabulü değildir.
