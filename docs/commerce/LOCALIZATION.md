# Yerleşik diller

## Kaynak sözleşmesi

`en-gb` PHP dosyaları anahtar sözleşmesidir. Türkçe (`tr-tr`) aynı MVC-L yapısı içinde yer alır, bağımsız yüklenen bir eklenti değildir. Her yeni dil aşağıdaki dizin yapısını izler:

- `upload/install/language/<kod>/`
- `upload/admin/language/<kod>/`
- `upload/catalog/language/<kod>/`
- `upload/extension/opencart/admin/language/<kod>/`
- `upload/extension/opencart/catalog/language/<kod>/`

Kaynak dil anahtarları ve biçim parametreleri (örn. `%s`, `%d`) korunur. Teknik kod, URL, JSON ve sağlayıcı isimleri tercüme edilmez; görünen ürün kimliği merkezi ürün sözleşmesinden gelir. Üç ana dil dizininde dil simgesi bulunur. Çevirileri UTF-8 olarak kaydedin.

## Kurulum ve veri sözleşmesi

Yeni kurulumun varsayılanı Türkçe (`tr-tr`). Kurulum ekranında İngilizce ve Fransızca da seçilebilir. Seçilen dil yönetim ve mağaza varsayılanına yazılır. Üç dilin kayıtları her temiz kurulumda birlikte oluşturulur:

| Dil | language_id | Veri dosyası |
|---|---:|---|
| English | 1 | `upload/install/opencart-en-gb.sql` (ortak temel) |
| Türkçe | 2 | `upload/install/locale/tr-tr.sql` (ek dil kayıtları) |
| Français | 3 | `upload/install/locale/fr-fr.sql` (ek dil kayıtları) |

Ortak temel SQL yalnızca bir kez yüklenir. Yeni ek dil SQL dosyası yalnızca kendi diline bağlı tabloların INSERT kayıtlarını ve dil kaydını içermelidir. Ürün/kategori/durum/ülke/bölge ID'leri ile route ve SEO sorgu anahtarları aynı kalır; banner image ID'leri otomatik oluşturulur. SEO dil anahtarları seçicinin her mevcut dilden her hedef dile URL oluşturabilmesi için tüm etkin dil eşleşmelerine tamamlanır. Standart bağlantılar ve SEO URL'leri doğrulanır. Fransızca dosyası mevcut kaynak Fransızca seed'in dil satırlarından ayrıştırılmıştır; orijinal seed referans olarak korunur. Türkçe ülke adları ISO ülke kodları ve Türkçe ICU/CLDR bölge adları üzerinden oluşturulmuş, eski/özel kodlar gözden geçirilmiştir. Bölge özel adları ve Türkiye'nin 81 ili korunmuştur. Örnek Türkçe katalog içerikleri kısa örnek açıklamalardır; gerçek ürün verisi veya hukuki mağaza politikası değildir. CM-006C temiz kurulumda dil seçiminden bağımsız Türkiye ticari profilini uygular. Mağaza ayarları daha sonra değiştirilebilir; il, işletme adresi ve ticari vergi sınıfları kullanıcı tarafından belirlenir.

`InstallLanguage::ENABLED` ve `DEFAULT_CODE` tek kurulum dil sözleşmesidir. Web ve CLI aynı hazır listeyi ve seed yükleyiciyi kullanır. Kurulum için dosyalar önceden okunur; var olan uygulama tabloları saptanırsa temiz kurulum durur. Kurulumun kesilmesi halinde kısmi test DB'sini yeniden başlatmadan önce inceleyin; otomatik silme yoktur.

## Yeni dil ekleme

1. Yeni iki harfli dil/ülke kodunu ve benzersiz dil kimliğini belirle (mevcut şemanın code alanı 5 karakterdir).
2. Tüm PHP dil dosyalarını, aynı anahtar ve placeholder sözleşmesiyle oluştur; üç ana dil dizininde simgeyi ekle.
3. Kendi diline özgü SQL dosyasını oluştur; SQL'in her mantıksal kaydı diğer dillerle aynı kimlikte olmalı.
4. `php scripts/ci/check-locales.php <kod> --complete` ile doğrula; otomatik test matrisine dili ekle ve seed sözleşmesini genişlet.
5. Gözden geçirme sonrası etkin listeye ekle. Yeni varsayılan ayrıca seçilebilir.

