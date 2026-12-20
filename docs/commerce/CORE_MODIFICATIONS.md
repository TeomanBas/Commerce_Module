# Çekirdek değişiklik kaydı

Başlangıç: OpenCart 4.1.0.4, commit `3b0597ec91cae3de040a63fee3834a6d910372ea`.

CM-001 yalnızca dokümantasyon değişiklikleri içerir. `upload/`, veritabanı şeması, Composer ve mevcut workflow dosyaları değiştirilmedi.

CM-006A: `system/config/product.php` ve `system/library/product.php` bağımsız kimlik sözleşmesi; admin ve install ortak controller/Twig, mağaza header/footer, admin update status ve installer step_4/promotion ile ilgili görsel/yerel dil dosyaları. Varsayılan eski mağaza logo/ikon gösterimi değiştirilir, özel mağaza ayarları ve DB verisi korunur; promosyon için dış HTTP isteği yok. Orijinal VERSION/route/extension sözleşmeleri ve yasal kaynak atıfları korunur. PHP ürün sözleşmesi ve CI smoke; gerçek sonuç PR'da. Geri dönüş: ilgili PR revert (DB migration yok).

Her çekirdek değişikliği için kayıt:
- Görev / PR / commit / sürüm.
- Etkilenen dosya, route, event, veri sözleşmesi.
- Değişiklik gerekçesi; mevcut eklenti/ayar ile neden çözülemediği.
- Önceki ve yeni davranış, uyumluluk ve güvenlik etkisi.
- Gerçek test sonucu ve geri dönüş planı.
- Dış yama kaydı varsa kaynak referansı.

| Görev | Çekirdek değişikliği | Doğrulama |
|---|---|---|
| CM-001 | Yok; dokümantasyon | Git diff ve bağlantı kontrolü |
| CM-002A | `upload/install/controller/install/step_3.php` ve `upload/install/view/template/install/step_3.twig`: web install/step_3 GET görünümünün DB host/kullanıcı/veritabanı varsayılanları açık ortam değişkenlerinden alınır, HTML attribute escape uygulanır; root varsayılanı kaldırılır. Eklenti/ayar aşaması öncesi çalıştığı için kurulum controller/view'ında hedefli değişiklik. POST/save, CLI, DB şeması ve dil anahtarları değişmedi. | Kaynak kapsamı, form alanları, YAML ve sır kontrolü; PHP/Twig çalıştırma ve temiz render doğrulaması bekleniyor. Geri dönüş: ilgili PR değişikliklerini geri al, web container'ı yeni Compose ayarlarıyla yeniden oluştur. |
| CM-004 | `upload/admin/controller/tool/upgrade.php` ve ilgili admin Twig/en-gb/fr-fr dil dosyaları: var olan route ve erişim izni korunur; yerel durum ekranı dışında işlem yok, download/install HTTP 403. `upload/install/index.php`, `upload/system/config/install.php` ve installer dil anahtarları: framework yüklenmeden önce kesin izin listesi, eski startup upgrade pre-action kaldırılır, legacy upgrade ve yapılandırılmış kurulumun tekrar başlatılması engellenir. Mevcut legacy betikler kaynak referansı olarak kalır. DB şeması, VERSION, Composer, Marketplace ve eklenti altyapısı değişmez. | `scripts/ci/smoke.py`: install.lock öncesi GET/POST legacy route reddi, kurulum sonrası yeniden kurulum reddi, config/diff/download listesi ve DB sayıları, yetkili admin salt okunur ekranı ve GET/POST reddi; gerçek CI sonucu PR'da. Geri dönüş ayrı incelemeli PR ile yapılır; upstream updater'ı tekrar etkinleştirmemek gerekir. |
| CM-005A | `upload/system/library/install_language.php`, `system/config/install.php`, installer startup/selector/model/header: açık hazır dil listesi, yerel seed varlığı ve okuma kontrolü, geçersiz dil isteğinin varsayılana dönmesi, HTML lang. Hazır EN/FR davranışı korunur. Türkçe çeviri dosyaları henüz tamamlanmadığı için varsayılan ve izin listesi değişmez; şema ve mevcut DB kayıtları değiştirilmez. | PHP dil anahtarı/placeholder kontrolü ve Docker dil seçimi regresyonu CI'a eklenir. Gerçek CI kanıtı PR'da. Geri dönüş: PR revert; veritabanı migration yoktur. |
| CM-005B | `upload/admin/language/tr-tr/` ve `upload/extension/opencart/{admin,catalog}/language/tr-tr/`: kaynak anahtarlar, biçim parametreleri ve entegrasyon sözleşmeleri değiştirilmeden 199 eksik PHP dil dosyası eklendi. `scripts/ci/check-locales.php --require-files` ile eksik PHP dosyası regresyonu engellenir. Kurulum izin listesi, DB şeması ve kayıtları değişmez. | Kaynak/çeviri anahtar ve placeholder kontrolü ile PHP syntax CI'da çalışır. Gerçek sonuç PR'da; görsel ve çok dilli DB kurulum testi bekleniyor. Geri dönüş: ilgili commit/PR revert. |
