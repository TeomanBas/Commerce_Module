# Mağaza deneyimi ve yerel servis pilotu

## Görsel test

Mevcut mağazada Basic tema ayarlarında Modern seçin. Vurgu rengi ve yoğunluğu değiştirin. Vitrin ve iki modül bölgesini ekleyin, kaldırın ve taşıyın. Şematik önizleme tarayıcıdadır. Geri al yalnızca kaydetmeden önceki düzenlemeler içindir. Kaydet ile yayımlayın. Başka oturumda ana sayfayı kontrol edin. Classic seçerek geri dönün. Modern ana sayfa en yeni dört görünür ürünü kullanır. Kategori, hesap ve sipariş sayfalarında ortak Twig şablonları korunur.

Yeni ve boş veritabanında kurulumun üçüncü adımında Boş mağaza veya Stüdyo seçin. CLI ve cloud seçenekleri aynı sırayla varsayılan veya `--catalog studio`. Eski kayıtları kullanan regresyon testleri açıkça `--catalog legacy` geçirir. Stüdyo mevcut demo görsellerini yeniden kullanır. Örnekleri üretime taşımayın. Kurulmuş mağazada yükleyiciyi yeniden çalıştırmayın.

Panelde ürünler sayfasında model ve miktarı filtreleyin, başlıktan sıralamayı değiştirip filtreyi kaydedin. Sütun gizleyin, sayfayı yenileyin ve filtreyi uygulayın. Tercihler tarayıcıda yönetici kimliği ve panel yoluna göre tutulur. Paylaşılan tarayıcıda tercihleri silin. Menü araması sunucunun verdiği bağlantılar ile sınırlıdır. Yetkiler sunucuda kalır.

## İzole çalışma

Linux, Python 3.10+, OpenSSL ve her kurulum için ayrı özel dizin gerekir. Servis isteğe bağlıdır. Web kökü içine veri veya anahtar koymayın. Üretim ağına açmayın. Test anahtarını özel bir terminalde üretin.

```bash
set -o pipefail
export CM_HOME="$HOME/.commerce-test"
docker compose exec -T web php < scripts/hub/export.php | python3 scripts/hub/hub.py ingest
export CM_ACCOUNTS="$(python3 -c 'import json,secrets; print(json.dumps([dict(id="local",token=secrets.token_hex(32),scopes=["packages","download","products","orders","reports","events"])]))')"
python3 scripts/hub/test_hub.py
python3 scripts/hub/hub.py serve
```

http://127.0.0.1:8787/ üzerinde katalog açılır. Terminal ortamındaki ilgili hesap tokenını kullanın. Her entegrasyona ayrı kimlik ve sadece gerekli kapsamları verin. Token iptali için ortam listesini değiştirip servisi yeniden başlatın. [OpenAPI](HUB_API.json) kapsamları rotanın son parçasıdır. events hem okuma hem yazma sağlar. Rapor miktarları siparişin kendi para birimindeki küçük birimlerdir. Sipariş durumu tahsilat kanıtı sayılmaz. Kaynak çevrimdışıyken son alınan kopya gösterilir. Yenilemek için export ve ingest komutunu yeniden çalıştırın. Ürünler yenilenir, eski sipariş tutarı değişirse işlem reddedilir.

Bilnex veya kanalın deneme CSV çıktısını UTF-8 olarak sku,quantity,currency,amount başlığıyla hazırlayın. sku alanı mağazada model alanıyla bire bir eşleşmelidir. Örnek satır STUDIO-1,10,TRY,1250.00. Stok önerisini şu şekilde üretin.

```bash
python3 scripts/hub/hub.py reconcile < source.csv > stock.csv
```

Sıfır çıkış kodunu kontrol edin. Fiyat farkı kimlikleri stderr çıktısındadır. [Stok önizleme ve onay](TRADE_CORE_PILOT.md) adımlarını kullanın. Mağaza fiyatı korunur. Model tekrarı, bulunamayan model veya hatalı sayı kabul edilmez.

