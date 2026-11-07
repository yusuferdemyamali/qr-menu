# Faz 01 — Foundation — Uygulama iskeleti

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 1/09  
> **İlgili ana kabul kriterleri:** AC-03 (altyapı hazırlığı), AC-20 (yerel kurulumun ilk kısmı)  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

Tek bir Laravel + Inertia/React uygulamasını PostgreSQL ve Redis ile geliştirilebilir, test edilebilir bir durumda hazırlamak. Henüz tenant CRUD, ödeme veya menü modülleri yazılmaz.

## Girdiler / ön koşullar

- `main_spec.md` erişilebilir olmalı.
- Repo boşsa yeni Laravel uygulaması aç; mevcutsa kurulu yapıyı koru ve eksikleri tamamla.
- Composer/PHP/Node ve paket sürümlerinin karşılıklı uyumunu gerçek repoda doğrula; belgedeki majör sürümleri körlemesine zorlamama.

## Yapılacak işler

- [ ] Laravel 13 (uyumlu patch), resmi React starter kit, Inertia 3, TypeScript, Vite, Tailwind 4 ve shadcn/ui kurulumunu/varlığını doğrula.
- [ ] PostgreSQL bağlantısı, migration ve `php artisan test` akışı çalışır olsun; SQLite'a özgü varsayımlarla PostgreSQL kısıtlarından kaçınma.
- [ ] Redis bağlantısı ve Laravel cache/queue ayarlarını çevresel değişkenlerle yapılandır. Kullanılmayan queue worker/Horizon servislerini sırf mimari görünüm için başlatma.
- [ ] `BASE_DOMAIN`, `APP_URL`, DB/Redis, disk/R2 için konfigürasyon noktalarını `.env.example` içinde anlaşılır biçimde tanımla; gizli anahtar ekleme.
- [ ] `app/Modules/` altında ana modül sınırlarını Laravel convention'larını kırmadan hazırlayacak **minimum** dizin/namespace yaklaşımını belirle; boş sınıflarla tüm modülleri üretme.
- [ ] Ana domain için sade, işlevsel açılış ekranı hazırla. Kayıt bağlantısı bir sonraki fazda tamamlanacaksa çalışmayan CTA gösterme.
- [ ] Laravel starter'ın varsayılan herkese açık registration rotasını, tenant sözleşmesi uygulanana kadar kapalı tut; rastgele kullanıcı/tenant kaydı oluşmasın.
- [ ] Test ve frontend build için deterministik script/komutları README'ye ekle.

## Beklenen teslimatlar

- Çalışan backend + React shell; PostgreSQL migration; Redis bağlantısı; `.env.example`; ilk README.
- Basit bir smoke test ve başarılı bir frontend production build.

## Doğrulama / test senaryoları

- [ ] Temiz local ortamda bağımlılıklar kuruluyor, migration'lar çalışıyor, ana domain sayfası açılıyor.
- [ ] `php artisan test` ve frontend build komutu başarılı çalışıyor (veya açıkça raporlanan çevre engeli var).
- [ ] Gerçek secrets repoda yok. `.env.example` kopyalanarak yapılandırılabiliyor.
- [ ] Henüz tenant olmadan tenant özelliği varmış gibi davranılmıyor; kontrolsüz kayıt erişimi yok.

## Bu fazda yapılmayacaklar

Tenant resolver, slug tahsisi, menü CRUD, 3 tema, sayfa CMS, QR ve platform paneli; sonraki fazlara bırakılır.

## Bitiş kapısı

Çalışan bir temel uygulama ve tekrarlanabilir local kurulum kanıtı varsa Faz 02'ye geçilebilir.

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

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-01` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
