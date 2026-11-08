# Faz 07 — QR kod oluşturma ve indirme

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 7/09  
> **İlgili ana kabul kriterleri:** AC-13  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

İşletmenin sabit public menü URL'sine yönlendiren QR kodu üretmek ve PNG/SVG olarak indirilebilir yapmak.

## Bağımlılık

Faz 02 subdomain sözleşmesi ve Faz 04 public menü URL'si çalışıyor olmalı. Faz 06'nın ürün/sayfa koduna müdahale etme.

## Yapılacak işler

- [ ] Güvenilir, kurulu PHP sürümüyle uyumlu ve sunucu tarafında PNG+SVG üretebilen QR kütüphanesi seç; resmi sürüm/API uyumluluğunu kurulumda kontrol et.
- [ ] `{slug}.{BASE_DOMAIN}` değerinden sunucuda **her zaman HTTPS** public menü URL'si üret; request Host/query'den rastgele hedef URL alma.
- [ ] İşletme panelinde QR önizlemesi, public URL metni, PNG ve SVG indirme kontrolü hazırla.
- [ ] İndirme endpoint'leri owner auth + host tenant izolasyonu ile korunsun; QR'ın temsil ettiği **public menü** ise herkes tarafından açılabilsin.
- [ ] Yanıtta uygun `Content-Type` ve dosya adı; SVG çıktısı güvenilir kütüphaneden üretilmiş ve enjekte edilemeyen statik içerik olsun.
- [ ] Tenant slug değiştirilemediğinden ürün/tema/sayfa değişiklikleri QR hedefini değiştirmemeli.
- [ ] Basit QR arayüzü mobil panelde de kullanılabilir olsun. Logo üstüne gömülü QR, masa bazlı kod, analitik ve QR tasarım editörü ekleme.

## Test senaryoları

- [ ] A QR'ının data'sı `https://afirmasi.BASE_DOMAIN/`; B QR'ı kendi URL'sini içeriyor.
- [ ] PNG yanıtı gerçek PNG dosyası, SVG yanıtı geçerli SVG; uygun dosya indirme header'ları var.
- [ ] QR içeriği decoder veya manuel telefon taramasıyla doğru HTTPS hedefini açıyor.
- [ ] A owner başka tenant'ın QR indirme endpoint'i üzerinden onun panel verisine erişemiyor.
- [ ] Tema/ürün güncellemesinden sonra QR hedefi değişmiyor.
- [ ] Hiçbir harici ücretli QR API veya istatistik tracking kullanılmıyor.

## Bitiş kapısı

QR kodları iki formatta indirilebilir ve gerçek cihazla doğru menüyü açar.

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

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-07` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