Olayları yalnız test alıcısına gönderin. POST /v1/events için Authorization Bearer, Idempotency-Key ve örneğin {"type":"document.issue","order_id":42} gerekir. Aynı anahtar ve gövde ikinci iş oluşturmaz. Gerçek belge, iade veya iptal oluşmaz. Alıcı olay kimliğini tekilleştirmelidir. CM_ENDPOINT HTTPS adresi ve CM_SIGNING_SECRET bağımsız en az 32 rastgele karakter olmalıdır. Her worker çağrısı bir olayı işler. X-CM-Signature, X-CM-Time + nokta + Idempotency-Key + nokta + ham gövde için HMAC-SHA256 hex değeridir. Yönlendirme izlenmez. 30, 60, 120, 240 saniye gecikme sonrası beşinci başarısızlıkta dead durumuna geçer. Sorun giderildikten sonra retry OLAY_KIMLIĞI kullanın.

## Paket inceleme

Yalnız güvenilir yerel operatör çalıştırır. Yayıncının doğrulanmış açık anahtarını CM_HOME altındaki trust/studio.pem dosyasına koyun. Özel anahtar yayıncıda kalır. İmza arşivin tamamı için openssl dgst -sha256 ile oluşturulur. Kaynak ve bağımlılıkları ayrıca inceleyin. İmza kodun güvenli olduğunu kanıtlamaz.

```bash
python3 scripts/hub/hub.py submit studio restricted tools.cmext.zip tools.sig
python3 scripts/hub/hub.py review
python3 scripts/hub/hub.py approve "$DIGEST"
python3 scripts/hub/hub.py grant local tools
python3 scripts/hub/hub.py stage local "$DIGEST" 1.0.0 "$CM_HOME/staged-tools"
python3 scripts/hub/hub.py deny local tools
python3 scripts/hub/hub.py revoke "$DIGEST"
```

DIGEST ilk komutun döndürdüğü ve incelemede teyit edilen SHA-256 değeridir. İlk kurulumda sürüm yerine boş argüman "" verin. free paket için grant gerekmez. stage yeni dizin gerektirir. [Tema ve eklenti sözleşmesi](THEME_EXTENSION_SDK.md) geçerlidir. Etkin kurulum veya geri dönüş otomatik yapılmaz. Yedek ve geri yükleme provası olmadan paket uygulamayın. Yayıncı anahtarını kaldırmak yeni indirmeleri durdurur. Yeni anahtarla daha yüksek sürüm gönderin. Mevcut mağaza dosyaları değişmez.

## Ek kapsamlar

Ayrı okuma kapsamları feed, stock, seo ve consents. feed kaynak fiyatı ve dil bazında katalog bilgisi içerir. Site satış fiyatı, indirim, vergi veya kargo teklifi olarak kullanılmaz. stock miktara göre sıralanır. seo her dilde ad, görsel yolu, başlık, meta açıklaması ve açıklama varlığını yirmişer puan sayar. Arama motoru sıralamasını ölçmez.

Operatör denemesi için consent SUBJECT email allow EVIDENCE veya consent SUBJECT sms withdraw EVIDENCE kullanılır. SUBJECT kişisel iletişim adresi içermeyen rastgele 64 hex karakterli referans, EVIDENCE ise kaynak kaydın 64 hex karakterli benzersiz özeti olmalıdır. İzin kaynağı ve kanıtı dışarıda tutulur. consents yalnız son kaydı gösterir. Kayıt yoksa izin varsayılmamalı. Deneme kaydı ileti gönderme yetkisi vermez.

## Yalnız imzalı temalar için Linux güncellemesi

Önce yalıtılmış bir tema dizininde deneyin. CM_HOME web kökünün dışında ve tema diziniyle aynı dosya sisteminde olmalı. Çalışan tema ve hedef sürüm aynı yayıncıdan, aynı kimlikle imzalanmış ve katalogda onaylanmış olmalı. Var olan tema dosyaları önceki imzalı sürümle eşleşmezse işlem durur. Diğer yazıcıları durdurun. Dizin sahibi operatör olmalı.

