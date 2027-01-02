# Tema çalışma alanı

Yönetim paneli sabit uygulama kabuğudur. Mağaza teması admin tasarımından bağımsızdır. Panelde üst çubuktan gündüz/gece görünümü ve masaüstü simge menüsü değiştirilebilir. Mobilde hamburger tuşu menüyü açar. Tercihler tarayıcıda saklanır.

## Temalar ve aktif çalışma alanı

- **Tasarım > Mağaza Temaları:** Kurulu temaları gösterir. Etkinleştir işlemi POST ve çift değiştirme yetkisiyle yürütülür, eski temanın kaynakları silinmez. ZIP yükleme otomatik etkinleştirme yapmaz. Tema seçeneklerinin eski ekranı korunmuştur.
- **Tasarım > Tema Düzenleyici:** Yalnızca o anda aktif olan mağaza temasına bağlanır. Tema seçicisi yoktur. Başka sekmede tema değişirse eski editör isteği reddedilir. Kaydedilmemiş kodu kopyalayın ve editörü yeniden açın.
- Admin paneli, PHP, veritabanı, ortam ayarları, ödeme algoritması ve yetkilendirme müşteri tema ağacına dahil değildir. Panel kabuğunun değişiklikleri yalnız kod incelemesi/commit ile yapılır.

## Dosya ağacı

```
templates/
  common/header.twig
  common/home.twig       # ana sayfa, index.php yerine gerçek MVC görünümü
  common/footer.twig
  product/               # katalog, kategori, arama, ürün detay ve kartlar
  account/               # müşteri hesap ekranları
  checkout/              # sepet, ödeme akışı görünümü
  information/           # içerik ve iletişim
  extension/<paket>/     # kurulu storefront şablonları
  sections/              # kullanıcı tarafından oluşturulan klasör örneği
assets/
  storefront.css         # yerleşik mağaza stylesheet kaynağı
  storefront.js          # yerleşik mağaza common.js kaynağı
  theme.css              # paketin ana CSS kaynağı
  custom.css
  custom.scss
  custom.js
  custom/<klasör>/...     # yeni CSS, SCSS, JS dosyaları
```

Dosya ağacı diskteki admin/çekirdek dosya ağacı değildir: aktif temanın paket kaynaklarını, mevcut mağaza görünümlerinin düzenlenebilir fallback kaynaklarını ve özel kayıtlarını birleştiren sanal kaynaktır. Herhangi bir mevcut Twig dosyası boşaltılabilir, tamamen yeniden yazılabilir ve kaydedilebilir. Yeni dosyada tam yolu girin; örneğin `templates/sections/home/promo.twig` veya `assets/custom/components/cart.scss`. Klasörler dosyayla oluşur. Yeni Twig dosyalarını mevcut bir sayfadan `{% include 'sections/home/promo.twig' %}` ile çağırın veya Twig inheritance kullanın. Yeni dosya yaratmak yeni PHP route/controller yaratmaz; yeni sunucu özellikleri kod geliştirmesi gerektirir.

Kaydet ve yayınla sonraki mağaza isteğine yansır. Boş Twig bilinçli bir boş çıktı olarak yayınlanır. Kaydedilmiş kaynakların 10 önceki sürümü dosya başına tutulur; geri alma zincirinden önceki sürüme dönülür. Varsayılan kaynağa dönmek özel kaydı kaldırır; özel yeni dosyada bu işlem dosyayı ağaçtan kaldırır. İçerik, profil, dosya ve sürüm özeti eşzamanlı düzenleme çatışmasını kontrol eder. Twig syntax/sandbox ve SCSS kontrolü kayıt öncesinde çalışır. Runtime Twig hata verdiğinde mevcut paket veya native fallback uygulanır; görsel doğruluk ve iş akışlarının işlevselliği ayrıca test edilmelidir.

SCSS entry dosyaları ayrı ayrı CSS üretir; dosya importları ve Sass modülleri kapalıdır. Ek CSS/JS/SCSS çıktıları isim sırasıyla bağlanır. Javascript tarayıcıda çalışır. Ödeme bileşenlerini yeniden tasarlarken mevcut form adları, token'lar ve ödeme sağlayıcısının istemci sözleşmeleri korunmalıdır. Editör güvenilen mağaza tasarım yöneticisine verilmelidir; HTML/JS ile storefront davranışı değiştirilebilir.

## Tema yükleme ve taşıma

Panelde tema ZIP yüklemesi sadece **v2 presentation-only** sözleşmesini kabul eder. Örnek: `sdk/examples/theme-workspace-starter/`. Örnek klasörün kendisini değil içeriğini ZIP'e alın: kökte `theme.json` olmalı. Benzersiz tema ID'si ve geçerli sürüm gereklidir. Sözleşme: [SDK](THEME_EXTENSION_SDK.md).

