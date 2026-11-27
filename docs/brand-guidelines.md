# Menuvilla — Brand Guidelines

> **Yeni nesil menü**  
> Kurumsal kimlik ve dijital tasarım sistemi · v1.0 · 27 Kasım 2026

Bu belge Menuvilla'nın platform ana sayfası ve platforma ait arayüzleri için tasarım referansıdır. Kullanıcının onayladığı marka kararları kesin; bunları uygulanabilir kılan ölçüler, yardımcı token'lar ve hareket standartları v1.0 tasarım kararlarıdır. Uygulama kodunda henüz değişiklik yapılmamıştır.

## 1. Marka temeli

| Başlık | Karar |
|---|---|
| Marka adı | Menuvilla |
| Logo yazımı | `menuvilla` (küçük harf) |
| Slogan | **Yeni nesil menü** |
| Ürün | Kafe ve restoranlar için QR kodla erişilen dijital menü ve işletme tanıtım sayfası SaaS'ı |
| Hedef kitle | Her ölçekte kafe ve restoran işletmesi |
| Hedef pazar | Önce Türkiye, ileride global |
| Karakter | Yenilikçi, güvenilir, samimi, sade, enerjik ve premium |
| Görsel yaklaşım | Fresh Tech; minimalist ama yaratıcı ve interaktif |
| Ana görünüm | Açık renkli, ferah; koyu Forest bölümleri kontrollü kullanılabilir |

**Konumlandırma:** İşletmelerin kendi dijital menülerini ve tanıtım sayfalarını kolayca yayınlayıp güncel tutabileceği modern restoran teknolojisi platformu.

**Marka vaadi:** İşletmenizin tarzını yansıtan, kolay erişilen ve kolay güncellenen bir dijital menü deneyimi.

Marka, bir restoran veya yemek sipariş uygulaması gibi değil, gastronomi sektörüne hizmet eden bir teknoloji ürünü gibi görünmelidir. Premium görünüm küçük işletmeleri dışlamamalıdır.

## 2. Logo sistemi

Seçilen ana logo: küçük harfli `menuvilla` wordmark, sol üstte üç lime ışın, altta italik slogan ve lime kavis. Slogansız wordmark, navigasyon gibi dar alanlarda kullanılır. **Digital Scan**, QR tarama köşeleri içindeki geometrik M sembolüdür; favicon ve kare marka ikonlarında kullanılır. Ana wordmark yerine zorunlu olarak bu sembol konulmaz.

### 2.1. Kaynak dosyalar

Mevcut `menuvilla-logo-favicon.zip` paketindeki dosyalar kaynak kabul edilir. SVG logolar font veya raster bağımlılığı olmayan vektör yollarıdır. Logo harfleri referanstan vektörleştirildiği için Manrope ile yeniden yazılarak değiştirilmemelidir.

| Dosya | Kullanım |
|---|---|
| `logo-primary.svg` | Açık zeminde sloganlı logo |
| `logo-wordmark.svg` | Açık zeminde slogansız logo; navbar için varsayılan |
| `logo-primary-dark.svg` | Koyu zeminde sloganlı logo |
| `logo-wordmark-dark.svg` | Koyu zeminde slogansız logo |
| `icon-digital-scan.svg` | Açık zeminde şeffaf Digital Scan sembolü |
| `favicon.svg` | Koyu Forest zeminli tarayıcı simgesi |
| `favicon.ico` | 16/32/48 px tarayıcı uyumluluk dosyası |
| `favicon-16x16.png`, `favicon-32x32.png`, `favicon-48x48.png` | Raster favicon alternatifleri |
| `apple-touch-icon.png` | 180 × 180 px |
| `icon-192.png`, `icon-512.png` | Kare ikon ihtiyaçları; PWA geliştirmesi anlamına gelmez |
| `logo-primary.png`, `logo-wordmark.png` ve `*-dark.png` | SVG desteklenmeyen ortamlar |
| `icon-digital-scan.png` | Raster sembol |

### 2.2. Kullanım kuralları

