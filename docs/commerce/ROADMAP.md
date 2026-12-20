# Yol haritası

Sürüm numaraları plan hedefleridir; bir sürüm yalnızca kabul testleri tamamlandıktan sonra yayımlanır.

| Görev | Hedef |
|---|---|
| CM-001 | Teknik proje temeli, AGENTS.md ve dokümantasyon |
| CM-002 | Yerel Docker/WSL2 ortamı ve ilk temiz kurulum |
| CM-003 | CI, lint, temel smoke ve test altyapısı |
| CM-004 | Orijinal güncelleme bağlantılarının ve download/install route'larının devre dışı bırakılması |
| CM-005 | Yerleşik Türkçe: install, admin, catalog, yerleşik eklenti dilleri ve SQL verisi |
| CM-006 | Merkezi ürün kimliği, görünür marka/logo/metinler, ürün tanıtım ve README içerikleri, sürüm bilgisi ve lisans ekranı |
| CM-007 | Yönetim paneli, menü ve sunucu tarafı yetkilendirme |
| CM-008 | Mağaza teması, responsive arayüz ve tema sözleşmesi |
| CM-009 | Eklenti, event, API ve entegrasyon sözleşmeleri |
| CM-010 | Kurulum paketi, bağımsız migration ve Commerce_Module GitHub Releases tabanlı panel güncelleme sistemi |
| CM-011 | Güvenlik, performans, yedek/geri yükleme ve regresyon |
| CM-012 | İlk kararlı sürüm paketi ve yayın kontrolü |

## Sürüm hedefleri
- v0.0.1: Proje temeli
- v0.0.2: Tekrarlanabilir çalışma/test ortamı
- v0.1.0: Bağımsız sistem kimliği ve yerelleştirme
- v0.2.0: Yönetim paneli
- v0.3.0: Mağaza arayüzü
- v0.4.0: Modüller ve entegrasyonlar
- v0.5.0: Kurulum ve yükseltme
- v1.0.0: Kararlı sürüm

CM-001–004 temel kurulum, CI ve eski güncelleme yolunun kapatılması kapsamındadır. CM-005 yerleşik çok dilli kurulum ve CM-006B harici servis izolasyonu ayrı PR'larda doğrulanır; CM-006A merkezi ürün kimliği develop'dadır. CM-007 ve sonraki görevler, önceki PR'ların kabulü ve testlerinden sonra başlar. Eski bir kurulumun veri yerelleştirme migration'ı ve bağımsız güncelleme paketi ayrı işlerdir. İlgili Issue'lar görevler başladıkça açılır. Güvenlik ve testler her aşamada yürütülür, son aşamaya bırakılmaz.
