# CM-032–038 — Ticaret çekirdeği pilotu

Bu PR mevcut menüleri, yerel tema/eklenti sözleşmesini, vergi kurallarını ve kaynak ürün fiyatlarını değiştirmez. İlk ödeme/kargo sağlayıcısı seçilmediği için gerçek harici finansal veya taşıyıcı işlemi yoktur. Yol haritası görevleri kabul testleri tamamlanmadan kapatılmaz.

## Uygulananlar

| Hedef | Bu PR | Açık kalan kabul |
|---|---|---|
| CM-032 | Sipariş ilk sıfırdan pozitif duruma geçişinde saklanan kur, toplam, satırlar, kaynak fiyat, seçenek kimliği ve total satırları; SHA-256 bütünlük özeti; decimal minor-unit hesabı. Mağazadaki bekleyen sipariş düzenlemesi, onayla aynı kilit altında. | Sipariş düzenleme/iade sürüm zinciri, yönetici düzenleme politikası, tüm finansal yuvarlama ve EUR/USD/TRY uçtan uca mutabakatı. |
| CM-033 | InnoDB işlem ve DB+prefix kilidi, işlenen/tamamlanan statüye geçişte agregasyonlu ürün/master/option stok düşümü; izin verilmeyen negatif stok engeli, hareket günlüğü ve tam bir kez stok iadesi; paralel CI. | Bekleyen ödeme için süreli rezervasyon, stok giriş/çıkış yönetim ekranı, kısmi iade gerçek bağlantısı, çok depo. |
| CM-034 | Mevcut ürünün miktarı için operatör CSV önizleme, satır doğrulama, dosya özetiyle onay, eski miktar karşılaştırması ve atomik uygulama. | Yönetim paneli toplu işlem, yeni ürün oluşturma, SKU/barkod/maliyet/fiyat listesi, varyant/opsiyon ithalatı ve dışa aktarma. |
| CM-035 | Mevcut dört offline ödeme onayında sipariş yöntem ve durum denetimi; sıfır toplam, güncel sepet satırı, kur, toplam ve kargo kontrolü; imzalı, süre/tutar/kur/replay/sıra denetimli in-memory authorize/capture/refund sözleşme testi. | Kalıcı event ve ödeme kayıtları, gerçek adaptör, yetkilendirilmiş webhook ve banka kabulü. |
| CM-036 | Kargo seçimi ve checkout gözden geçirmesinde sunucu teklifinin yenilenmesi; ücret/vergi sınıfı değişirse yeniden seçim; test adaptöründe sevk miktarı, iptal ve tekrar ID kontrolü. | Gerçek taşıyıcı, kalıcı sevk/takip, teslimat/iadeler ve gelecekteki harici ödeme adaptörleri için teklif doğrulaması. |
| CM-037 | İlk sipariş kaydı korunur; simülatörde kısmi iade miktarı ve kısmi para iadesi sınırı. | İade yönetim ekranı, kalıcı ödeme/stok/iade mutabakatı, e-belge, hukuki/vergisel kabul. |
| CM-038 | Negatif veya %100 üstü kupon oranı ve satır fiyatını geçen indirimi sınırlama; işlenen statü geçişindeki başarısız total redemption işlem geri alma. | Kampanya öncelik matrisi, istifleme, müşteri grubu fiyat listesi, bayi onay/limit ve iade sonrası kampanya kuralları. |

## Veritabanı ve geçiş

Yeni kurulum şeması ve mevcut kurulumdaki tekrarlanabilir `migrate` iki ek tablo oluşturur:

- `<prefix>commerce_stock_movement`: sipariş, stok türü, hedef kimliği, miktar, eklenme ve geri yüklenme durumu. Satır kilitleri ve sipariş durum güncellemesi tek transaction içindedir. Her döngüde bir marker (stok takip edilmeyen siparişler dahil), fiilen düşen hedefler ve miktarlar kaydedilir.
- `<prefix>commerce_order_snapshot`: sipariş başına **ilk onay** kaydı; para birimi, minor-unit tutar, PII içermeyen finansal JSON ve digest. Bu digest bütünlük karşılaştırması içindir, dijital imza değildir.

Yeni kurulumda web/CLI ortak şema bu tabloları oluşturur. Önceki kurulumda bakım modunu ve yazma trafiğinin durmasını sağlayın, veritabanı ve dosya yedeklerini alın; yeni kodu çalıştırmadan önce:

