# Faz 05 — Üç tema, ayarlar ve canlı önizleme

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 5/09  
> **İlgili ana kabul kriterleri:** AC-08, AC-09, AC-12 (tüm temalar)  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

Aynı kategori/ürün verisini kodda tanımlı üç farklı ve mobil öncelikli tema ile göstermek; owner'ın temayı güvenli biçimde seçip önizlemesini sağlamak.

## Bağımlılık

Faz 04 public Blade menü renderer'ı ve Faz 03 işletme görselleri hazır olmalı.

## Yapılacak işler

- [ ] Registry / allowlist ile yalnız `minimal`, `premium`, `cafe` tema anahtarlarını kabul et. Tema kodu güvenilir Blade layout/component dosyalarında dursun.
- [ ] `minimal`: açık, sade, liste ağırlıklı. `premium`: koyu, farklı kart hiyerarşisi. `cafe`: sıcak renkler, büyük görseller. **Yerleşimleri gerçekten farklı** kıl; yalnız CSS renk değişikliği yeterli değil.
- [ ] Üç tema da aynı normalize `BusinessMenuViewData` almalı. Veri hazırlama / tenant sorguları tema dosyasında tekrar edilmesin.
- [ ] Görünüm panelinde tema seçimi ve mevcut seçimin görünmesi. Kaydetmeden mevcut temayı değiştirmeyen, kontrol edilebilir seçim akışı.
- [ ] En az `primary_color` ve izin verilen `font_key` seçenekleri. Serbest CSS/JS/HTML, font URL'si veya script enjeksiyonunu engelle; renk ve font sunucuda allowlist/format doğrulamalı.
- [ ] Temayı kaydetmeden önce önizleme sun; **aynı public Blade renderer** kullanılsın. Önizleme güvenli owner route'unda seçili tema/ayar override'ı ile yapılabilir; sahte React tasarımını ayrı implemente etme.
- [ ] Logo, kapak, kategori/ürün içerikleri bütün temalarda aynı DB kaynaklarından gelsin. Tema geçişi ürün/sayfa verisi kopyalamaz/silmez.
- [ ] Public navigasyon ve genel layout'u Faz 06'daki sayfa bağlantıları eklenecek şekilde fazla soyutlamaya kaçmadan düzenle.
- [ ] Mobil/tablet/masaüstü responsive ve erişilebilir renk kontrastı, semantik başlıklar ve klavye kullanımı kontrolü yap.

## Test senaryoları

- [ ] `minimal`, `premium`, `cafe` ayrı tasarım özellikleriyle render ediliyor.
- [ ] Tema seçimi yalnız mevcut tenant'ı etkiler; A'nın teması B'yi değiştirmez.
- [ ] Önizleme, gerçek renderer'da sunulur; kaydetmeden public görünümü değiştirmez.
- [ ] Invalid theme/font/color değerleri reddedilir veya spec'e uygun güvenli default kullanılır.
- [ ] Tema değişiminden önce/sonra kategori, ürün ve sayfa içerik sayıları/verileri değişmez.
- [ ] Mobil ve masaüstünde boş menü, uzun ürün adı ve görselsiz ürün üç temada da bozulmaz.

## Bitiş kapısı

Üç gerçek tema + görünüm paneli + gerçek renderer ile önizleme tüm ilgili testlerden geçmeli.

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

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-05` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
