# Faz 03 — İşletme ayarları ve medya

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 3/09  
> **İlgili ana kabul kriterleri:** AC-05, AC-16 (medya izolasyonu)  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

Owner'ın işletme profilini ve görsellerini güvenli biçimde yönetmesini sağlamak; sonraki ürün/sayfa görsellerine ortak bir storage yaklaşımı oluşturmak.

## Bağımlılık

Faz 02; host resolver, auth ve tenant veri erişimi çalışıyor olmalı.

## Yapılacak işler

- [ ] `/yonetim` içinde İşletme Ayarları ekranı: görünen ad, açıklama, logo, isteğe bağlı kapak görseli, salt okunur subdomain.
- [ ] `tenants` tablosunun `name`, `description`, `logo_path`, `cover_path` alanları kullanılsın; yeni profil tablosu gerekiyormuş gibi genişletme yapma.
- [ ] Logo ve kapak yüklemelerinde backend MIME/uzantı ve dosya boyutu sınırları uygula. JPG/PNG/WebP kabul et, SVG/script ve çalıştırılabilir dosyaları reddet. Dosya adını sunucu oluştursun.
- [ ] Laravel Storage üzerinde local disk ve production S3-compatible R2 yapılandırması kullan. Anahtarlar yalnız environment'ta bulunsun.
- [ ] Medyayı `tenants/{tenant_id}/...` altında sakla. Dosya silme/değiştirme yalnız mevcut tenant kayıtlarına göre ve güvenli path kontrolüyle yapılsın.
- [ ] Kamuya açık görsellere erişim için kullanılan URL/route stratejisi, tenant'ların birbirinin dosyasını yönetebilmesini sağlamasın. Kamuya açık menüde zaten görünmesi gereken görsellerin public erişim ihtiyacını gözet.
- [ ] Eski logonun/kapak dosyasının değiştirilmesinde bozuk referans veya kontrolsüz başka tenant dosya silinmesi olmasın.
- [ ] Panelde yükleme ilerleme/hata ve başarılı kayıt durumları anlaşılır olsun; gerekenden fazla sayfa ve ayar ekleme.
- [ ] Profil bilgilerinin kamuya açık menü için kullanılacağı ortak bir okuma/veri hazırlama noktası belirle; public UI Faz 04'te bağlanacak.

## Test senaryoları

- [ ] A sahibi adı/açıklamayı değiştirir; B işletmesinin alanları etkilenmez.
- [ ] Logo/kapak yükleme, yenileme ve silme/yerine koyma akışları doğru dosya path'leri üretir.
- [ ] SVG, sahte MIME ve büyük dosyalar reddedilir; sunucuda doğrulama testleri vardır.
- [ ] A sahibi B'nin medya path'ini zorlayarak değiştiremez/silemez.
- [ ] Slug değiştirilemez; frontend'den slug yollamak DB'yi etkilemez.
- [ ] Local testlerde fake storage kullanılarak dış R2 servisine bağımlılık oluşmaz.

## Bitiş kapısı

Güvenli ve tenant bazlı işletme profil düzenleme + tekrar kullanılabilir medya altyapısı hazır olmalı.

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

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-03` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
