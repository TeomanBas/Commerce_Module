# Commerce_Module — değişiklik günlüğü

Bu kayıt yalnızca bağımsız Commerce_Module geliştirmelerini kapsar. Orijinal `CHANGELOG.md` kaynak referansı olarak korunur.

## Unreleased — v0.0.2 hazırlığı

- PR #30: Tema v2 ZIP paketlerinde bildirilen raster medya ve bağımsız SCSS kaynakları/derlenmiş CSS birlikte taşınır.

- PR #30: kayıtlı tema taslaklarının tek index geçişiyle toplu yayını, revision conflict ve bağımsız publishAll izni; eski workspace kayıtları lazy migration ile korunur.

- CM-040/052: standart ZIP araçlarının eklediği güvenli klasör girdileri tema yükleyicisi ve imzalı doğrulayıcıda kabul edilir; manifest dışı dizin, yol taşması, bağlantı ve yinelenen girdi reddedilir.

- CM-039–045: ayrı tema yönetimi, yalnız aktif mağaza için iç içe kaynak ağacı, boş Twig yayınlama, 10 kayıt geçmişi, v2 storefront tema ZIP yüklemesi ve sandbox render; admin kabuğu korunur.

- CM-039–045: yönetim panelinde gündüz/gece bileşenleri, profil/marka üst çubuğu ve gerçek tarayıcı regresyon denetimi.

- CM-002: Yerel PHP/Apache ve MariaDB Docker ortamı, güvenli yerel hazırlık ve kontrol betikleri; temiz kurulum doğrulaması bekleniyor.
- CM-002A: Kurulum DB host, kullanıcı ve veritabanı varsayılanları ortamdan alınır; parola otomatik doldurulmaz ve root varsayılanı kaldırılır.
- CM-003: GitHub Actions PHP syntax, Composer lock audit, izole Docker temiz kurulum, yönetim oturumu ve kalıcılık smoke kontrolleri.
- CM-003A: Twig 3.31.1 ve Symfony Filesystem 6.4.50 güvenlik güncellemesi; Composer audit ve izole Docker kurulum/giriş/kalıcılık testi başarılı.
- CM-004: Orijinal uygulama updater'a ait sürüm sorgusu, indirme ve kurulum kapatılır; salt okunur sistem güncelleme ekranı, installer route izin listesi ve doğrudan erişim regresyon testleri eklenir.
- CM-005A: Yerleşik Türkçe dil paketi hazırlığının ilk dil dosyaları (kurulumun ve mağaza çekirdeğinin tüm PHP dil dosyaları, ortak admin ve sistem güncellemeleri); kurulum için hazır yerel dil izin listesi, seed ön kontrolü ve dil anahtarı/placeholder CI doğrulaması. Türkçe henüz etkin değildir.
- CM-005B: Kalan 199 doğal PHP dil dosyası çevrildi; toplam 311 kaynak dosyasının Türkçe karşılığı tamamlandı. CI eksik PHP dosyasını artık hata kabul eder. 
- CM-005C: Türkçe varsayılanı, ortak İngilizce temel verisi ve ayrı Türkçe/Fransızca başlangıç kayıtları; web ve her iki CLI yolunda aynı veri yükleyici, seçilen dil ayarları ve var olan uygulama tablolarına temiz kurulum engeli. Üç dil tek kurulumda hazır.
- Ürün kimliği ve bağımsız GitHub Release güncelleme hedefleri netleştirildi.

- CM-006A: Değiştirilebilir merkezi ürün adı/kimliği/sürümü ve yerel marka varlıkları; ortak panel, kurulum, mağaza alt bilgi ve update status kimliği; harici kurulum promosyonu kaldırıldı; yasal bildirimler erişilebilir.

- CM-006B: Harici eklenti pazarı, hesap kaydı, reklam ve haber servisleri kapatıldı; yerel eklenti yönetimi ve ZIP kurulum yolu korunur. Eski varsayılan mağaza görselleri ayar ekranı önizlemesinde gösterilmez.

- CM-006C: Türkiye başlangıç ticari profili, TRY, Türkiye adres/kargo/vergi şablonları, `cm_` yeni kurulum varsayılanı, yerel medya ve editör kimliği, `.cmext.zip` paket kabulü ve yerleşik eklenti görünümü.

## v0.0.1 temeli (henüz yayımlanmadı)