- Açık zeminde Forest wordmark; koyu zeminde Ivory wordmark varyantı kullanılır. Favicon kendi koyu zeminli sürümünü korur.
- Logo en-boy oranı korunur; esnetme, döndürme, gölge, kontur veya rastgele renklendirme yapılmaz.
- Logo etrafındaki boşluk en az logonun yüksekliğinin %20'si olmalıdır; bu alanın içine başka metin/ikon girmemelidir.
- Önerilen minimum genişlik: sloganlı logo 180 px, slogansız logo 112 px. Navbar için başlangıç değeri 144–160 px; mobilde 124–144 px. Slogan dar alanda okunmuyorsa slogansız dosyaya geçilir.
- Kare sembol normal UI kullanımında en az 24 px; favicon için özel 16/32 px dosyaları kullanılır. Favicon gerçek bir QR kod değildir; taranabilir QR yerine kullanılmaz.
- Arka planla karışan fotoğraflar üzerinde logo doğrudan kullanılmaz; kontrast sağlayan düz yüzey tercih edilir.
- Logo bağlantısının erişilebilir adı `Menuvilla — Ana sayfa` olabilir. Aynı adı tekrar eden metin varsa dekoratif görsel için boş `alt` kullanılır.

### 2.3. Önerilen entegrasyon

Dosyalar platforma ait statik asset dizininde tek kaynak olarak tutulur (öneri: `public/brand/`); dosya isimleri korunur. Repo yapısına göre yol uyarlanabilir. Platform favicon referansları örneği:

```html
<link rel="icon" href="/brand/favicon.ico" sizes="any">
<link rel="icon" href="/brand/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/brand/apple-touch-icon.png">
```

Varlıkların platform layout'unda yüklenmesi tenant public temalarının kendi kimliğini zorla değiştirmemelidir.

## 3. Renk sistemi — Fresh Tech

### 3.1. Ana palet

| Renk | HEX | Görev |
|---|---|---|
| Forest | `#18251C` | Ana metin, logo, koyu yüzey, CTA metni |
| Lime | `#C5F36B` | Ana aksiyon, seçili durum, dekoratif vurgu |
| Ivory | `#F7F8F2` | Varsayılan sayfa arka planı |
| Sage | `#68736C` | İkincil metin, açıklamalar |
| White | `#FFFFFF` | Kart ve içerik yüzeyi |

Kullanım dağılımı önerisi: açık nötr yüzeyler %70–80, Forest %15–20, Lime %5–10. Bu oranlar her ekranda zorunlu değildir. Lime dikkat çekmesi gereken alanlarda kullanılmalı, tüm sayfayı kaplamamalıdır. Koyu bölümler Forest ile oluşturulur; saf siyah ana marka rengi değildir.

### 3.2. Yardımcı token'lar (v1.0)

Bunlar yeni ana marka renkleri değil, etkileşim ve erişilebilirlik için türetilmiş uygulama değerleridir.

| Token | Değer | Kullanım |
|---|---|---|
| `accent-hover` | `#B5E655` | Lime CTA hover |
| `accent-active` | `#A8D94D` | Lime CTA basılı |
| `border` | `#DCE2D8` | Dekoratif ayırıcı / kart çerçevesi |
| `control-border` | `#68736C` | Alan sınırının işlevsel olarak gerekli olduğu yerde |
| `muted-surface` | `#EDF1E7` | Nötr etiket / hover yüzeyi |
| `inverse-muted` | `#D1DAD0` | Forest üzerindeki ikincil metin |
| `success` | `#246B43` | Başarılı durum metni / ikon |
| `warning` | `#854D0E` | Uyarı metni / ikon |
| `danger` | `#B42318` | Hata ve yıkıcı işlem metni / ikon |

Digital Scan asset'lerinde görülen `#527B60`, `#DDF7A5`, `#A8B9A9` tonları ikonun katmanlarıdır; genel arayüz paletine otomatik olarak eklenmez.

### 3.3. Kontrast

Ana palet için hesaplanan yaklaşık kontrast oranları:

