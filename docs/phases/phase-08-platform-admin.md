# Faz 08 — Merkezi platform yönetimi ve pasife alma

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 8/09  
> **İlgili ana kabul kriterleri:** AC-14, AC-15  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

Platform yöneticisinin ana domainde işletmeleri görüntüleyip aktif/pasif yapabilmesini sağlamak; owner yönetim alanı ile platform admin yetkilerini ayırmak.

## Bağımlılık

Faz 02 tenant + rol altyapısı ve Faz 04 public menü route'u çalışıyor olmalı; önceki fazlar regressionsız kalmalı.

## Yapılacak işler

- [ ] Ana domainde `/admin` korumalı platform admin giriş/panel akışını uygula. Platform admin kaydı **public form ile açılamaz**; korumalı CLI/seed mekanizması kullan.
- [ ] Kullanıcı rol denetimini sunucuda yap: `platform_admin` yalnız root domain platform paneli; `tenant_owner` yalnız kendi tenant paneli. Cross-role login/route ulaşımı engellensin.
- [ ] İşletme listesi: isim, slug, oluşturulma tarihi, aktif/pasif. İşletme detayı: temel bilgiler, public URL. Ayrı fatura/analitik ekranı üretme.
- [ ] Admin yalnız işletmeyi aktif/pasif yapabilsin; owner impersonation, içerik CRUD, otomatik personel yetkisi ekleme.
- [ ] Pasif işletmenin public menü ve yayınlanmış sayfaları nötr 'geçici kullanılamıyor' ekranı/yanıtı göstersin. Tenant owner içerik yönetimi erişimi kapansın; API write ve preview dahil.
- [ ] Tekrar aktif etme içeriği, dosyaları ve slug'ı değiştirmesin. Tenant durumu kontrolü request başlangıcında güvenilir olsun; varsa cache pasif işletme içeriğini sunmasın.
- [ ] Bilinmeyen tenant yine 404 dönsün; pasif işletme durumunu bilinmeyenle karıştırma.
- [ ] Sonuç/başarısız durum mesajları yetkisiz kullanıcıya işletme verisini sızdırmasın.

## Test senaryoları

- [ ] Platform admin işletme liste/detayı ve aktif/pasif butonuna erişir; tenant owner erişemez.
- [ ] Platform admin tenant paneline owner gibi girmez; içerik düzenleyemez.
- [ ] Pasif tenant public menü/sayfa yayınlamaz; owner girişli oturumla bile içerik yönetemez.
- [ ] Pasif tenant tekrar açılınca tüm ürün, kategori, sayfa, tema ve medya ilişkileri korunur.
- [ ] Başka tenant A'nın pasifliğinden etkilenmez.
- [ ] Public admin registration yoktur; CLI/seed ile admin yaratma korumalıdır.

## Bitiş kapısı

Platform admin ile tenant owner yetkileri kesin ayrılmış, pasif/aktif döngüsü veri kaybı olmadan çalışıyor olmalı.

## Bütün fazlarda geçerli kurallar

- `main_spec.md` ürün ve teknik kapsam için **tek doğruluk kaynağıdır**. Bu dosya ile çelişen veya eksik görünen bir konu çıkarsa gereksiz özellik icat etme; minimum güvenli çözümü seç ve sapmayı raporla.
- Mevcut repoyu, testleri, migration'ları, route'ları ve paket sürümlerini **önce incele**. Varsa çalışan uygulamayı yeniden kurma; onaysız büyük refactor yapma.
- Yalnız bu fazın kapsamını uygula. Sonraki fazın özelliğini, placeholder panelini, modelini veya servisini peşinen ekleme; yalnız açıkça belirtilmiş bağımlılık hazırlıklarını yap.
- **Kesin kapsam dışı:** Ödeme, abonelik, paket, kota, faturalandırma, sipariş/sepet, POS, masa bazlı QR, analitik, çoklu personel/şube, özel domain, çoklu dil, sürükle-bırak editör, microservice.
- Kullanıcıdan gelen `tenant_id` değerini yetki kaynağı kabul etme. Tenant sorguları, ilişkiler, mutation ve önbellek için sunucuda tenant bağlamı uygula.
- Backend doğrulama ve authorization zorunludur. UI denetimleri güvenlik sınırı değildir.
- Var olan çalışan davranışı koru. Gerekliyse kapsamın gerektirdiği küçük, güvenli migration'lar yap.
- Faz sonunda ilgili otomatik testleri çalıştır; çalıştırılamayan komut ve nedeni açıkça yaz. **Test edilmediği halde başarılı olduğunu iddia etme.**
- Her fazın sonunda: değişen dosyalar, migration'lar, test komutları/sonuçları, doğrulanan kriterler, açık riskler ve bir sonraki faz için notları kısa raporla.

## Coding agent'a görev olarak ver

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-08` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
