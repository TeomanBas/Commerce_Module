# Çekirdek değişiklik kaydı

Başlangıç: OpenCart 4.1.0.4, commit `3b0597ec91cae3de040a63fee3834a6d910372ea`.

CM-001 yalnızca dokümantasyon değişiklikleri içerir. `upload/`, veritabanı şeması, Composer ve mevcut workflow dosyaları değiştirilmedi.

CM-006A: `system/config/product.php` ve `system/library/product.php` bağımsız kimlik sözleşmesi; admin ve install ortak controller/Twig, mağaza header/footer, admin update status ve installer step_4/promotion ile ilgili görsel/yerel dil dosyaları. Varsayılan eski mağaza logo/ikon gösterimi değiştirilir, özel mağaza ayarları ve DB verisi korunur; promosyon için dış HTTP isteği yok. Orijinal VERSION/route/extension sözleşmeleri ve yasal kaynak atıfları korunur. PHP ürün sözleşmesi ve CI smoke; gerçek sonuç PR'da. Geri dönüş: ilgili PR revert (DB migration yok).

CM-006B: `system/library/external_services.php`, admin `marketplace/{marketplace,api,promotion,installer}.php`, `startup/notification.php` ve `common/column_left.php`: eski harici servisler sabit yerel politika ile devre dışı; eski marketplace/hesap route'ları yetkili isteklerde 403 JSON, promosyon ve haber isteği yapılmaz. Yerel ZIP yükleme, eklenti listesi, izinler ve mevcut bildirim verileri korunur. Ayar ve mağaza form controller'larında eski demo logo/ikon önizlemesi yerine yerel varsayılan kullanılır, mevcut kayıt değerleri ve özel resimler korunur. Eklentiyle çözülemez çünkü güvenlik sınırı core route'larındadır. Doğrulama: izole smoke GET/POST route retleri, dosya ve DB durumları, yerel yönetim ekranları; gerçek sonuç PR'da. Geri dönüş: ilgili PR revert yalnızca güvenlik incelemesi sonrası; harici servisler kendiliğinden etkinleştirilmemeli. Migration yok.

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
