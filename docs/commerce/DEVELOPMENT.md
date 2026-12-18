# Geliştirme akışı

## Adım adım kılavuzlar
- [İlk geliştirme ortamının kurulumu ve günlük kullanım](DEVELOPMENT_GUIDE.md)
- [Ayrı klon ve Docker projesiyle PR testi](PR_TEST_GUIDE.md)
- [Sorun giderme](TROUBLESHOOTING.md)

## Dallar
| Dal | Amaç |
|---|---|
| main | İncelenmiş sürüm kaynakları |
| develop | Aktif geliştirme ve entegrasyon |
| feature/* | Yeni işlevler |
| fix/* | Hata düzeltmeleri |
| docs/* | Dokümantasyon |
| hotfix/* | Kararlı sürümdeki acil düzeltmeler |

İlk referans commit'i: `3b0597ec91cae3de040a63fee3834a6d910372ea`. Ek upstream remote veya sürekli fork senkronizasyonu yoktur.

## Yerel depo
WSL2 Debian veya uygun Linux geliştirme ortamında:

```bash
git clone --branch develop https://github.com/TeomanBas/Commerce_Module.git
cd Commerce_Module
git remote -v
git status
```

Private depo erişimi güvenli Git kimlik doğrulaması ile sağlanır. Sırlar kaynak kod veya komut geçmişine eklenmez. CM-002 yerel Docker ortamı ve kurulum adımları: [LOCAL_DEVELOPMENT.md](LOCAL_DEVELOPMENT.md). Sürüm ailelerinin gerçek kurulum doğrulaması tamamlanmadan üretim ortamı için kullanılması önerilmez.

## Görev akışı
1. GitHub Issue'da teknik amaç ve kabul kriterleri oluştur.
2. Develop dalını güncelle ve görev dalını aç.
3. İlgili dosyaları ve mevcut davranışı incele.
4. Kapsamı sınırlı değişiklik yap.
5. Diff, lint ve ilgili işlev testlerini çalıştır.
6. Develop hedefli PR oluştur; sonuç, test edilemeyen alan ve riskleri yaz.
7. Maintainer onayından sonra birleştir; sürüm işlemlerini ayrı yürüt.

```bash
git switch develop
git pull --ff-only origin develop
git switch -c feature/cm-example
# İncelenmiş görev değişiklikleri
git diff
# Örnek: yalnızca görev kapsamındaki dosyayı ekle; yolu uyarlayın.
git add -- docs/commerce/DEVELOPMENT.md
git diff --cached
git commit -m "feat: describe the change"
git push -u origin feature/cm-example
```

## AI araçları
AGENTS.md dosyası çalışma kapsamını, güvenlik sınırlarını ve test beklentilerini belirtir. Codex görevleri tek amaçlı, küçük ve ölçülebilir tutulur. Otomatik merge ve otomatik üretim dağıtımı yoktur.
