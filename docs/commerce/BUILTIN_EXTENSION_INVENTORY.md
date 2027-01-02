# Yerleşik eklenti geçiş envanteri

Kaynak: develop `3c96511b341039757bab8659f9f96045ec4886f6`, `upload/extension/opencart/admin/controller/`. 61 yönetim controller rotası. Bu liste fiziksel varlığı gösterir, etkinlik veya çalışır üretim sağlayıcısı olduğunu göstermez. Hiçbiri yalnız adına bakılarak kaldırılmadı. Kamuya dönük Commerce kimliği ve GPL kaynak atfı ayrı tutulur; iç route kimliği uyumluluk için korunur.

## api (2)

Kritik: auth, token, rate-limit ve entegrasyon sözleşmesi.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/api/coupon` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/api/reward` | İnceleme/port/deprecation kararı bekliyor |

## captcha (1)

Kritik: spam güvenliği ve erişilebilirlik; seçenekleri test et.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/captcha/basic` | İnceleme/port/deprecation kararı bekliyor |

## currency (2)

Kritik: TCMB/ECB, son geçerli kur, zamanlayıcı, kaynak hata kabulü.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/currency/ecb` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/currency/fixer` | İnceleme/port/deprecation kararı bekliyor |

## dashboard (8)

Panel içeriklerini ürünleştir; map panelden çıkarıldı, diğerleri işlevsel/permission test bekliyor.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/dashboard/activity` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/dashboard/chart` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/dashboard/customer` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/dashboard/map` | Panelden çıkarıldı; kaynak/rapor uyumluluk için tutuluyor |
| `extension/opencart/dashboard/online` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/dashboard/order` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/dashboard/recent` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/dashboard/sale` | İnceleme/port/deprecation kararı bekliyor |

## fraud (1)

Kritik: sipariş kararları ve yanlış pozitifler, sağlayıcı bağımlılığı.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/fraud/ip` | İnceleme/port/deprecation kararı bekliyor |

## module (13)

Storefront bileşeni; temadan bağımsız veri/iş mantığı, render ve düzenleme testi.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/module/account` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/banner` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/bestseller` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/blog` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/category` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/featured` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/filter` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/html` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/information` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/latest` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/special` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/store` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/module/topic` | İnceleme/port/deprecation kararı bekliyor |

## payment (4)

Kritik: ödeme tutarı, iade, tekrar/idempotency, gerçek sandbox ve callback.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/payment/bank_transfer` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/payment/cheque` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/payment/cod` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/payment/free_checkout` | İnceleme/port/deprecation kararı bekliyor |

## report (15)

Veri yetkisi ve PII minimizasyonu; rapor doğruluğu, filtre ve export.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/report/customer` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/customer_activity` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/customer_order` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/customer_reward` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/customer_search` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/customer_transaction` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/marketing` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/product_purchased` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/product_viewed` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/sale_coupon` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/sale_order` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/sale_return` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/sale_shipping` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/sale_tax` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/report/subscription` | İnceleme/port/deprecation kararı bekliyor |

## shipping (5)

Kritik: geo zone, tax, sınır/0 tarife, desi, quote/selected yöntem, carrier adapter.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/shipping/flat` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/shipping/free` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/shipping/item` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/shipping/pickup` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/shipping/weight` | Tarife önizleme eklendi; kalan kabul açık |

## theme (1)

Uyumluluk katmanı; yeni tema contract ve aktif tema seçimiyle doğrula.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/theme/basic` | İnceleme/port/deprecation kararı bekliyor |

## total (9)

Kritik: hesaplama sırası, vergi, indirim, para birimi ve toplam doğruluğu.

| Mevcut iç rota | Geçiş durumu |
|---|---|
| `extension/opencart/total/coupon` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/credit` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/handling` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/low_order_fee` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/reward` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/shipping` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/sub_total` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/tax` | İnceleme/port/deprecation kararı bekliyor |
| `extension/opencart/total/total` | İnceleme/port/deprecation kararı bekliyor |

## Kabul sırası

1. Mevcut etkinlik ve bağımlılık bilgilerini izole kurulumda tespit et.
2. İç rota, veri tabloları, layout/event ve kurulu müşteri verileri için uyumluluk planı.
3. Eklenti manifesti, explicit action izinleri, install/activate/disable/uninstall politikası; güvenilen PHP kodu full-process çalışır.
4. Özelliğe göre koru, ürünleştir, değiştir veya deprecate kararı; güvenli geçiş ve geri dönüş. Hiçbir canlı provider başarısı varsayılmaz.
