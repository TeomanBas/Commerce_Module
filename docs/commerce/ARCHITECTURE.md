# Mimari

## Başlangıç kaynak yapısı

```text
upload/
  admin/      Yönetim uygulaması: controller, model, view, language
  catalog/    Mağaza uygulaması: controller, model, view, language
  extension/  Eklenti uygulamaları
  install/    Kurulum, SQL veri setleri, yükseltme betikleri
  system/     Framework, engine, library, config ve storage
  image/      Görsel dosyalar
```

Uygulama PHP MVC-L, Twig, MySQL/MariaDB, route/loader ve event mekanizmalarını temel alır. `upload/` web root olarak kullanılır; depo kökü yayınlanmaz.

## Teknik ilkeler
- Her kurulum bağımsız uygulama, veritabanı ve yapılandırmaya sahiptir.
- Controller istek/yanıt, model veri işlemleri, view sunum, language yerelleştirme sorumluluğunu taşır.
- Yeni özellikler mevcut modül/event sözleşmelerinden yararlanır. Gereksiz soyutlama katmanları eklenmez.
- Modül bağımlılıkları, API sözleşmeleri, olay kayıtları ve veritabanı geçişleri açık biçimde tanımlanır.
- Erişim yetkileri sunucu tarafında kontrol edilir; menü gizleme yetkilendirme değildir.
- Kuruluma özgü yapılandırma, depolama ve medya uygulama sürüm dosyalarından ayrı yönetilir.
- Tema ve marka öğeleri mümkün olduğunda iş mantığından ayrılır.
- Framework, namespace ve mevcut eklenti API'si ancak kapsamı/testi belirtilen mimari kararla değiştirilebilir.

## Kaynak referansı ve bağımsızlık
OpenCart 4.1.0.4 / `3b0597ec91cae3de040a63fee3834a6d910372ea`. İhtiyaç duyulan dış düzeltmeler elle seçilir, uyarlanır ve test edilir; otomatik bir upstream entegrasyonu oluşturulmaz.

Bkz. [ADR-001](decisions/0001-independent-development.md).

## Güncel hedef mimari ve sınırlar (2026-12-21)

- [Current state](CURRENT_STATE.md): sabit develop commit, gerçek ağacın ve P0 bulguların kanıtları.
- [Platform contracts](PLATFORM_CONTRACTS.md): config/data, theme, extension, portability, update, commerce/adapter ve admin sözleşmeleri; taslak ADR, geçerli uygulama API'si değildir.
- [Master roadmap](MASTER_ROADMAP.md): bağımlılık ve kabul kriterleri.
- Yapılandırma için tek mantıksal yönetici önerilir; release varsayılanı, instance secret, DB ayarları ve medya ayrı tutulur. Tema yalnız sunum; fiyat hesaplama ve sipariş/stock core'da. Marketplace merkezi katalog servisi bağımsız mağazayı çalışma anında kendine bağlamaz.
- Mevcut upload/MVC-L/Twig/loader/event uyumluluğu korunur. Fiziksel klasör taşıma, yeni public root, API değişikliği ve migration ancak ayrı teknik karar ve test ile.
