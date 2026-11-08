# Faz 04 — Kategori, ürün ve temel public menü

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 4/09  
> **İlgili ana kabul kriterleri:** AC-06, AC-07, AC-11 (ürün/kategori), AC-12 (temel renderer)  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

İşletmenin kategorilerini/ürünlerini yönetebilmesi ve ziyaretçinin giriş yapmadan sunucuda render edilen temel menüyü görebilmesi.

## Bağımlılık

Faz 03 (medya altyapısı) ve Faz 02 (tenant isolation) tamamlanmış olmalı.

## Yapılacak işler

- [ ] `categories` ve `products` tablolarını `main_spec.md` §7.3–7.4'e uygun migration ile oluştur; `tenant_id` mandatory, FK/index/decimal fiyat kısıtı ve tenant-kategori eşleşmesi sağla.
- [ ] Yönetim panelinde kategori CRUD: isim, görünürlük, sıralama. Ürünü olan kategori silinirse güvenli validasyon hatası göster; cascade silme yapma.
- [ ] Ürün CRUD: kategori, isim, açıklama, TRY fiyat, görsel, görünürlük, tükenmişlik, sıralama. UI'da kategori/ürün işlemlerini mümkün olduğunca aynı Menü Yönetimi alanında yap.
- [ ] Sunucuda `price >= 0`, numeric/decimal ayrıştırma, aynı tenant kategorisi ve görsel doğrulaması uygula. Negatif veya başka tenant kategorisine bağlı ürün kabul etme.
- [ ] `is_visible=false` ürünü public menüden tamamen gizle; `is_available=false` ürün public menüde 'Tükendi' gibi bilgiyle görünsün.
- [ ] Görünmez kategorinin ürünlerini public menüde hiç gösterme. Kategori ve ürün sıralaması kalıcı olsun.
- [ ] `{slug}.{BASE_DOMAIN}/` üzerinde Laravel Blade SSR ile sade **temel** menüyü render et. `BusinessMenuViewData` benzeri normalize servis çıktısını kullan; React hydration mecburi olmasın.
- [ ] Public menüde işletme adı/logo, görünür kategori/ürün, açıklama, fotoğraf/placeholder, TRY biçiminde fiyat, temel meta ve boş menü durumu göster.
- [ ] Eager loading ile N+1'i engelle; menu cache tercih edilirse tenant bazında anahtar ve mutation invalidation uygula (nihai performans Faz 09'da da doğrulanır).
- [ ] Kategori/ürün create/update/delete ve sıralama endpoint'leri yalnız mevcut tenant kaydı üzerinden çalışsın.

## Test senaryoları

- [ ] İki ayrı tenant aynı isimli kategori/ürün oluşturabilir; veri karışmaz.
- [ ] Başka tenant category/product ID'siyle GET/PUT/DELETE veya kategori eşlemesi erişilemez.
- [ ] Kategori silme kuralı ürünlü kategoride reddedilir.
- [ ] Negatif fiyat, geçersiz kategori, uygunsuz görsel server-side reddedilir.
- [ ] Gizli kategori/ürün public HTML'de bulunmaz; tükenen ürün 'Tükendi' gösterir.
- [ ] Ürün yoksa boş durum vardır; demo ürün üretilmez.
- [ ] Sıralama kalıcıdır; public menü doğru sıradadır; fiyat Türkçe gösterilir.
- [ ] Public menü JS kapalıyken de okunur; N+1 kontrolü geçer.

## Bitiş kapısı

İşletme gerçek ürünleri girip subdomain'inde temel menüyü yayınlayabilmeli. Üç temanın geliştirilmesi **henüz başlamaz**.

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

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-04` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
