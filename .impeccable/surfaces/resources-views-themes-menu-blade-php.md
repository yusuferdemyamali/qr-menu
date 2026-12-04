---
version: 1
slug: "resources-views-themes-menu-blade-php"
primary_target: "resources/views/themes/menu.blade.php"
related_targets: ["resources/views/themes/page.blade.php", "resources/css/themes", "resources/js/pages/themes/index.tsx"]
---

# İşletmenin QR menüsü

Mode: Operate (misafir, masa başında kategoriye geçip ürün ve fiyatı karşılaştırıyor).

## Direction contract

**THESIS:** İlk ekran menüye aittir, bir rezervasyon sitesine değil. Başlık işletmeyi tanıtır; kategori ve ilk fiyatlar hemen ardından gelir.

**OWN-WORLD:** Her menü ayrı bir basılı menü geleneği gibi hazırlanır. Renk rolleri ortak; çizgi ve boşluk ritimleri, kapak, kategori dizini ve fiyat yerleşimi ayrı. Karanlık Noir'da düz yüzey ve altın, diğerlerinde verilen kâğıt/mürekkep renkleri.

**STORY:** İşletmeyi tanı → kategoriye dokun → ad, fiyat ve varsa açıklamayı tara → gerekirse ürün detayını aç. Büyük fotoğraf, içerik, porsiyon başına kalori ve alerjen etiketleri yalnız bilgiler mevcutsa gösterilir; fotoğraf yoksa boş çerçeve çıkmaz.

**FIRST VIEWPORT:** 390 px'de kompakt işletme künyesi, varsa sınırlı yüksekliğe sahip kapak, tam dokunma alanlı kategori bağlantıları ve ilk ürün. 1280 px'de aynı okuma sırası korunur, farklı kolon veya asimetriler daha geniş alandan yararlanır.

**FORM:** Brief sabit: Canvas İsviçre listesi, Espresso kavurma etiketi, Noir fine-dining vitrini, Riviera asimetrik dergi, Botanica dairesel tabak grid'i, Street sokak afişi, Sakura Japon dizini, Patisserie pastane vitrini, Azure yatay sahil kompozisyonu, Bistro basılı fiyat listesi. Detay mobilde alttan ve geniş ekranda ortadan açılır; aktif temanın yüzeyini, köşelerini ve tipografisini kullanır. Ziyaretçi menüsü React içermez; ortak dialog etkileşimi yüklenmezse ürün detayı HTML içinde açılır.

**FINISH:** unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
