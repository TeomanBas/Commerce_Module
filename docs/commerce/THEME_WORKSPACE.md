# Tema çalışma alanı

Yönetim paneli sabit uygulama kabuğudur. Mağaza teması admin tasarımından bağımsızdır. Panelde üst çubuktan gündüz/gece görünümü ve masaüstü simge menüsü değiştirilebilir. Mobilde hamburger tuşu menüyü açar. Tercihler tarayıcıda saklanır.

## Dosyalarla çalışmak

Tasarım > Tema Düzenleyici açıldığında aktif profil seçilir. Dosya ağacı mağazanın tüm mevcut Twig şablonlarını ve kurulu eklentilerin storefront şablonlarını listeler. Classic ve Modern değişiklikleri birbirinden ayrıdır. Başka profil üzerinde çalışırken aktif mağaza değişmez.

- `templates/common/header.twig`, `templates/common/footer.twig`, `templates/common/home.twig`: ortak alanlar ve ana sayfa.
- `templates/product/`, `templates/account/`, `templates/checkout/`: ürünler, hesap ve checkout görünümleri. Mevcut form isimleri ve sunucu tarafı işlemleri korunmalıdır.
- `templates/extension/<paket>/...`: eklentinin mevcut mağaza şablonları.
- `assets/storefront.css`: mevcut mağaza stil dosyası.
- `assets/theme.css`: seçili profilin stil dosyası.
- `assets/custom.css`, `assets/custom.scss`, `assets/custom.js`: ilave kaynaklar.
- Yeni dosya düğmesiyle `templates/partials/` için Twig veya `assets/custom/` için CSS, SCSS, JS dosyası açılabilir. Bir Twig parçası `{% include 'partials/badge.twig' %}` ile çağrılabilir. Ek stil ve script kaynakları dosya adına göre sıralı yüklenir.

Kaydet ve yayınla, aktif profil için değişikliği sonraki sayfa isteğine uygular. Geçersiz Twig veya SCSS kaydedilmez; Sass CSS'ye dönüştürülür. Sass dosyaları bağımsız derlenir, dış dosya importlarına izin verilmez. JavaScript tarayıcıda çalışır, sunucu PHP çalıştırmaz. JavaScript hatalarını tarayıcı konsoluyla kontrol edin. Bir dosyanın önceki kayıtlı sürümü geri alınabilir veya varsayılan sürüme dönülebilir. Profil geçişi, kaynakları silmez. Kaydetmeden ayrılma uyarısı ve içerik özetiyle eşzamanlı kayıt denetimi vardır.

Tema editöründe yerleşik Twig sandbox kullanılır; izin verilen Twig özellikleri ile mevcut şablon değişkenleri kullanılabilir. PHP dosyası, konfigürasyon, admin şablonu ve sunucu dosyası düzenlenemez. Tema düzenleme yetkisi güvenilir tasarım yöneticilerine verilmelidir. HTML/JavaScript canlı mağazanın davranışını etkileyebilir. Çalışma zamanı Twig hatasında paket veya mevcut şablon kullanılır. Twig sözdizimi kontrolü tüm satın alma akışının doğrulanması anlamına gelmez.

## Kalıcılık

Değişiklikler `DIR_UPLOAD/theme-workspaces/<store_id>/<profile>/` altında içerik ve önceki sürüm olarak özel JSON kaydında tutulur. Çekirdek Twig/CSS, paket dosyaları ve veritabanı şeması değiştirilmez. Bu dizin mevcut özel upload yedekleme/managed-update veri kapsamındadır. Yedek alırken yazma işlemlerini durdurun. Yeni sunucuya taşıma veya güncelleme provasında workspace dizini de korunmalıdır. Varsayılan dosyalar güncellenebilir; özel kaynaklar korunur, yeni veri sözleşmelerine uyumluluğu geliştirici test etmelidir.

Önce pasif bir profilde değişiklik denemesi yapılabilir. Eski veritabanı Twig kayıtları ayrı bağlantıdan yönetilmeye devam eder. Aynı rota için geçerli çalışma alanı kaydı önceliklidir. Kaldırıldığında önceki davranış geri gelir.

## Kabul kontrolü

- Tasarım menüsü mevcut erişim ve değiştirme izinlerini kullanır.
- Kaynaklar dizin dışına çıkmadan okunur, syntax denetimi ve hash çatışma kontrolü yapılır.
- Aktif profilin Twig, SCSS ve JS değişiklikleri gerçek mağaza isteğinde doğrulanır.
- İki profilin kayıtları birbirinden izole edilir; geri alma ve varsayılan dönüşü sınanır.
- Masaüstünde menü ikonlara daraltılabilir; mobilde overlay ile kapatılır. Gündüz/gece modu yalnız admin görünümünü değiştirir.
- Kapsamlı görsel regresyon, tüm ödeme akışlarının farklı tema kaynaklarıyla denetimi ve çok sürümlü tema geçmişi takip işidir.

## Yönetim paneli görünüm regresyonu

Gündüz/gece renkleri ortak CSS değişkenlerinden Bootstrap ve eski yönetim bileşenlerine aktarılır. Yönetim kimliği şeffaf kompakt ikon ve okunabilir metin olarak çizilir; mağaza logosu ve mağaza teması değiştirilmez. Üst çubuk profil/dil/bildirim açılır menüleri, normal/hover/focus/açık durumları, kart, form, sekme, tablo, sayfalama, uyarı, modal ve seçim kontrolleri aynı renk sözleşmesini kullanır. Zengin metin editörünün içerik tuvali mağazada yayımlanacak belgeyi temsil eder; panel çerçevesinin rengiyle aynı olmak zorunda değildir.

CI'daki `scripts/ci/admin_ui.py` gerçek izole Studio yönetim oturumunda menüdeki yetkili index rotalarını ve bulunan güvenli ekleme/düzenleme/bilgi formlarını keşfeder. Her sayfada iki renk modunu, mevcut Bootstrap sekmelerini, masaüstü ve mobil görünümü, görünür ortak bileşenlerin kontrastını ve taşmayı denetler. Kritik regresyonlar CI'ı durdurur; düşük kontrast adayları rota ve durumla raporlanır. Seçili örneklerin ekran görüntüleri Actions çıktısında tutulur. Kontrol form kaydetmez, silmez, dış sağlayıcıya bağlanmaz, gizli kimlik bilgilerini raporlamaz. Kurulu olmayan üçüncü taraf eklentileri, harici servis akışları, editörün tüm içerik stilleri ve bütün olası veri kombinasyonları ayrıca doğrulanmalıdır.
