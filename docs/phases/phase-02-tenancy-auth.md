# Faz 02 — Tenant kaydı, subdomain ve izolasyon

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 2/09  
> **İlgili ana kabul kriterleri:** AC-01, AC-02, AC-03, AC-04, AC-16 (temel izolasyon)  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

Tek uygulamada bir işletmenin ana domainden kayıt olup kendine özel subdomain üzerinden güvenli giriş yapabildiği çok kiracılı iskeleti bitirmek.

## Bağımlılık

**Faz 01 tamamlanmış olmalı.** Tenant context kurulmadan tenant verisi tutan başka CRUD'a başlanmaz.

## Yapılacak işler

- [ ] `tenants` ve `users` tablolarını `main_spec.md` §7'deki alan/kısıtlarla tasarla. `tenant_owner` için zorunlu `tenant_id`, `platform_admin` için null ve farklı role kuralı; tek owner/tenant; kullanıcı e-postası global unique.
- [ ] İşletme kayıt formunu `BASE_DOMAIN/kayit` üzerinde uygula: işletme adı, slug, owner adı, e-posta, şifre/tekrar.
- [ ] Slug'ı 3–40 karakter, ASCII küçük harf/rakam/tire, baş/son tire yok şartıyla normalize ve doğrula; reserved slug tek allow/deny-list kaynağı; DB unique constraint.
- [ ] Tenant + owner'ı transaction içinde oluştur. Yarış durumunda DB unique hatasını kullanıcı dostu slug çakışmasına çevir; kısmi kayıt bırakma. Varsayılan tema `minimal`, `is_active=true`.
- [ ] Slug'ı kayıt sonrası değiştirmeyi engelle; URL'leri kodda domain sabitlemeden `BASE_DOMAIN` üzerinden üret.
- [ ] Güvenilir Host/Proxy yapılandırmasını yap; sadece kök domain veya `{slug}.{BASE_DOMAIN}` örüntüsü kabul edilsin. Geçersiz veya tanınmayan tenant host'u 404 dönsün.
- [ ] `spatie/laravel-multitenancy` ile request tenant çözümleme/context kur. Model query, route binding, update/delete/create ve ilişkiler için server-side tenant scope + policy stratejisini uygula; paketi otomatik veri izolasyonu varsayma.
- [ ] Owner login/logout/şifre sıfırlamayı `{slug}.{BASE_DOMAIN}/yonetim/giris` akışında çalıştır; oturumu host'a bağla. Ana domaindeki `/giris` slug alıp uygun giriş ekranına yönlendirsin.
- [ ] `/yonetim` yetki denetimi yap: owner sadece kendi subdomain'inde; platform admin tenant paneline owner gibi erişemez. CSRF, güvenli cookie, login rate limit, hashing.
- [ ] En az iki tenant ve iki owner kullanarak çapraz host/session/id erişim testlerinin temelini kur.
- [ ] Giriş sonrası sade ve gerçek panel kabuğunu oluştur; menü/ürün özellikleri için işlevsiz kartlarla sahte uygulama gösterme.

## Teknik sözleşme

```text
BASE_DOMAIN=kurgusal-domain.test
Ana domain:  /, /kayit, /giris
Tenant:      {slug}.BASE_DOMAIN/yonetim/giris
Tenant:      {slug}.BASE_DOMAIN/yonetim
```

Tenant yalnız host'tan çözülür. Kullanıcı tarafından gönderilen `tenant_id`, güvenlik kimliği olarak kullanılmaz. Laravel'in güvenilen proxy ve host ayarları üretimde ayrıca doğrulanır.

## Test senaryoları

- [ ] Başarılı kayıt = tek aktif tenant + tek owner; varsayılan tema `minimal`; ödeme adımı yok.
- [ ] Duplicate/reserved/invalid slug reddediliyor; eşzamanlı iki aynı slug kaydından yalnız biri başarılı.
- [ ] Transaction hatası orphan tenant/owner bırakmıyor.
- [ ] Tanınmayan veya hatalı host 404; yetkisiz route erişimi engelleniyor.
- [ ] A owner B paneline giriş yapamıyor; B kimliği ile sorgu/mutation yapılamıyor.
- [ ] Şifre sıfırlama, logout, rate limiting ve oturum izolasyonu testleri geçiyor.
- [ ] Root domain ve tenant domain oturumları yanlış bağlanmıyor.

## Bitiş kapısı

İki tenant birbirini göremiyorsa, kayıt/giriş güvenliyse ve tenant context testleri geçiyorsa Faz 03 başlatılır.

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

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-02` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