| Ön plan / zemin | Oran | Karar |
|---|---:|---|
| Forest / Ivory | 14.89:1 | Ana metin |
| Forest / White | 15.91:1 | Ana metin |
| Forest / Lime | 12.43:1 | Ana CTA |
| Sage / Ivory | 4.62:1 | Normal metin; opacity düşürme |
| Sage / White | 4.93:1 | Normal metin; opacity düşürme |
| Sage / Forest | 3.22:1 | Normal metinde kullanma |
| White / Lime | 1.28:1 | Kullanma |
| Lime / Ivory | 1.20:1 | Metin ve tek başına işlevsel sınır olarak kullanma |

Hedef: normal metinde en az 4.5:1, büyük metinde ve gerekli işlevsel UI sınırlarında en az 3:1. Forest zemin üzerindeki ikincil metinde `inverse-muted` kullanılır. Lime CTA'larda Forest metin; açık zemin üzerinde Lime yalnızca dekoratif veya yeterli kontrastlı başka bir işaretle birlikte kullanılır. Renk tek başına hata, başarı veya seçili durum belirtmemelidir. Tüm gerçek kombinasyonlar ve durumlar entegrasyon sırasında test edilmelidir.

## 4. Tipografi

| Rol | Font | Ağırlık |
|---|---|---|
| Başlık / display | Manrope | 600, 700, 800 |
| Gövde ve UI | Inter | 400, 500, 600, 700 |
| Logo | Vektör asset | Fontla yeniden yazılmaz |

Başlıklarda Manrope 700–800; gövdede Inter 400; buton/etiketlerde Inter 500–600 kullanılır. Türkçe karakterleri destekleyen Latin ve Latin Extended alt kümeleri dahil edilmelidir. Fontlar yerelde WOFF2 olarak servis edilebilir; yalnızca kullanılan ağırlıklar yüklenir, `font-display: swap` kullanılır. Font dosyaları ve lisansları bu belgede paketlenmemiştir. Sistem sans-serif fallback tanımlanır.

### 4.1. Ölçek

| Stil | Mobil → geniş ekran | Line height | Ağırlık |
|---|---|---|---|
| Hero / display | 40 → 72 px | 1.05–1.12 | 800 |
| H1 | 32 → 48 px | 1.15 | 800 |
| H2 | 28 → 40 px | 1.20 | 700 |
| H3 | 22 → 28 px | 1.30 | 700 |
| H4 | 18 → 20 px | 1.35 | 600–700 |
| Lead | 17 → 20 px | 1.55 | 400 |
| Body | 16 px | 1.60 | 400 |
| UI / label | 14 px | 1.45 | 500–600 |
| Caption | 12–13 px | 1.45 | 400–500 |

- Hero başlığında `letter-spacing: -0.035em`, diğer büyük başlıklarda `-0.02em` başlangıç değeridir. Küçük metinde sıkıştırma yapılmaz.
- Paragraflar yaklaşık 60–75 karakter satır uzunluğu hedefler; hero açıklaması daha kısa olabilir.
- Başlıklar cümle düzeninde yazılır. Yoğun tamamı büyük harf kullanımı yoktur.
- Yönetim UI'ında fiyat ve sayısal sütunlarda `font-variant-numeric: tabular-nums` tercih edilir.

## 5. Yerleşim, boşluk ve yüzeyler

Temel spacing birimi 4 px. Kullanılacak ölçek: `4, 8, 12, 16, 20, 24, 32, 40, 48, 64, 80, 96, 120` px.

| Alan | Önerilen değer |
|---|---|
| İçerik maksimum genişliği | 1200 px; geniş vitrin alanlarında 1280 px |
| Yatay dış boşluk | Mobil 20 px, tablet 32 px, masaüstü 48 px |
| Landing section dikey boşluğu | Mobil 56–72 px, masaüstü 96–120 px |
| Grid | Mobil 4, tablet 8, masaüstü 12 kolon mantığı |
| Grid aralığı | 16–24 px |
| Kart iç boşluğu | 20–32 px |
| Navbar yüksekliği | 64–72 px |

Ekrana göre esnek düzen kullanılır. Mobilde içerik kırpılmamalı ve yatay kaydırma oluşmamalıdır. Hero ve bölüm başlıkları görsel hiyerarşiyi taşımalı; boşluklar kartlarla gereksiz yere doldurulmamalıdır.

