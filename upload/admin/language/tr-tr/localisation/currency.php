<?php
// Türkçe: Commerce_Module — kaynak dil anahtarları korunur.
$_['heading_title'] = 'Para Birimleri';
$_['text_success'] = 'Başarılı: Para birimleri güncellendi!';
$_['text_list'] = 'Para Birimi Listesi';
$_['text_add'] = 'Para Birimi Ekle';
$_['text_edit'] = 'Para Birimini Düzenle';
$_['text_iso'] = 'ISO para birimi kodlarının ve ayarlarının tam listesini <a href="http://www.xe.com/iso4217.php" target="_blank" class="alert-link">burada</a> bulabilirsiniz.';
$_['column_title'] = 'Para Birimi Adı';
$_['column_code'] = 'Kod';
$_['column_value'] = 'Değer';
$_['column_status'] = 'Durum';
$_['column_date_modified'] = 'Son Güncelleme';
$_['column_action'] = 'İşlem';
$_['entry_title'] = 'Para Birimi Adı';
$_['entry_code'] = 'Kod';
$_['entry_value'] = 'Değer';
$_['entry_symbol_left'] = 'Soldaki Sembol';
$_['entry_symbol_right'] = 'Sağdaki Sembol';
$_['entry_decimal_place'] = 'Ondalık Basamak Sayısı';
$_['entry_status'] = 'Durum';
$_['help_code'] = 'Varsayılan para biriminizse değiştirmeyin.';
$_['help_value'] = 'Varsayılan para biriminizin bu para birimi cinsinden karşılığı. Varsayılan para birimi için 1 olarak ayarlayın.';
$_['error_permission'] = 'Uyarı: Para birimlerini değiştirme yetkiniz yok!';
$_['error_extension'] = 'Uyarı: Para birimi eklentisi bulunamadı!';
$_['error_title'] = 'Para birimi adı 3 ile 32 karakter arasında olmalıdır!';
$_['error_code'] = 'Para birimi kodu 3 karakter içermelidir!';
$_['error_default'] = 'Uyarı: Bu para birimi varsayılan mağaza para birimi olarak atandığı için silinemez!';
$_['error_store'] = 'Uyarı: Bu para birimi %s mağazaya atandığı için silinemez!';
$_['error_order'] = 'Uyarı: Bu para birimi %s siparişte kullanıldığı için silinemez!';

// Commerce
$_['error_cm_rate'] = 'Kur geçersiz veya güncellenemedi. Son geçerli değerler korunur.';

$_['text_cm_base_rate'] = '1 birim karşılığı';
$_['entry_cm_rate_mode'] = 'Kur türü';
$_['text_cm_manual'] = 'Manuel';
$_['text_cm_tcmb_fx_buy'] = 'TCMB döviz alış';
$_['text_cm_tcmb_fx_sell'] = 'TCMB döviz satış';
$_['text_cm_tcmb_cash_buy'] = 'TCMB efektif alış';
$_['text_cm_tcmb_cash_sell'] = 'TCMB efektif satış';
$_['text_cm_ecb'] = 'ECB referans kuru';
$_['entry_cm_direct_rate'] = 'Kur (1 birim karşılığı)';
$_['help_cm_direct_rate'] = 'Manuel: 1 birimin karşılığını sabit hesaplama referansında veya geçerli başka bir dövizde girin. Otomatik: seçilen kaynaktan referans kuru alınır.';
$_['help_cm_rate_mode'] = 'Otomatik tür seçildiğinde kur hemen alınır ve genel otomatik güncelleme açıkken arka planda yenilenir.';
$_['entry_cm_quote'] = 'Karşı para birimi';
$_['text_cm_fetching'] = 'Kur kaynağından güncel değer alınıyor…';
$_['text_cm_pending'] = 'Kur kaynağına ulaşılamadı veya bu para birimi yayımlanmıyor. Seçim kaydedilebilir; son geçerli kur korunur. Kur yoksa para birimi geçici olarak pasif kalır.';

$_['text_cm_automatic'] = 'Otomatik';
$_['entry_cm_provider'] = 'Kur kaynağı';
$_['help_cm_provider'] = 'TCMB döviz satış; ECB referans kurudur, banka satış kuru değildir.';
$_['text_cm_legacy'] = 'Eski alış/efektif türü kayıtlı. Yeniden kaydettiğinizde seçilen kaynak uygulanır.';

$_['text_cm_reference'] = ' (Hesaplama referansı)';
$_['text_cm_sale'] = ' (Satış para birimi)';
$_['text_cm_schedule'] = 'Otomatik kur güncelleme';
$_['entry_cm_schedule'] = 'Günlük güncelleme saati';
$_['help_cm_schedule'] = 'Otomatik seçili kurlar günde bir kez bu saatten sonra yenilenir. Başarısız olursa son geçerli kur korunur ve yeniden denenir.';
$_['text_cm_auto_disabled'] = 'Otomatik güncelleme Sistem / Ayarlar bölümünde kapalı.';
$_['error_cm_schedule'] = 'Geçerli bir saat girin (SS:DD).';

$_['text_cm_reference_rate'] = 'Hesaplama referansı';
$_['text_cm_sale_rate'] = 'Satış kuru';
$_['text_cm_other_rates'] = 'Diğer kurlar';
$_['text_cm_cross_rates'] = '1 birim için çapraz kurlar';
$_['text_cm_saved_rates'] = 'Kayıtlı satış hesaplama kurları';
$_['text_cm_preview_rates'] = 'Kaydedilmemiş kaynak kuru önizlemesi';
$_['help_cm_cross_rates'] = 'Her karşı para biriminin kayıtlı kuru kullanılır. Mağaza para birimi vurgulanır; geçerli kur yoksa — gösterilir. Önizleme kaydedilene kadar satış fiyatını değiştirmez.';

$_['help_cm_sale_rate'] = 'Otomatik kur, 1 birimin seçili mağaza satış para birimindeki karşılığıdır. Kaydetmeden önceki değer yalnızca önizlemedir.';

$_['error_cm_partial_refresh'] = 'Bazı kurlar yenilenemedi. Geçerli kurlar güncellenir; başarısız olanlarda son geçerli kur korunur.';