```bash
python3 scripts/hub/hub.py theme-update local "$OLD_DIGEST" "$NEW_DIGEST" "$THEME_ROOT"
python3 scripts/hub/hub.py theme-rollback local "$NEW_DIGEST" "$OLD_DIGEST" "$THEME_ROOT"
```

İkinci komut yalnız geri dönüş gerekirse uygulanır. THEME_ROOT tema kimliği klasörlerinin üst dizinidir. Yeni dizin hazırlanır ve Linux RENAME_EXCHANGE ile yer değiştirilir. Eski dosyalar CM_HOME/theme-backups altında saklanır. Geri dönüşte yerel yedek ve önceki imzalı sürüm aranır. Veritabanındaki tema ayarlarına yazılmaz. Twig önbelleğini yenileyip ürün, sepet ve ödeme sayfalarını ayrıca kontrol edin. PHP eklentileri bu komutla kurulamaz.

## Kabul durumu

| CM | Pilot kapsamında | Kalan doğrulama veya geliştirme |
|---|---|---|
|039|Panel renkleri, tablo, mobil kontroller, menü araması|Rol bazlı tüm ekranlar|
|040|Classic ve Modern, yeni vitrin ve ortak sayfa stilleri|Görsel regresyon referansları ve tüm ödeme durumları|
|041|Kullanıcıya göre ürün filtresi, sıralama ve sütunlar|Diğer listeler|
|042|Üç blok, önizleme, geri al ve kaydet|Tam sayfa önizlemesi ve kalıcı sürüm geçmişi|
|043|Web, CLI, cloud ortak katalog varsayılanı|Tüm kurulum yollarında yeni profil matrisi|
|044|Boş katalog ve dört ürünlü üç dil|Özgün görseller, varyant, kur ve vergi örnekleri, kontrollü kaldırma|
|045|Klavye odağı, atlama bağlantıları ve vitrin genişlik testi|Lighthouse, ekran okuyucu ve tüm ödeme akışı|
|046|Yerel v1 API, sayfalama, kapsam, imzalı kuyruk ve tekrar deneme|Mağaza işlemiyle atomik olay üretimi ve üretim altyapısı|
|047|Model bazlı CSV mutabakatı ve stok önizleme|Bilnex sözleşmesi, sipariş aktarımı ve sandbox|
|048|Tekilleştirilmiş belge olayları|Sağlayıcı, PDF, yasal onay ve kısmi iadeler|
|049|Ürün listesi, CSV ve kanal olayları|Kanal kimlik eşlemesi ve canlı sağlayıcı testi|
|050|Product JSON-LD, kaynak feed, metadata puanı, izin günlüğü|Site haritası, yönlendirmeler, kanal uygunluğu ve izin formu|
|051|Stok, ay, durum ve geçmiş para birimine göre toplam|Kâr, müşteri ve iade raporları, panel görünümü|
|052|Tema arama, manifest ve imzalı indirme|Görsel önizleme ve uzaktaki katalog|
|053|Eklenti arama ve uyumluluk kontrolü|Bağımlılık çözümü ve panelden kurulum|
|054|Yayıncı anahtarı, sahiplik ve inceleme kuyruğu|Bağımsız yetkili kullanıcılar ve denetim kaydı|
|055|İmza, özet, yol ve sürüm kontrolleri|Kötü amaçlı kod taraması ve anahtar yaşam döngüsü|
|056|Ücretsiz veya izinli indirme|Ödeme sağlayıcısı, sözleşme ve lisans süreçleri|
|057|Sürüm denetimi, hazırlama, imzalı tema güncelleme ve geri alma|PHP eklenti migration ve geri alma, bildirim|

### Kaynak dosya düzenleyicisi

PR #28 içinde Tasarım > Tema Düzenleyici, klasik veritabanı override listesinden profil bazlı dosya ağacına genişletildi. [Tema çalışma alanı rehberi](THEME_WORKSPACE.md) geçerli kullanım, kapsam ve güvenlik sınırlarını tanımlar. Admin görünümünde gündüz/gece modu ve daraltılabilir simge menüsü bulunur.