Arşiv doğrulanır, Twig syntax ve sandbox kontrol edilir; PHP, bildirilmeyen ikili dosyalar, mutlak/yukarı dizin yolları, bağlantılar, yinelenen, tanımsız dosyalar ve mevcut tema ID'si reddedilir. Limitler: ZIP en fazla 16 MiB (PHP upload limitleri daha düşük olabilir), 32 MiB açılmış veri, 256 KiB/dosya, 1000 Twig ve 500 asset. Normal ZIP araçlarının eklediği boş klasör kayıtları, yalnızca manifestteki dosyaların üst dizinleri ise kabul edilir. Örneğin `templates/common/` kaydı `templates/common/home.twig` bildirildiyse geçerlidir. Klasör kayıtları doğrudan diske çıkarılmaz; toplam arşiv girdisi en fazla 4502, dosya girdisi en fazla 2104 olabilir. Tema özel storage altına atomik olarak yerleştirilir. Etkinleştirme ayrı işlemdir. Paket PHP içeremez. V2 bildirilen raster medyayı ve bağımsız Sass kaynaklarını derlenmiş CSS ile taşıyabilir. Ürün görselleri ve mağaza medya yöneticisi ayrı kalır. İmzalı operatör paketleri için önceki CLI yolu da korunur.

- Paketler: `DIR_UPLOAD/theme-packages/<id>/`.
- Özel kaynak ve geçmiş: `DIR_UPLOAD/theme-workspaces/<store_id>/<theme_id>/`.
- Her iki dizin özel upload portable-backup kapsamındadır. Birlikte DB ve medya yedeği alınır; yedek öncesinde yazmalar durdurulur. Çekirdeğin güncellenmesi özel kaynakları ezmez, fakat yeni Twig veri sözleşmeleriyle uyumluluk sınanmalıdır.

## Kabul kontrolü ve açık sınırlar

CI smoke denetimi aktif olmayan temanın okunmasını/yazılmasını, tema geçişini, eski editörün reddini, iç içe Twig/include/JS, boş dosyayı yayınlama, syntax/sandbox, restore ve imzalı/özel ZIP kabul-red senaryolarını kapsar. Paket ve admin UI testlerinin gerçek çalıştırma sonucunu PR üzerinden kontrol edin. Özellikle ödeme, sepet, hesap, mobil ve iki admin modu kullanıcı kabul testinden geçmelidir. Taslak önizleme, bağımlı SCSS modülleri, tema içi medya düzenleme ve tema silme/güncelleme UI'sı bu sürümde tamamlanmamıştır. Eski DB Twig kayıtları geriye uyum için ayrı bağlantıda korunur; yeni kaynak editörü bunları değiştirmez.

## Yönetim paneli görünüm regresyonu

Gündüz/gece renkleri ortak CSS değişkenlerinden Bootstrap ve eski yönetim bileşenlerine aktarılır. Yönetim kimliği şeffaf kompakt ikon ve okunabilir metin olarak çizilir; mağaza logosu ve mağaza teması değiştirilmez. Üst çubuk profil/dil/bildirim açılır menüleri, normal/hover/focus/açık durumları, kart, form, sekme, tablo, sayfalama, uyarı, modal ve seçim kontrolleri aynı renk sözleşmesini kullanır. Zengin metin editörünün içerik tuvali mağazada yayımlanacak belgeyi temsil eder; panel çerçevesinin rengiyle aynı olmak zorunda değildir.

CI'daki `scripts/ci/admin_ui.py` gerçek izole Studio yönetim oturumunda menüdeki yetkili index rotalarını ve bulunan güvenli ekleme/düzenleme/bilgi formlarını keşfeder. Her sayfada iki renk modunu, mevcut Bootstrap sekmelerini, masaüstü ve mobil görünümü, görünür ortak bileşenlerin kontrastını ve taşmayı denetler. Kritik regresyonlar CI'ı durdurur; düşük kontrast adayları rota ve durumla raporlanır. Seçili örneklerin ekran görüntüleri Actions çıktısında tutulur. Kontrol form kaydetmez, silmez, dış sağlayıcıya bağlanmaz, gizli kimlik bilgilerini raporlamaz. Kurulu olmayan üçüncü taraf eklentileri, harici servis akışları, editörün tüm içerik stilleri ve bütün olası veri kombinasyonları ayrıca doğrulanmalıdır.


## Public tema belgeleri ve ZIP kopyası (birleşik geliştirme)
Dosya ağacındaki config.json ve data.json yalnız public tema içeriği içindir; secret/PII yazılmaz. Twig değişkenleri cm_theme_config, cm_theme_data, cm_site. V2 manifest isteğe bağlı "config":"config.json" ve "data":"data.json" bildirir. ZIP dışa aktarma kurulu tema + yayınlanmış override kaynaklarından yeni ID'li paket üretir. V2 Twig/CSS/JS/JSON yanında SCSS kaynak + compiled CSS ve bildirilen raster medyayı destekler. Editor taslağı ayrı kaydeder; açık yayınlama tek dosya için validate ve optimistic conflict kontrolü yapar. Eski live API uyumluluk için publish izniyle korunur. Gerçek storefront preview, tam tema atomik yayını ve draft taşınabilirliği ayrı kabul aşamalarıdır. Bkz. COMBINED_01_11.md.

