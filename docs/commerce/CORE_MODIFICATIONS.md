# Çekirdek değişiklik kaydı

Başlangıç: OpenCart 4.1.0.4, commit `3b0597ec91cae3de040a63fee3834a6d910372ea`.

CM-001 yalnızca dokümantasyon değişiklikleri içerir. `upload/`, veritabanı şeması, Composer ve mevcut workflow dosyaları değiştirilmedi.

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
