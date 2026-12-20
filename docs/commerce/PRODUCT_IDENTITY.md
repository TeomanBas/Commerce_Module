# Ürün kimliği (CM-006A)

`upload/system/config/product.php` sürüme bağlı tek merkezdir. `id` teknik ve kalıcı tanımlayıcı, `name` görünür ürün adı, `version` bağımsız sürüm bilgisi, `logo` ve `icon` yerel görsel yollarıdır. `0.1.0-dev` henüz yayımlanmamış geliştirme sürümüdür. Mevcut VERSION/namespace/route/extension sözleşmeleri değişmez. `Product` sınıfı bu veriyi doğrudan yerel yapılandırmadan okur; mağaza ayarları ya da istek parametreleri ürün kimliğini değiştiremez.

## Yeniden adlandırma

1. `name` alanını değiştir; teknik `id` ve compatibility VERSION değerini gelişigüzel değiştirme.
2. İsteğe bağlı logo ve ikon dosyalarını `upload/image/commerce/` altına ekle ve `logo`, `icon` yollarını güncelle. Desteklenen raster biçimler png/jpg/jpeg/webp/ico, yalnız yerel güvenli göreli yol. Logo boşsa yazı marka olarak gösterilir. Mağazanın kendi tanımlı resimleri ayrıdır.
3. `version` bağımsız paket sürümüyle birlikte belirlenir; tag/yayın CM-010/CM-012 sürecidir.
4. PHP ürün sözleşmesi ve izole Docker smoke doğrulamasından sonra PR aç.

CM-006A: ortak admin, giriş, mağaza alt bilgi, kurulum başlık/alt bilgi, kurulum tamamlanması ve update status. Orijinal varsayılan mağaza logosu seçili ise mağaza ismi görünür; özel mağaza logosu/ikonuna dokunulmaz. Default ikon ürün ikonuna düşer. Kurulum tamamlanması artık harici promosyon isteği veya bağlantısı çalıştırmaz. Footer ve yardım menüsünde erişilebilir yasal bildirimler; orijinal lisans ve kaynak telifleri korunur. Kaynak geçmişi, uyumluluk adları, zorunlu atıflar ve üçüncü taraf telif kayıtları yeniden adlandırılmaz.

CM-006B: `ExternalServices::disabled()` sabit ürün politikası ile eski harici marketplace/hesap route'ları HTTP 403 JSON döndürür. Menü bağlantısı, uzaktan promosyon, haber çekme ve eski marketplace'e ait kurulu paket detay bağlantısı kapatılır. Yerel `.ocmod.zip` kurulum, kaldırma, eklenti listeleri, sağlayıcı entegrasyonları ve yerel bildirim yönetimi devam eder. Eski HTTP kodu kaynak referansı olarak kalır ancak istek veya DB ayarı ile bu politika açılamaz; yeni hizmet ayrı güvenlik incelemesi ve bağımsız uç noktalarla yazılmalıdır. Eski varsayılan logo/ikon mağaza ayarlarında önizlenmez, özel resimler ve kayıt değerleri değişmez. Geçmiş kayıtlar, eklenti yazarları, gerçek üçüncü taraf sağlayıcı adları ve yasal atıflar silinmez.

Kalan envanter: diğer üçüncü taraf entegrasyonlarının ve eklenti metadata alanlarının görünür kaynak referansları ayrıca incelenir; gerçek sağlayıcı ve kaynak atıfları korunur. Bütün kaynak referanslarının gizlendiği iddia edilmez. `text_legal_notices` ve yeni politika mesajları CM-005 doğal dil sözleşmesiyle birlikte korunur.

## CM-006C: Görsel kimlik ve paket sözleşmesi

Markalı dağıtım görselleri katalog medya dizininden ve eski editör eklentisinden kaldırılır. Kategori/ürün yer tutucuları ve profil görseli nötr yeni PNG'lerdir. Editörün yerel görsel yöneticisi aynı işlevi `commercemedia` adı ve üç yerel düğme açıklamasıyla sunar. Profil açılır menüsünde yinelenen yasal bildirim bağlantısı yoktur, alt bilgide ve `legal-notices.html` üzerinden atıflar korunur. Yerleşik eklenti yönetim ekranında yerel adı/kodu gösterir; gerçek iç eklenti kodu/route/namespace ve gerçek kaynak yazarı değiştirilmez. Özel medya veya kullanıcı içerikleri otomatik silinmez; eski tarayıcı/thumbnail cache'i temizlemek gerekebilir.

Yeni paket dosyası `<kod>.cmext.zip` (küçük harf, sayı, tire veya alt çizgi; ör. `sample_module.cmext.zip`). ZIP kökünde `install.json`, eklenti dizinleri (`admin/`, `catalog/`) ve isteğe bağlı `modifications/<kod>.cm.xml` bulunur. Yeni upload yalnız yerel uzantıyı kabul eder; mevcut arşiv kayıtları için eski uzantı ve XML klasörü geriye dönük okunabilir, yeni yükleme için kabul edilmez. Modifikasyonlar varsayılan pasif kayıt edilir. ZIP dosyasının adını değiştirmek tek başına güvenilir veya uyumlu eklenti olduğunu göstermez. Yalnız incelenmiş kodlar yüklenmelidir. Eski iç kod, dosya/route ve event sözleşmeleri CM-009 uyumluluk değerlendirmesine kadar korunur. Paket imzalama ve dağıtım sözleşmesi ayrı iştir.
