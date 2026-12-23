# Yol haritası

Güncel plan: [MASTER_ROADMAP.md](MASTER_ROADMAP.md) — 8 aşama, CM-012–063 (52 görev). [Mevcut durum](CURRENT_STATE.md) ve [rakip analizi](COMPETITOR_ANALYSIS.md) ile birlikte okunmalıdır.

## Tarihsel görevler — kimlikler korunur

| ID | Gerçekleşen kapsam / durum |
|---|---|
| CM-001 | Teknik proje temeli ve bağımsız geliştirme ADR |
| CM-002 / 002A | Docker/WSL kurulum, DB varsayılanı |
| CM-003 / 003A | CI, smoke, seçili dependency yamaları |
| CM-004 | Upstream updater izolasyonu |
| CM-005A–C | Yerleşik Türkçe ve çok dilli kurulum |
| CM-006A–C | Ürün kimliği, yerel paket isimleri, harici servis izolasyonu, TR profili |
| CM-007–010 | PR #22: source currency pricing, tax, rates, rol ve staged release doğrulaması; eski planlardaki tam admin/tema/eklenti/updater hedefleri bitmiş sayılmaz |
| CM-011 | PR #23: kur güvenilirliği, silme ve CI; feature dalına merged, develop'a aktarım eksik (CM-012/F01) |

Eski ROADMAP CM-007–012 başlıkları plan niteliğindeydi ve PR iş kapsamıyla çakışıyordu. Yeni CM-012 artık baz çizgisi/regresyon uzlaştırması; eski “ilk kararlı sürüm” hedefi CM-063. Eski görevler yeniden numaralandırılmaz. Sürüm ve görev ID ayrı: v0.1.x platform temeli, v0.2.x tema/eklenti platformu, v0.3.x–0.x ticaret/UI/entegrasyon artımları, v1.0.0 kabul kapıları (hedef, yayın garantisi değil). Marketplace ayrı pilot ve yayın kapısı.

Önce CM-012 kapsamında güncel develop CI ve yanlış hedefe birleşen PR #23 düzeltmeleri ayrı uygulama PR'ında çözülmeli; bu dokümantasyon PR'ı kodu değiştirmez.