```bash
docker compose exec -T web php /var/www/html/system/commerce_cli.php migrate --backup-confirmed
```

Komutu yeniden çalıştırmak kayıtları silmez. Eski siparişlere tahmini snapshot/stock journal doldurulmaz. Eski işlenmiş sipariş ilk iptalinde mevcut subtract ayarlarına dayanan eski restock kuralını kullanır, bir marker bırakır. Yeni kayıtlar gerçek yapılan hareketi iade eder; silinmiş ürün/opsiyon geri oluşturulmaz. `config_stock_checkout` açıkken eksi stok **bilinçli** olarak mümkündür.

Kilit yalnızca bu kod yolunu kullanan işlemleri koordine eder. Harici PHP eklentilerinin doğrudan SQL yazması, transaction commit/DDL veya ağ/harici yan etkileri bu garantinin dışında; bunlar entegrasyon kabulüne tabi. Native yönetici sipariş düzenleme yolu, sipariş statüsünü değiştirebilir; orijinal snapshot üzerine yazılmaz ama revizyon zinciri henüz yoktur. Günlük, bekleyen ödeme rezervasyonu değil, mevcut işlenen/tamamlanan statüye göre stok defteridir. Paralel ayrı DB bağlantısı testi eklenmiştir; bu tüm yönetici/ERP yarışlarını kapsamaz.

## CSV stok güncelleme

Dosyayı operatör tarafından container'ın erişebileceği **özel bir konuma** yerleştirin (public webroot kullanmayın). UTF-8, virgülle ayrılmış üç kolon, en çok 5.000 satır, 2 MiB. Miktarlar tam sayıdır. Ürün ID, beklenen mevcut miktar ve sonraki miktar:

```csv
product_id,expected_quantity,quantity
42,10,15
73,5,0
```

```bash
docker compose exec -T web php /var/www/html/system/commerce_cli.php products-preview /private/stock.csv
docker compose exec -T web php /var/www/html/system/commerce_cli.php products-apply /private/stock.csv --confirm-hash PREVIEW_SHA256
```

İlk komut değiştirmez. İkinci komut yalnızca son önizlemedeki aynı dosya özetiyle çalışır. Bir ürün bulunamaz veya beklenen miktarı değişmişse, hiçbir satır uygulanmaz. Hedef miktar zaten kayıtlıysa satır atlanır. CSV fiyat, kur, vergi ve ürün kimliğini değiştirmez. Miktar raporlarını gerçek depo farkları ile mutabık tutun; bu araç stok hareketi sebeplerini veya harici ERP sahipliğini henüz kaydetmez.

## Simülasyon ve test

`CommercePaymentSandbox` ve `CommerceFulfillmentSandbox` yalnızca test sözleşmeleridir. Webhook route, erişim anahtarı, sürücü, ödeme veya kargo paneli oluşturulmamıştır. Tek process içi replay kontrolü üretim kalıcı idempotency yerine geçmez.

```bash
php scripts/ci/check-trade.php
# Yalnızca disposable CI DB'sinde:
bash scripts/ci/check-trade-db.sh
```

CI kaynak aşamasına ve web/CLI Docker smoke sonrasına eklenmiştir. DB testi iki ayrı bağlantının son stoku tüketme yarışını, aynı tüketim/geri yükleme tekrarını, ilk snapshot bütünlüğünü ve CSV stale/replay korumasını doğrular. İlk onay anında kesin decimal hesap sağlanır; mevcut sepet ve vergi motoru hala kendi float tabanlı hesaplarını kullanır. Gerçek müşteri checkout, vergi, ödeme ve iade uçtan uca manuel kabulü gereklidir.

## Operatör kabul sırası

1. CI, ilgili head SHA üzerinde yeşil; temiz kurulum ve var olan DB'de migration iki kez.
2. Normal ürün/variant, subtract açık/kapalı, stok yetersiz, backorder, iki oturum ve iptal.
3. TRY/EUR/USD kaynak ve mağaza para birimleri, indirim ve vergi, kargo değişimi, ödeme yöntemi ve kur snapshot.
4. Offline ödeme sadece test siparişi ile, kargo yeniden seçimi; CSV dry-run/yanlış hash/stale/tekrar.
5. Eski siparişlerin iptali ve orijinal snapshot karşılaştırması, yedek geri yükleme.
6. Gerçek ödeme, kargo ve e-belge sağlayıcısı kararı alınana kadar canlı entegrasyon açılmaz.