### 5.1. Dengeli yuvarlak köşeler

| Token | Değer | Kullanım |
|---|---:|---|
| `radius-sm` | 6 px | Küçük rozet ve yardımcı öğeler |
| `radius-md` | 12 px | Buton, input, temel kontrol |
| `radius-lg` | 16 px | Kart, dropdown, popover |
| `radius-xl` | 24 px | Büyük bento kart, demo çerçevesi |
| `radius-full` | 9999 px | Gerçek pill, avatar, dairesel ikon |

Her bileşeni pill biçimine sokma. Gölgeler az, yumuşak ve işlevsel olmalı. Örnek: `0 2px 8px rgb(24 37 28 / 0.06)`; yükseltilmiş demo kartında `0 16px 48px rgb(24 37 28 / 0.10)`. Kart sınırı gerektiğinde ince border ile desteklenir. Glassmorphism, güçlü neon, rastgele gradient ve aşırı gölge kullanılmaz.

## 6. Bileşen dili

| Bileşen | Görsel ve davranış standardı |
|---|---|
| Primary button | Lime zemin, Forest metin, 12 px köşe; 44–48 px min yükseklik; ana CTA |
| Secondary button | White/Ivory zemin, Forest metin, görünür sınır; ana aksiyona rakip olmaz |
| Ghost / link | Forest metin, sade hover; inline link gerektiğinde altı çizili |
| Destructive | Danger metin/ikon veya yüksek kontrastlı yıkıcı aksiyon; marka CTA'sından ayrılır |
| Input | 44–48 px yükseklik, 12 px köşe, görünür etiket; hata metni, erişilebilir focus |
| Card | White veya Ivory, 16–24 px köşe, ince border, gerektiğinde hafif gölge |
| Badge | Küçük, kısa; renk yalnızca anlamlı durumlarda |
| Navigation | Slogansız logo, az sayıda gerçek bağlantı, görünür kayıt CTA'sı |
| Modal / popover | 16 px köşe, net başlık, klavye/focus yönetimi, kapatma seçeneği |

### 6.1. Etkileşim durumları

- Default, hover, active, focus-visible, disabled ve loading durumları tanımlanır. Loading sırasında buton genişliği sabit kalır; çift gönderim önlenir.
- Focus için açık zeminde 2 px Forest outline + 3 px offset; koyu zeminde 2 px Lime outline + 3 px offset. Focus göstergesi kırpılmaz.
- Devre dışı öğe gerçekten disabled olmalı; yalnızca rengi soluklaştırmak yeterli değildir.
- Tıklanabilir hedefler için 44 × 44 px hedeflenir; dar inline linkler için yeterli boşluk sağlanır.
- UI ikonları tek bir tutarlı setten (öneri: projedeki mevcut Lucide uyumlu set) alınır; genel kullanım 20–24 px, stroke 1.75–2 px. Dekoratif ikonlar erişilebilirlik ağacından gizlenir. İkon-only butonlar anlamlı erişilebilir ad taşır.

## 7. Görsel dil

- Gerçek ürün ekranları ve işlevsel prototipler görsel dekorasyondan önce gelir. Menü arayüzü, yönetim paneli ve QR kartı ürünün nasıl çalıştığını anlatır.
- Yemek/kafe fotoğrafları doğal ışıklı, sade kompozisyonlu ve gerçekçi olmalı; her görsel bir amaca hizmet etmeli.
- Fresh Tech'i yansıtan özel geometrik şekiller, tarama köşeleri ve logo ışınlarından esinlenen küçük vurgular kullanılabilir. Bunlar metnin önüne geçmez.
- Bento düzeni yalnızca içeriğin hiyerarşisini desteklediğinde kullanılır. Her alanı bento, her metni kart, her etiketi pill yapma.
- Üç mevcut tenant teması (minimal, premium, cafe) kendi tasarım karakterini korur. Platformun marka paleti tenant temasının renklerini veya ayarlarını zorla değiştirmez.
- Sahte müşteri logoları, yorumlar, kullanıcı sayıları, ödüller veya ölçülmemiş performans vaatleri kullanılmaz. Örnek restoran ve örnek menü içerikleri açıkça demo olarak tanımlanır.

