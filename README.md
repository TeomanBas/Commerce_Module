# Commerce_Module

Bağımsız kurulabilen, modüler ve genişletilebilir PHP e-ticaret uygulaması.

## Durum

Geliştirme temeli ve yerel Docker ortamı hazırlanmıştır. Yerel kurulum, mağaza ve yönetim oturumunun çalıştığı bildirildi; kapsamlı kabul testleri, otomatik testler ve bağımsız sürüm mekanizması henüz tamamlanmadı.

## Teknik temel

- PHP, Twig, MySQL/MariaDB
- MVC-L, extension ve event mekanizmaları
- Web uygulaması kökü: `upload/`
- Kaynak başlangıcı: OpenCart 4.1.0.4, commit `3b0597ec91cae3de040a63fee3834a6d910372ea`

## Hızlı başlangıç ve test

- [Adım adım yerel geliştirme kılavuzu](docs/commerce/DEVELOPMENT_GUIDE.md)
- [Bağımsız Pull Request test kurulumu](docs/commerce/PR_TEST_GUIDE.md)
- [WSL, Docker ve veritabanı sorun giderme](docs/commerce/TROUBLESHOOTING.md)

## Dokümantasyon

- [Mimari](docs/commerce/ARCHITECTURE.md)
- [Geliştirme akışı](docs/commerce/DEVELOPMENT.md)
- [Yol haritası](docs/commerce/ROADMAP.md)
- [Sürüm ve güncelleme politikası](docs/commerce/RELEASE_AND_PATCH_POLICY.md)
- [Güvenlik](docs/commerce/SECURITY.md)
- [Test stratejisi](docs/commerce/TESTING.md)
- [CI ve otomatik testler](docs/commerce/CI.md)
- [Çekirdek değişiklik kaydı](docs/commerce/CORE_MODIFICATIONS.md)
- [AI geliştirme kuralları](AGENTS.md)
- [Değişiklik günlüğü](COMMERCE_CHANGELOG.md)

Orijinal `INSTALL.md`, `UPGRADE.md` ve `CHANGELOG.md` başlangıç referansı olarak korunur. Bunlar Commerce_Module sürüm/yükseltme talimatı olarak değerlendirilmez. Orijinal otomatik güncelleme işlevi kullanılmamalıdır.

Ürün adı, bağımsız sürüm ve marka yapılandırması: [PRODUCT_IDENTITY.md](docs/commerce/PRODUCT_IDENTITY.md).

## Lisans ve kaynak

OpenCart 4.1.0.4 tabanlıdır. Kaynak lisansı GPL-3.0-or-later. [Lisans metni](LICENSE.md) ve mevcut telif/üçüncü taraf bildirimleri korunur. Kaynak referansı: https://github.com/opencart/opencart/tree/4.1.0.4.