- CM-001: Teknik README, AGENTS.md, mimari, geliştirme, yol haritası, test, güvenlik ve bağımsız yama politikaları.
- ADR-001: Bağımsız kurulum ve seçili manuel yama modeli.
- Uygulama çalışma kodu ve veritabanı henüz değiştirilmedi; ilk sürüm yayımlanmadı.

## CM-007–010 (unreleased)
- Tek KDV hariç ürün fiyatı + para birimi; mevcut vergi sınıfı, vergi/kargo menüleri, ödeme ve sepet toplamları korunur.
- Mevcut Para Birimleri ekranında manuel doğrudan kur/çapraz kur, TCMB döviz ve efektif alış/satış, ECB referans kuru; seçili otomatik kurlar için yerel Docker arka plan işlemcisi.
- Ürün detayında kaynak fiyat, kur, çevrilmiş fiyat, KDV hariç/dahil hesap özeti; sipariş kaynak fiyat kaydı.
- Kullanıcı rol şablonları, eklemeli CLI migration ve imzalı yerel güncelleme paketi doğrulaması.
- Sade kurulum başlangıcı, footer yerine yasal bilgi bağlantıları ve onaylı yerel reset.

### CM-007 – Local review follow-up
- Preview automatic rates immediately and fetch again on save, preserving last verified values when unavailable.
- Enable confirmed initial accounting-currency conversion in existing settings, with maintenance/financial-activity guards and base-aware historical rates.
- Compact product attribute translations, correct duplicate tax percentage labels, use responsive release brand images, remove legacy theme preview and redundant legal navigation; retain legal files.

- PR #24: Önceki kur düzeltmeleri uzlaştırıldı, Twig güvenlik güncellemesi, lisans kopyaları, mevcut tema seçicisinde yeni profil, sıkı arşiv ve ağırlık tarife kontrolleri, offline yedek bundle doğrulaması. Aşama 1–5 henüz kabul edilmedi.

- CM-020–025: ortak typed settings kontratı, secret-free CLI export, private veri bundle/restore ve izole DB aktarımı; yeni instance config staging, imzalı pinned release build ve offline code-only switch/rollback; sistem sağlık göstergesi ve debug opt-in. Üretim migration/dağıtım kabulü açık.

- CM-026–031: İki bağımsız manifest/ana sayfa Twig, mevcut admin tema seçimi, tipli görünüm seçenekleri, imzalı offline tema paketi ve extension manifest v1 pilotu. Tam tema editörü, PHP eklenti imza/upgrade ve marketplace açık.

- CM-032–038 pilot: sipariş ilk onay finans snapshot, transaction kilitli stok hareketleri/geri yükleme, offline onay denetimi, güncel kargo teklifi, kupon sınırları, hash onaylı stok CSV ve ödeme/sevk/iade sözleşme fixture'ları. Gerçek sağlayıcı, süreli rezervasyon, B2B ve tam yönetim/iade kabulü açık.


## Birleşik yol haritası 01–11 (geliştirme, tamamlanmadı)
- İsteğe bağlı ayrıntılı admin HTTP işlem politikası, mevcut rota yetkisi üst sınırı ve sahip grup koruması.
- Bağımsız yönetim paneli logosu; dashboard dünya haritası ve sidebar sipariş durumu göstergeleri kaldırıldı.
- Tema config/data JSON düzenleme, manifest ile paketleme, Twig public context ve izole ZIP dışa aktarma (v2).
- Kalan hedefler ve kabul sınırları: docs/commerce/COMBINED_01_11.md.
- Native SDK isteğe bağlı eklentiye ait işlem izinleri metadata doğrulaması; mevcut yerleşik eklenti envanteri.
- Ağırlık/desi tarifesi için kaydetmeden önizleme ve negatif doğrulama testleri.
- Tema editörü dosya bazlı taslak, açık yayınlama, discard, revision kontrolü ve kaydedilmiş taslakların atomik toplu yayını; canlı mağaza önizlemesi açık.
- Tema ZIP kaynak/derleme ve bildirilen raster medya taşıma; tema etkinleştirme ve yükleme arayüzleri action izinleriyle sınırlandırıldı, eski ayar ekranında da aktivasyon izni aranır.
- Tema yaşam döngüsü: özel paketlerin geri alınabilir arşivlenmesi, etkinleştirmeden geri yükleme, seçili ve yerleşik tema koruması; arşivli kimlik rezerve, kaynak geçmişi ve taslaklar korunur. Yeni işlem izinleri ve HTTP ret/başarı testleri.
- Offline taşınabilir yedek paketinde arşiv işareti korunur; yalnız bilinen boş tema lock dosyaları atlanır.