## 8. Hareket ve interaktivite

Tasarım yönü: **minimalist ama yaratıcı ve interaktif.** Hareket bir işlevi açıklamalı, yönlendirmeli veya etkileşim geri bildirimi vermelidir.

| Hareket | Süre | Kullanım |
|---|---:|---|
| Mikro etkileşim | 120–180 ms | Hover, focus, buton basma |
| Bileşen geçişi | 180–250 ms | Tab, menü, tema değişimi |
| Bölüm / demo geçişi | 300–450 ms | Hafif fade ve translate |

- Varsayılan easing: `cubic-bezier(0.2, 0.8, 0.2, 1)`; çıkışlar daha kısa tutulabilir.
- Mümkün olduğunca `transform` ve `opacity` animasyonu kullan. Layout thrashing ve sürekli scroll event hesaplamalarından kaçın.
- Hover hareketi küçük kalır (ör. 2 px yükselme). CTA zıplaması, sonsuz dekoratif animasyon, ağır 3D/parallax ve scroll hijacking yok.
- İçerik ilk render'da görünür olmalı; animasyon çalışmazsa metin ve CTA kaybolmamalı.
- `prefers-reduced-motion: reduce` durumunda dekoratif hareketler kaldırılır, işlevsel değişimler anında gösterilir; etkileşim kullanılabilir kalır.
- Platform landing için CSS ve gerektiğinde küçük, izole JS ile progressive enhancement tercih edilir. Sırf animasyon için framework veya ağır bağımlılık eklenmez.
- Önerilen ürün vitrini: telefondaki demo menüde mevcut üç temanın arasında geçiş, kategori seçimi ve örnek menü görüntüleme. Gerçek tenant veya yetkili hesap verisi kullanılmaz; demo salt okunur, örnek veriyle sınırlı kalır. QR taratma gösterimi varsa gerçek olmayan QR görseli taranabilir gibi sunulmaz.

## 9. Marka dili ve metinler

Dilin karakteri: anlaşılır, modern, doğrudan, pozitif ve güven verici. Kullanıcıya varsayılan olarak `siz` hitabı kullanılır; teknik mimari terimleri pazarlama metnine taşınmaz. Türkçe ana dil; sloganın ve metinlerin ileride İngilizceye uyarlanabilir olması hedeflenir. Çoklu dil özelliği bu aşamada geliştirilmez.

| Alan | Örnek metin |
|---|---|
| Slogan (onaylı) | Yeni nesil menü |
| Hero başlığı (öneri) | Menünüz değişsin. Deneyim değişsin. |
| Hero açıklaması (öneri) | İşletmenize özel dijital menünüzü oluşturun, tarzınızı yansıtın ve misafirlerinize QR kodla sunun. |
| Primary CTA | Menünüzü oluşturun |
| Secondary CTA | Örnek menüyü inceleyin |
| Giriş | Giriş yap |
| Tema açıklaması | İşletmenizin tarzına uygun temayı seçin. |

Fayda odaklı, kısa cümleler kullan. `QR menü temeli`, `bu sayfa bilgilendirme amaçlıdır` gibi geliştirme aşaması metinlerini ziyaretçiye gösterme. Ödeme, sipariş, POS, analitik gibi mevcut olmayan özellikleri tanıtma; fiyatlandırma/plan veya süre garantisi verme. Ücretsizliğin kalıcı olacağına dair vaat de verme.

## 10. Landing page yönü (sonraki aşama için)

Bu bölüm kesin sayfa tasarımı değil, marka sisteminin ana sayfaya nasıl yansıtılacağına ilişkin referanstır. Ayrıntılı wireframe, metinler, animasyon senaryosu ve uygulama kapsamı ayrı bir geliştirme dokümanında belirlenir.