## Toplu yayın ve kayıt geçişi

- Tüm kayıtlı taslakları yayınla düğmesi dosyaları listeler; onaylanan taslak kümesi hash'i değişmişse işlem reddedilir. Bir Twig/JSON/SCSS doğrulama hatası veya live revision çatışması hiçbir taslağı yayına almaz.
- `POST design/theme.publishAll` bağımsız action iznidir (strict gruplarda ayrıca tanımlanır), `GET design/theme.draft` ve tema modify izinleriyle kullanılır. Tekli yayın izni toplu yayın izni vermez.
- `theme-workspaces/<store>/<theme>/published.json` tek canlı index; `records/<sha256>.json` immutable özel dosyalar. İlk yazmada eski dosya başına JSON kayıtları kopyalanıp index oluşturulur; eski dosyalar değiştirilmez. Okuyan istek index'i kendi süresince sabitler. Ayrı HTTP isteklerindeki CSS/JS ve HTML için tam sürüm sabitleme henüz yoktur.
- Limitler: 2000 kayıt, 32 MiB toplu kaynak, 8 MiB tek geçmiş kaydı. Staging veya disk hatası önceki index'i değiştirmez. Başarılı yayın sonrası taslak silme hatası ayrıca bildirilir. Eski nesneleri çalışan uygulamada elle silmeyin; ileride bakım modunda offline GC geliştirilecek. Yedekte workspace ve theme-drafts dizinleri korunmalı. Eski koda dönülürse eski legacy kayıtlar görülür; son yayını kaybetmemek için tam storage/DB backup ve uyumlu geri yükleme gerekir.

## Tema medya ve Sass taşıma

- `media/` altında PNG/JPEG/WebP, en fazla 100 bildirilen dosya, 256 KiB/dosya ve 2048×2048 piksel. V2 manifest `"media":["media/hero.png"]`. Dosya adı ve raster türü doğrulanır, SVG/HTML reddedilir. Media kaynakları özel depoda saklanır; yalnız aktif temanın bildirilen raster dosyası public GET ile sunulur. Twig: `{{ cm_theme_media['media/hero.png']|e('html_attr') }}`.
- `assets/custom.scss` veya `assets/custom/.../*.scss` manifest assets listesine girer. Derlenmiş CSS `compiled/<sha256(source-path)>.css` olarak ZIP'e eklenir; panel import aynı compiler ile yeniden derleyip birebir eşleşmeyi zorunlu kılar. Tarayıcı route'u kaynak değil CSS sunar. İmzalı offline Python aracı şekil, boyut, bağımlılık yasağı ve imzayı doğrular; PHP compiler eşleşmesini panel import doğrular.
- Bu biçim yeni kod gerektirir; eski paket okuyucu SCSS/media içeren ZIP'i kabul etmez. Görsel düzenleme/çıkarma, SCSS modülleri ve dosya bağımlılıkları ayrıca geliştirilecek.

## Tema arşivleme ve geri yükleme

- Tema yöneticisinde yalnız özel kurulu paketler arşivlenebilir; Classic, Modern ve Studio gibi yerleşik profiller korunur. Herhangi bir mağazanın seçili teması önce değiştirilmelidir.
- POST `design/theme.archive` ve POST `design/theme.restore` ayrı HTTP işlem izinleridir; ikisi de mevcut design/theme ve temel tema modify yetkilerine tabidir. GET ve yetkisiz çağrılar reddedilir. Arşivleme ve geri yükleme temayı etkinleştirmez.
- `DIR_UPLOAD/theme-packages/<id>/archive.state` özel işaret dosyasıdır. Arşivli paketin kimliği rezerve kalır; ZIP ile üzerine yazılamaz. Kaynak, geçmiş, taslak ve medya korunur. ZIP export arşiv durumunu değil yayınlanan kaynakların yeni kopyasını taşır.
- Tema seçim işlemleri ve eski ayar kaydetme işlemi `theme-packages/lifecycle.lock` altında seri çalışır; arşivli temanın iki kanaldan da etkinleştirilmesi engellenir. Tek kurulum ve ortak flock destekli storage varsayılır. Offline manuel dosya/DB değişiklikleri, çok sunuculu dağıtık kilitleme ve geri dönüş eski kodu bu protokolü uygulamaz.
- Geri dönüş: önce panelden arşivli temaları geri yükleyin veya arşiv durumunu ve tüm özel storage/DB'yi yedekleyin. Önceki kod marker'ı bilmediği için arşivli paketleri seçilebilir gösterebilir. Kalıcı silme, yerinde upgrade ve medya düzenleyicisi ayrı kabul kapsamıdır.
- Offline portable backup format 2, `archive.state` dosyasını ve tema içeriğini taşır; yalnız tam yoluyla bilinen boş kurulum/yaşam döngüsü lock dosyaları aktarılmaz. Yedekleme bakım modunda yapılmalı; diğer gizli veya geçici dosyalar için mevcut ret kuralları korunur.
