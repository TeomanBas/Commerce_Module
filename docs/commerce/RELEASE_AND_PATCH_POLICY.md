# Bağımsız sürüm ve yama politikası

## Sürümleme

Commerce_Module kendi MAJOR.MINOR.PATCH sürüm numaralarını kullanacaktır. Başlangıç uyumluluk referansı OpenCart 4.1.0.4'tür; mevcut VERSION sabiti ve eklenti kontrolleri ayrı bir teknik görevle değerlendirilmeden değiştirilmez. Git tag'leri yalnızca doğrulanmış ürün sürümleri için oluşturulur.

Orijinal OpenCart updater, resmi yükleme paketlerini mevcut dosyaların üzerine yazabilir ve veritabanı yükseltme işlemleri uygulayabilir. Bu nedenle kullanılmaz. CM-004 ile admin tool/upgrade menüsü ve download/install backend davranışı incelenip güvenli biçimde devre dışı bırakılır. Sadece menü gizlemek yeterli değildir.

## Seçili dış yama süreci
1. Kaynak sürüm, resmi commit/PR veya güvenlik duyurusu ve etkilenen bileşeni belirle.
2. Kendi kodumuzun etkilenip etkilenmediğini, bağlı değişiklikleri ve veri şemasını incele.
3. Görev dalında yalnızca gerekli değişiklikleri uyarlayarak uygula. Otomatik Sync fork, upstream remote veya toplu sürüm merge/rebase yoktur.
4. İlgili hatanın çözüldüğünü ve regresyon olmadığını izole ortamda doğrula.
5. PR'a kaynak URL ve commit, etki, test, uyumluluk ve geri dönüş notunu ekle.
6. Maintainer onayı ve uygun sürüm kontrolünden sonra paketle.

## Yükseltme hedefi
Doğrulanmış sürümden paket üretilecek. Paket bütünlüğü/imza doğrulaması, sürüm uyumluluğu, bakım modu, dosya ve veritabanı yedeği, kontrollü migration, smoke test ve kod/veri geri dönüşü birlikte tasarlanacaktır. Üretim kimlik bilgileri ve kullanıcı verileri sürüm paketine dahil edilmez. Otomatik updater henüz geliştirilmedi.

## Harici yama kayıtları
| Kaynak / commit | Etkilenen bileşen | Karar | Test / sürüm |
|---|---|---|---|
| — | — | Henüz dış yama uygulanmadı | — |