1. **Navbar:** wordmark, anlamlı sayfa içi bağlantılar, giriş ve kayıt CTA'sı.
2. **Hero:** büyük Manrope başlık, net değer önerisi, bir primary CTA ve gerçekçi telefon/menu vitrini.
3. **Nasıl çalışır:** işletme oluştur → menünü düzenle → QR kodunu paylaş.
4. **Özellikler:** menü yönetimi, tema seçimi, işletme profili ve CMS sayfaları, QR indirme; yalnızca mevcut özellikler.
5. **İnteraktif demo:** üç mevcut tema arasında salt okunur örnek önizleme; kategori gezintisi.
6. **Son CTA + footer:** kayıt yönlendirmesi ve gerçek bağlantılar; sahte sosyal kanıt veya çalışmayan link yok.

Bu sıralama v1.0 önerisidir; henüz kullanıcı tarafından ayrı ayrı onaylanmış bir wireframe değildir.

## 11. Uygulama referansı — Tailwind 4 / CSS

Aşağıdaki örnek, platforma ait Tailwind 4 stylesheet'inde kullanılabilecek marka token'larını gösterir. Mevcut proje CSS giriş noktası incelenmeden dosyanın tamamı değiştirilmemelidir. Tailwind import'u projede zaten varsa yinelenmez.

```css
@theme {
  --color-brand-forest: #18251C;
  --color-brand-lime: #C5F36B;
  --color-brand-ivory: #F7F8F2;
  --color-brand-sage: #68736C;
  --color-brand-white: #FFFFFF;
  --color-brand-accent-hover: #B5E655;
  --color-brand-accent-active: #A8D94D;
  --color-brand-border: #DCE2D8;
  --color-brand-control-border: #68736C;
  --color-brand-muted-surface: #EDF1E7;
  --color-brand-inverse-muted: #D1DAD0;
  --color-brand-success: #246B43;
  --color-brand-warning: #854D0E;
  --color-brand-danger: #B42318;

  --font-brand-display: "Manrope", ui-sans-serif, system-ui, sans-serif;
  --font-brand-body: "Inter", ui-sans-serif, system-ui, sans-serif;

  --radius-brand-sm: 6px;
  --radius-brand-md: 12px;
  --radius-brand-lg: 16px;
  --radius-brand-xl: 24px;
  --radius-brand-full: 9999px;
  --shadow-brand-card: 0 2px 8px rgb(24 37 28 / 0.06);
  --shadow-brand-demo: 0 16px 48px rgb(24 37 28 / 0.10);
  --ease-brand: cubic-bezier(0.2, 0.8, 0.2, 1);
}
```

Örnek sınıflar: `bg-brand-ivory text-brand-forest font-brand-body`, `font-brand-display`, `bg-brand-lime hover:bg-brand-accent-hover rounded-brand-md`.

shadcn/ui mevcut yönetim panelinde korunur. Platform UI'ına marka uygulanırken ilgili semantic token'lar (`background`, `foreground`, `primary`, `primary-foreground`, `muted-foreground`, `ring` vb.) uygun renklerle eşleştirilir. Bu değişkenler public tenant temalarını etkileyen global bir override'a dönüştürülmez. Marka token'ları ve component varyantları tek kaynaktan yönetilir.

## 12. Mevcut mimari ve kapsam sınırları

Brand guidelines tasarım standardıdır; iş mantığı değişikliği talebi değildir.

- Laravel modular monolith, PostgreSQL shared-schema ve Redis korunur. Host üzerinden tenant çözümü, değişmez slug ve tenant izolasyonu değişmez.
- Yönetim React 19 + TypeScript + Inertia 3 + Tailwind 4 + shadcn/ui; ziyaretçi menüsü Blade + Tailwind ve JS'siz çalışabilir. Landing için sırf yeni tasarım uğruna ziyaretçi menüsünün mimarisi değiştirilmez.
- Kayıt, giriş, şifre sıfırlama, admin yetki ayrımı, pasif tenant 503 davranışı, güvenlik ve mevcut özellikler korunur.
- Platform root (`http://qr-menu.test/`) ile tenant subdomain'leri ayrılır. Kayıt mevcut `/kayit` akışına gider; giriş linki mevcut işletme giriş yönlendirmesine bağlanır. Yeni auth rotası veya tenant taklidi icat edilmez.
- Yerel Yerd ortamı PHP 8.5, port 80 ve wildcard `*.qr-menu.test` olarak korunur; `:8000` kullanılmaz. Marka adının Menuvilla olması local domain, DB, deployment veya slug'ların yeniden adlandırılmasını gerektirmez.
- MVP dışı: ödeme/abonelik/plan/kota/fatura, sepet/sipariş/POS/mutfak, masa bazlı QR/analitik, personel/şube, custom domain, çoklu dil, kampanya/kupon, drag-and-drop, microservice veya tenant başına DB. Tasarım bunları eklemek için gerekçe değildir.

