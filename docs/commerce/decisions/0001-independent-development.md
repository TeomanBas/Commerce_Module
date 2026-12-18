# ADR-001 — Bağımsız geliştirme

Durum: Kabul edildi (2026-12-18).

## Bağlam
Commerce_Module, OpenCart 4.1.0.4 başlangıç kaynak kodu üzerinden düzenli dış senkronizasyon olmadan geliştirilecek bağımsız PHP e-ticaret uygulamasıdır.

## Karar
- Başlangıç commit'i `3b0597ec91cae3de040a63fee3834a6d910372ea`.
- Tek kurulum, bağımsız yapılandırma ve veritabanı.
- Mevcut MVC-L, extension/event ve Twig sözleşmeleri korunur; gereksinime göre kontrollü geliştirilir.
- Bağımsız main ve develop dalları; upstream remote veya toplu dış merge/rebase yok.
- Gerekli dış yamalar ayrı görev, teknik inceleme, uyarlama, test ve maintainer onayıyla alınır.
- Ürün sürümü bağımsızdır. Kaynak lisansı, telif ve üçüncü taraf bildirimleri korunur.
- Repo dokümantasyonu yalnızca teknik kapsamda tutulur.

## Sonuç
Kod ve veri uyumluluğu, bağımlılık, güvenlik yaması ve yayın süreçleri bağımsız olarak doğrulanmalıdır. Yeni mimari katmanlar ve modüller gereksinim ortaya çıktığında ayrı ADR'lerle değerlendirilir.
