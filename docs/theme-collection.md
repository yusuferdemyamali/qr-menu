# Menuvilla tema koleksiyonu

Misafir masa başında fiyat ve ürün görmek için QR okutur. Kapak, işletme adı ve kategoriler bu işi geciktirmemeli; görsel yoksa sayfa boş bir görsel çerçevesi göstermemeli.

## Koleksiyon

| # | Hazır tema | Saklanan anahtar | Yerleşim | Başlık / gövde |
|---|---|---|---|---|
| 01 | Canvas | `minimal` (varsayılan) | İsviçre grid'i, yatay satırlar ve ince ayraçlar | Manrope / Inter |
| 02 | Espresso | `cafe` | Sıcak kâğıt, kavurma etiketi ve fotoğraflı kartlar | Fraunces / DM Sans |
| 03 | Noir | `premium` | Mat karanlık zemin, altın detaylı fotoğraf vitrini | Playfair Display / Inter |
| 04 | Riviera | `riviera` | Numaralı dizin, terracotta vurgusu ve asimetrik Akdeniz kadrajı | Lora / DM Sans |
| 05 | Botanica | `botanica` | Yeşil yüzeyler, dairesel ürün fotoğrafları, ferah grid | Manrope / DM Sans |
| 06 | Street | `street` | Afiş başlıkları, kalın siyah çerçeve ve sarı fiyat etiketi | Barlow Condensed / Inter |
| 07 | Sakura | `sakura` | Kırmızı dizin işaretleri, kompakt satırlar ve ince çizgiler | Noto Serif / Noto Sans |
| 08 | Patisserie | `patisserie` | Pastel yüzey ve yuvarlatılmış fotoğraf vitrini | Cormorant Garamond / DM Sans |
| 09 | Azure | `azure` | Mavi dizin, ferah yatay fotoğraf kadrajları | Outfit / DM Sans |
| 10 | Bistro | `bistro` | Basılı fiyat cetveli, bordo mürekkep ve noktalı fiyat hizası | Bodoni Moda / Inter |

İlk üç tema yerinde yenilendi; diğer yedisi yeni. `theme_key` dışında ayrı bir tema ID'si veya tema tablosu yok. Migration/seeder yok, eski anahtarlar ve kaydedilmiş renk/font tercihleri yazılmadan korunur. Yeni ve boş tercihler temanın kendi paletini ve tipografisini kullanır. Geçersiz tema kaydı Canvas'a düşer.

## Uygulama

- **Katalog:** `app/Modules/Themes/ThemeRegistry.php` seçilebilir anahtarların ve varlık kimliklerinin tek yetkili listesi. Ziyaretçi, CMS sayfası ve canlı iframe normalize edilmiş tenant verisiyle Blade'den üretilir. Menü rotası `/`, QR hedefi ve tenant sınırları değişmez.
- **Stil:** `resources/css/themes/menu.css` ortak yerleşim zemini; temanın izole CSS girdisi palet, fotoğraf oranı, kategori ve fiyat kompozisyonunu taşır. Misafir yönetim paketini veya React'i almaz. Renk tercihi allowlist'ten gelir; küçük metin ve odak için ayrı kontrast rolleri kullanılır.
- **Font:** Google Fonts Latin ve Latin Extended WOFF2 yüzleri yereldir. On temanın başlık/gövde yüzleri (Manrope, Inter, Fraunces, DM Sans, Playfair Display, Lora, Barlow Condensed, Noto Serif, Noto Sans, Cormorant Garamond, Outfit, Bodoni Moda) kayıtlıdır; `sans`/`serif`/`rounded` ve jenerik `theme` (temanın özgün kombinasyonu) korunur. Seçili temanın yüzü dışında bir yüz seçildiğinde yalnızca o yüzün CSS'i eklenir. Noto'nun geniş Latin dosyaları Türkçe glifler ve Latin Extended-A korunarak daraltıldı. SIL OFL metinleri `resources/fonts/theme-collection/` ve mevcut `public/landing/fonts/` içindedir. Playfair Display, Outfit ve Bodoni Moda fiyatlarda kullanılmaz; eşleşen gövde yüzü ₺ glifini gösterir.
- **Görsel:** Orijinal tenant dosyaları yeniden yazılmaz. Menü, kart ve logo boyutuna uygun türevleri mevcut medya yollarından ister; kapak öncelikli, ekran dışı ürünler lazy ve asenkron yüklenir. Tarayıcı medyanın yerini yüklemeden önce ayırır.
- **Ürün detayı:** Ortak Blade bileşeni yalnız görüntülenebilir ürünleri alır. Ürün kartındaki HTML açılır bölümü JavaScript olmadan çalışır; küçük, bağımlılıksız JavaScript aynı bilgileri tema token'larını kullanan native dialog içinde açar.
- **Önizleme:** Görünüm ekranındaki kartlar aynı örnek işletmenin gerçek Blade önizlemelerinden alınan WebP kesitleridir. Canlı iframe işletmenin kendi içeriğini kullanır ve kaydedilmedikçe yayınlanan görünümü değiştirmez. Aynı origin, yerel font dosyalarının yüklenmesine izin verir; iframe kendi scriptlerini çalıştırmaz, panel ortak dialog davranışını bağlar. Görüntülenebilir menüsü olmayan işletmede iframe, veritabanına yazılmayan altı kategoride 24 ürünlük örnek menüyü ("Önizleme için örnek menü gösteriliyor.") gösterir; herkese açık menü etkilenmez.

## Araştırma

Görsel kopya veya referans varlığı taşınmadı. Örneklerden alınan ilkeler:

| Kaynak | Uygulanan ilke |
|---|---|
| [Framer](https://www.framer.com/blog/restaurant-website-design-examples/) · [Webflow](https://webflow.com/blog/restaurant-website-design) | Telefonun ilk ekranı işe yarasın; fotoğraf iştah uyandırırken menüye erişimi uzatmasın. |
| [Palette Burst](https://paletteburst.com/articles/restaurant-food-brand-colour-palettes) · [Color Combinations](https://colorcombinations.org/collections/cafe/) | Her swatch aynı ağırlıkta kullanılmasın: kâğıt, mürekkep ve işlevsel vurgu rolleri ayrılır. |
| [Nosh](https://www.behance.net/gallery/224114815/Nosh-Restaurant-Branding-Fine-Dining-Visual-Identity) · [Nona](https://www.behance.net/gallery/189918439/Nona-Branding-Design) | İnce çizgi ve ölçülü altın; sıcak terracotta ve zeytinin dengeli kadrajı. |
| [Norma Burger](https://www.behance.net/gallery/215588847/Norma-Burger) · [SØTT](https://www.behance.net/gallery/256081105/SOETT-branding-for-a-caf-bakery) | Grafik gücü tip silüetiyle ve boşlukla yarat; her öğeyi çerçeve içine alma. |
| [SOŌS](https://www.behance.net/gallery/234030445/SOOS-Sushi-Shop-Brand-Identity-Menu-Packaging) · [Luna Café](https://www.behance.net/gallery/245157879/Luna-Caf-Brand-Identity) | Kırmızıyı az ve kontrollü kullan; mavi/krem kontrastı ve tipografik ölçüyle hiyerarşi kur. |

Behance proje sayfalarının doğrudan isteği 403 döndürdü; kamuya açık metinlerin okuyucu çıktısı ve Behance CDN'indeki özgün proje kareleri incelendi.