## 13. Kalite ve kabul kontrol listesi

Bu liste gelecekteki uygulama/review aşaması için çıkış kriteridir; mevcut repo üzerinde doğrulanmış test sonucu değildir.

- [ ] Platform marka adı, slogan, SVG wordmark ve Digital Scan favicon doğru dosyalardan geliyor.
- [ ] Açık ve koyu zeminlerde logo varyantları, oranı ve boşluğu korunuyor; favicon 16/32 px ve 180 px dosyaları doğru yükleniyor.
- [ ] Fresh Tech ana renkleri, Manrope + Inter ve dengeli yuvarlak köşeler tutarlı uygulanmış.
- [ ] Türkçe karakterler doğru görünüyor; font yüklenmediğinde içerik okunabiliyor.
- [ ] 320/375/768/1024/1440 px ekranlarda taşma, kırpılma ve yatay scroll yok; %200 zoom'da temel işlevler erişilebilir.
- [ ] Kontrast, focus-visible, klavye gezintisi, etiketler ve dokunma hedefleri kontrol edilmiş.
- [ ] `prefers-reduced-motion` ve JS kapalı senaryolarında temel landing içeriği ve CTA'lar erişilebilir; tenant menüsü JS'siz çalışmaya devam ediyor.
- [ ] Landing demo salt okunur, örnek veri içeriyor ve gerçek tenant verisi sızdırmıyor.
- [ ] Görsel boyutları tanımlı, kat altı medya lazy-load, animasyonlar layout kaymasına neden olmuyor. Landing için ölçüm hedefi: LCP ≤ 2.5 s, CLS ≤ 0.1, INP ≤ 200 ms (uygun ölçüm ortamında; garanti veya mevcut ölçüm değil).
- [ ] Kayıt/giriş yönlendirmeleri ve mevcut tenant/admin güvenlik testleri geçiyor; mevcut davranışlar değişmemiş.
- [ ] Sahte sosyal kanıt, işlevsiz buton veya MVP dışı özellik yok.

## 14. Karar durumu ve değişiklik yönetimi

**Kullanıcı tarafından onaylanan:** Menuvilla adı, `Yeni nesil menü` sloganı, Fresh Tech ana renkleri, seçilen wordmark, Digital Scan favicon, Manrope + Inter, dengeli yuvarlak köşeler, her ölçekte işletme, Türkiye öncelikli global hedef, minimalist/yaratıcı/interaktif yön.

**Bu dokümanda standardize edilen:** yardımcı renkler, logo minimum ölçüleri, spacing ve tipografi ölçeği, komponent ölçüleri, motion süreleri, erişilebilirlik hedefleri, CSS token isimleri ve landing yönü. Bunlar v1.0 uygulama kararlarıdır; gerekçeli değişiklikler dokümanda güncellenir.

**Açık konular:** kesin landing wireframe ve son pazarlama metinleri, repo içi asset konumu, font dosyalarının temini/lisans kontrolü, gerçek tarayıcı ve cihaz testleri, alan adı ve marka tescilinin bağımsız doğrulanması. Bu belge tescil uygunluğu garantisi değildir.

**Sonraki aşama:** Landing page bilgi mimarisi, hero konsepti, interaktif demo ve animasyon senaryolarının tasarlanması; ardından mevcut repo incelenerek kapsamı sınırlandırılmış coding-agent promptu hazırlanması.
