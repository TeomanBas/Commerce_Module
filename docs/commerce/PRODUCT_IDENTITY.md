# Ürün kimliği (CM-006A)

`upload/system/config/product.php` sürüme bağlı tek merkezdir. `id` teknik ve kalıcı tanımlayıcı, `name` görünür ürün adı, `version` bağımsız sürüm bilgisi, `logo` ve `icon` yerel görsel yollarıdır. `0.1.0-dev` henüz yayımlanmamış geliştirme sürümüdür. Mevcut VERSION/namespace/route/extension sözleşmeleri değişmez. `Product` sınıfı bu veriyi doğrudan yerel yapılandırmadan okur; mağaza ayarları ya da istek parametreleri ürün kimliğini değiştiremez.

## Yeniden adlandırma

1. `name` alanını değiştir; teknik `id` ve compatibility VERSION değerini gelişigüzel değiştirme.
2. İsteğe bağlı logo ve ikon dosyalarını `upload/image/commerce/` altına ekle ve `logo`, `icon` yollarını güncelle. Desteklenen raster biçimler png/jpg/jpeg/webp/ico, yalnız yerel güvenli göreli yol. Logo boşsa yazı marka olarak gösterilir. Mağazanın kendi tanımlı resimleri ayrıdır.
3. `version` bağımsız paket sürümüyle birlikte belirlenir; tag/yayın CM-010/CM-012 sürecidir.
4. PHP ürün sözleşmesi ve izole Docker smoke doğrulamasından sonra PR aç.

CM-006A: ortak admin, giriş, mağaza alt bilgi, kurulum başlık/alt bilgi, kurulum tamamlanması ve update status. Orijinal varsayılan mağaza logosu seçili ise mağaza ismi görünür; özel mağaza logosu/ikonuna dokunulmaz. Default ikon ürün ikonuna düşer. Kurulum tamamlanması artık harici promosyon isteği veya bağlantısı çalıştırmaz. Footer ve yardım menüsünde erişilebilir yasal bildirimler; orijinal lisans ve kaynak telifleri korunur. Kaynak geçmişi, uyumluluk adları, zorunlu atıflar ve üçüncü taraf telif kayıtları yeniden adlandırılmaz.

Kalan CM-006 kapsamı: harici Marketplace/hesap ve diğer entegrasyon yüzeyleri, mevcut demo ayarı önizlemeleri, eklenti metadata ve diğer görünür kaynak referanslarının envanteri; güvenli, işlevleri kaybetmeden ayrı değişiklik. Bütün kaynak referanslarının gizlendiği iddia edilmez. CM-005 dil dosyaları tamamlandığında yeni `text_legal_notices` anahtarı da aynı dil sözleşmesine eklenir.