## Doğrulama ve mevcut kurulumlar

`php scripts/ci/check-locales.php tr-tr --complete`: 311/311 PHP dil dosyasını, kaynak anahtarlarını, biçim parametrelerini, bayrakları ve ortak SQL yükleme planını kontrol eder. Docker matrisi varsayılan Türkçe/İngilizce web ve iki CLI yolunu ayrı boş DB'lerde doğrular; dil değişimi, SEO, kayıt kimlikleri ve yeniden başlatma sonrası kalıcılık sınanır.

Bu değişiklik temiz kurulum içindir. Önceden kurulmuş bir veritabanına mevcut dil kimliklerini varsayarak SQL çalıştırmayın. Var olan ürün, bilgi sayfası, mağaza ve müşteri verilerini koruyacak, dil kimliğini mevcut kayıtlardan çözen ayrı migration geliştirilmelidir. Üretim veritabanında yeniden kurulum yapılmamalıdır.

Önceden kurulmuş bir geliştirme kopyasında PHP dil arayüzünü kullanmak için önce yedek alın; yönetimde Sistem > Yerelleştirme > Diller > Ekle alanında ad `Türkçe`, kod `tr-tr`, locale `tr-tr,tr_TR.UTF-8,tr_TR,tr`, eklenti boş, durum etkin seçilebilir. Mevcut dil yönetimi yeni dil için mevcut içeriği kopyalar; özel içerikleri otomatik olarak Türkçeye çevirmez. Sistem ayarlarında admin ve mağaza varsayılanı ayrıca seçilir. Bu işlem temiz kurulum seed'ini çalıştırmaz. Mevcut kurulumda toplu sistem verisi yerelleştirme migration'ı ayrı test gerektirir.

Yerel test: [CI.md](CI.md), [PR_TEST_GUIDE.md](PR_TEST_GUIDE.md).

## Türkiye ticari profili (temiz kurulum)

- Türkiye (ID 215), 81 mevcut il, il seçimi kurulumu yapan işletmeye bırakılır (zone_id=0), Europe/Istanbul, cm/kg ve Türkiye adres formatı. İlçe/şehir adres alanından girilir.
- TRY (Türk Lirası) tek etkin başlangıç para birimidir: değer 1.00000000, 2 ondalık, ₺; Türkçe dil dosyası ondalık virgül ve binlik nokta kullanır. USD/EUR vb. istenirse gerçek kur ve değerle para birimi ekranından eklenir. Eski USD bazlı örnek kurlar yüklenmez; otomatik kur güncellemesi ilk kurulumda kapalıdır. ECB sağlayıcısı seçilebilir olarak kalır.
- Türkiye kargo ve vergi coğrafi bölgeleri, adres biçimi, KDV %1/%10/%20 oran ve sınıf şablonları. Kaynak: [GİB KDV oranları kararı](https://cdn.gib.gov.tr/api/gibportal-file/file/getFileResources?objectKey=arsiv%2Fyardim-kaynaklar%2Fyararli-bilgiler%2Fkdv-oranlari.pdf). Demo ürünlere gerçek vergi sınıfı otomatik atanmaz ve sabit UK Eco Tax kaldırılır. Bu şablon, ürün bazında vergi danışmanlığı veya üretime hazır vergi yapılandırması değildir; oran, istisna, matrah ve uygulanacak ürün grubu mağaza açılmadan önce doğrulanmalıdır.
- Varsayılan mağaza adı Mağazam, yönetici görüntülenen adı Mağaza Yöneticisi. İşletme adresi ve telefon boş; gerçek işletme verisi girilmelidir. İlk yönetici e-postası kurulum formundan alınır. Demo ürünlerin sayısal fiyatları örnek TL değerleridir, döviz dönüşümü veya gerçek fiyatlandırma değildir.
- Yeni kurulum web/CLI varsayılan tablo ön eki `cm_`; özel ön ek düzenlenebilir. Önceki `oc_` tabloları veya mevcut `cm_` tabloları bulunursa kurulum durur. Mevcut `DB_PREFIX`, tablo adları, kullanıcılar ve ticari veriler değiştirilmez.
