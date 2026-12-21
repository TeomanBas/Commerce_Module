# Aşama 1–5 — PR #24 uygulama takibi

Bu PR tek geliştirme dalıdır; `develop` üzerine doğrudan yazılmaz. Bu belge bir kabul listesi, yayın onayı değildir. Baz denetiminden sonra yapılan kod değişiklikleri ve kalan iş ayrı tutulur.

| Hedef | Durum ve kabul sınırı |
| --- | --- |
| CM-012 | PR #23'ten kayıp 14 dosya uzlaştırıldı; iki GPL lisans kopyası geri getirildi; Twig 3.32.1 Composer çıktısıyla güncellendi. Son head CI ve yerel test şart. |
| CM-013–018 | Önceki denetim, kıyas, sözleşme ve görev haritası oluşturuldu; bütün kod için güvenlik/uyumluluk sertifikası değildir. |
| CM-019 | Ödeme ve gerçek kargo sağlayıcısı seçimi bekliyor. |
| CM-020–021 | Tema profili release config + mağaza setting ayrımı kullanır. Genel typed config servisi ve media/private ayrımı tamamlanmadı. |
| CM-022–023 | Offline DB dump + seçili medya bundle, SHA-256 doğrulama ve bozuk arşiv reddi. Restore, host/domain/prefix migration ve şifreli yedek henüz yok. |
| CM-024 | Mevcut imzalı release kontrolü korunuyor; canlı otomatik kurulum/rollback bu PR'da bitmedi. |
| CM-025 | Twig ve eklenti ZIP yapısı sıkılaştırıldı; tam güvenlik/sağlık denetimi açık. |
| CM-026–028 | Klasik ve Modern CSS profilleri, güvenli fallback, mevcut tema ayarından seçim; bağımsız Twig tema çözümleyici, ZIP tema lifecycle ve taslak yayın eksik. |
| CM-029 | Paket yükleme/kurma öncesi arşiv sınırı/path/symlink/çakışma kontrolleri; manifest sürümü/imza/dependency/rollback eksik. Yalnız güvenilen PHP paketleri kurulmalıdır. |
| CM-030–031 | Mevcut eklenti yolları korunuyor; 61 eklentinin işlev testi ve SDK tamamlanmadı. |
| CM-032 | Kur regresyonu uzlaştırıldı; sipariş snapshot, ödeme mutabakatı ve eşzamanlılık testi açık. |
| CM-033–035 | Stok rezervasyonu, ürün toplu import ve ödeme adaptörü/mock tamamlanmadı. |
| CM-036 | Mevcut ağırlık tarifesi doğrulaması; ücretsiz 0 fiyat korunur, geçersiz/karşılanmayan ağırlıkta teklif yok. İsteğe bağlı desi böleni eklendi, toplam hacim ağırlığı ve gerçek ağırlığın büyüğü kullanılır; taşıyıcıya özgü paketleme, API ve takip açık. |
| CM-037–038 | Kısmi iade/fatura ve kampanya/B2B işleri açık. |
| CM-039–042 | Tema görünüm profili eklendi; özgün admin, filtre tercihleri ve görsel editör açık. |
| CM-043–045 | Mevcut installer/CI korunuyor; demo ve tam mobil/erişilebilirlik kabulü açık. |

## Tema profili
Eklentiler > Eklentiler > Temalar > Temel tema düzenleme: Klasik veya Modern. Mevcut tema şablonları, ödeme akışları ve dil sistemi aynı kalır. Modern yeni bir CSS profili, bağımsız tema motoru değildir. Bilinmeyen profil klasik görünür. Ayarlar DB'de `theme_basic_profile`, dosya listesi `upload/system/config/commerce_themes.php`.

## Kargo desi ayarı
Mevcut ağırlığa göre kargo eklentisinde desi böleni 0 (kapalı) veya sözleşmeye göre belirlenen tam sayı. Örneğin 30×20×10 cm ölçüsünde iki ürün ve 3000 böleni: 4 kg hacim ağırlığı; gerçek ağırlık daha yüksekse gerçek ağırlık kullanılır. Tarifeler mağaza ağırlık birimine göre, fiyatlar mağaza para birimiyle girilir. Kargo firması paketleme/yuvarlama kuralları ayrıca entegre edilmelidir.

## Offline taşınabilirlik aracı
Bakım penceresinde uygulama yazmalarını durdurun, ayrı yöntemle tutarlı DB dump alın; yalnız özel erişimli dizine çalıştırın:
```bash
python3 scripts/dev/portable-backup.py create --database /private/db.sql --media upload/image/catalog --output /private/backup.zip
python3 scripts/dev/portable-backup.py verify /private/backup.zip
```
Arşiv kişisel veri ve ticari bilgiler içerebilir. Şifrelenmemiştir; dışarı yayımlamayın. SHA-256 bozulmayı doğrular, güvenilir kaynağı/imzayı doğrulamaz. Script canlı DB'ye bağlanmaz, sırları veya config dosyalarını otomatik toplamaz, restore yapmaz. Mevcut dosyayı ezmez. Tam taşıma için storage ve eklenti verisi envanteri, temiz hedefte restore, alan adı/path/DB config ve test gereklidir.

## Kabul
`scripts/ci/check-platform.php` ve `scripts/ci/check-portable-backup.py` yeni sözleşme testleri. Kurulum ve finans testleri mevcut Commerce CI işlerinde çalışır. Yerel Docker'da taze kurulum ve ayrıca mevcut veritabanı ile yükseltme doğrulanmalı. Bu PR'ın tamamını üretime alma ya da beş fazı tamamlandı sayma kararı verilmemiştir.
