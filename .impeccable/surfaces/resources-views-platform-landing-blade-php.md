---
version: 1
slug: "resources-views-platform-landing-blade-php"
primary_target: "resources/views/platform/landing.blade.php"
related_targets: ["resources/css/platform-landing.css", "resources/css/landing-demos.css", "resources/views/platform/landing", "resources/js/landing-demos.ts"]
---

# Platform ana sayfası

Mode: Persuade

Ziyaretçi işletme sahibi veya yöneticisidir. İlk işi hizmeti anlamak ve mevcut kayıt akışına geçip geçmeyeceğine karar vermektir. Ürün davranışı için `PRODUCT.md`, görsel kimlik için `docs/brand-guidelines.md` yetkilidir.

## Direction contract

**THESIS:** Masadan Ekrana, basılı QR kartıyla misafirin gördüğü menüyü tek kafe fotoğrafında buluşturur. Onaylı görsel bu yüzeyin kompozisyon hedefidir; marka değerlerinde kılavuz üstündür.

**OWN-WORLD:** Ivory metin alanı organik bir kıvrımla sıcak kafe fotoğrafına açılır. Forest vitrin ve kapanışı, Lime tarama geometrileri ve eylemleri taşır. Manrope ve Inter ile mevcut SVG logo dosyaları kullanılır.

**STORY:** Masada QR → görselli üç adım → gerçek yönetim ekranı ve örnek ürün güncellemesi → aynı Avlu menüsünün üç tema görünümü → dört kısa fayda → fotoğraflı kayıt çağrısı.

**FIRST VIEWPORT:** Sol tarafta iki satırlı büyük manşet, kavisli lime çizgi, açıklama ve iki bağlantı; sağda üst kenardan başlayan geniş fotoğraf. Masa üzerinde örnek QR baskısı, Cafe ekranlı telefon, kahve ve kruvasan okunur. Mobilde önce metin ve aksiyonlar, sonra ayrı kadrajlı ürün fotoğrafı.

**FORM:** Onaylı kompozisyon semantik Blade ve landing’e kapsamlanmış CSS ile korunur. Mevcut panel ekranı değişmez; yanındaki Flat White deneyimi, güncellemenin misafir menüsünü nasıl etkilediğini yalnızca örnek veriyle gösterir. Üç telefon mevcut tema çekimlerini kullanır; tema seçimi aynı içeriği yakından inceletir. Navigasyon ve CTA’lar gerçek bağlantılardır; QR görseli dekoratiftir.

**FINISH:** unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Referans ölçüleri

1024 × 1536 onay görselinde açılış ilk 464 px’i kaplar; kıvrım en sol noktasına yaklaşık x=395’te ulaşır. Ardından 3 adım (y≈489), Forest panel (y≈688), 3 telefon (y≈1018), fayda şeridi (y≈1240), fotoğraflı CTA (y≈1325) ve kompakt footer gelir. Bunlar oran ve görsel ritim için kontrol noktalarıdır; mobilde metin ve dokunma hedefleri için dikey akış kullanılır. Referansın pikselleri sayfaya taşınmaz.
