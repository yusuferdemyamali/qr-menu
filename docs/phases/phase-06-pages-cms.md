# Faz 06 — Sayfalar ve yapılandırılmış CMS

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 6/09  
> **İlgili ana kabul kriterleri:** AC-10, AC-11 (taslak sayfalar), AC-16 (sayfa izolasyonu)  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

Owner'a menü dışındaki tanıtım sayfalarını oluşturma/düzenleme ve aynı tema içinde yayınlama imkânı vermek; tam sürükle-bırak web sitesi editörü geliştirmemek.

## Bağımlılık

Faz 05 tema/layout ve public renderer sözleşmesi tamamlanmış olmalı.

## Yapılacak işler

- [ ] `pages` ve `page_blocks` tablolarını `main_spec.md` §7.5–7.6'ya göre oluştur. Tenant bazlı slug unique, blok page/tenant eşleşmesi ve ilişkisel kısıtları uygula.
- [ ] Sayfa CRUD alanları: `title`, `slug`, `is_published`, `show_in_navigation`, `sort_order`.
- [ ] `heading`, `text`, `image`, `gallery` blok türleri. Her türün JSON şeması ve backend validator'ı olsun. Metin plain/safe render, görsel path'leri tenant kontrollü olsun; keyfi HTML/JS çalıştırma.
- [ ] Blok oluşturma/düzenleme/silme/sıralama; basit sıralama kontrolleri yeterli. Canvas sürükle-bırak veya WYSIWYG framework ekleme.
- [ ] `/` işletmenin menüsü olarak kalsın. Sayfa URL'si `/{sayfa-slug}`; `yonetim`, auth ve sistem yolları sayfa slug'ı olamasın; slug tenant içinde unique olsun.
- [ ] Taslak sayfa public URL'de gösterilmesin (404 veya güvenli reddetme). Yayındaki sayfada yalnız doğrulanmış blok içeriği render edilsin.
- [ ] `show_in_navigation=true` ve `is_published=true` sayfalar, üç temanın uygun header/footer navigasyonunda sıralı görünsün.
- [ ] Sayfa public görünümü aynı tema kimliğini (logo, ana renk, typography, navigasyon) korusun; ayrı bir React SPA render'ı oluşturma.
- [ ] Sayfa/sıra/slug değişiklikleri ilgili tenant menü + sayfa cache'ini invalidate etsin (cache kullanılıyorsa).

## Test senaryoları

- [ ] A sahibi B'nin page veya page_block ID'sini düzenleyemez/silemez.
- [ ] Blok başka tenant sayfasına bağlanamaz; tablo/uygulama kontrolleri bunu engeller.
- [ ] `heading`, `text`, `image`, `gallery` her üç temada doğru render olur.
- [ ] `<script>` ve event handler gibi içerikler execute edilmez; tehlikeli payload güvenli escape edilir.
- [ ] Taslak sayfa direkt URL'den açılamaz; yayınlanmış navigasyon sayfaları görünür ve sıralıdır.
- [ ] Slug çakışmaları ve `yonetim` gibi reserved slug'lar reddedilir.
- [ ] Menü kök URL'si silinmez/başka sayfaya dönüştürülmez.

## Bitiş kapısı

Owner kendi sayfalarını yapılandırılmış bloklarla yönetiyor, ziyaretçi yayınlanmış sayfaları üç temada görebiliyorsa Faz 07'ye geç.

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

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-06` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
