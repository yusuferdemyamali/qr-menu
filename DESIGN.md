---
name: Menuvilla
description: Yeni nesil menü
colors:
    forest: '#18251C'
    lime: '#C5F36B'
    ivory: '#F7F8F2'
    sage: '#68736C'
    white: '#FFFFFF'
    border: '#DCE2D8'
    muted: '#EDF1E7'
    inverse-muted: '#D1DAD0'
    accent-hover: '#B5E655'
    accent-active: '#A8D94D'
typography:
    display:
        fontFamily: 'Manrope, ui-sans-serif, system-ui, sans-serif'
        fontSize: '98px'
        fontWeight: 800
        lineHeight: 0.98
        letterSpacing: '-0.04em'
    display-compact:
        fontFamily: 'Manrope, ui-sans-serif, system-ui, sans-serif'
        fontSize: '60px'
        fontWeight: 800
        lineHeight: 0.98
        letterSpacing: '-0.04em'
    body:
        fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif'
        fontSize: '16px'
        fontWeight: 400
        lineHeight: 1.6
rounded:
    control: '12px'
    frame: '16px'
    device: '20px'
    stage: '24px'
    pill: '9999px'
spacing:
    sm: '12px'
    md: '24px'
    lg: '48px'
    xl: '96px'
components:
    button-primary:
        backgroundColor: '{colors.lime}'
        textColor: '{colors.forest}'
        rounded: '{rounded.pill}'
        padding: '12px 24px'
        height: '48px'
    button-primary-hover:
        backgroundColor: '{colors.accent-hover}'
    button-primary-active:
        backgroundColor: '{colors.accent-active}'
    showcase-band:
        backgroundColor: '{colors.forest}'
        textColor: '{colors.inverse-muted}'
        rounded: '{rounded.stage}'
---

# Design System: Menuvilla

## Overview

Bu dosya [marka kılavuzunun](docs/brand-guidelines.md) platform ana sayfasındaki uygulamasını belgeler; kılavuzun yerine geçmez. **Masadan Ekrana**, onaylı kompozisyondaki basılı QR kartını ve gerçek dijital menü ekranını tek kafe kadrajında buluşturur. Restoran ortamı fotoğraf gerçekçiliğinde üretilmiştir; gerçek müşteri veya işletme göstermez.

## Colors

Ivory akışı taşır; Forest, yönetim panelini ve fotoğraflı kapanışı çerçeveler. White, adım kartlarının yüzeyidir. Tema cihazları açık adaçayı, koyu adaçayı ve krem yüzeyler üzerinde ayrı okunur. Lime; CTA, adım işareti, kavisli alt çizgi ve tarama geometrisi için kullanılır. Forest üzerinde ikincil metinde Sage yerine `inverse-muted` kullan.

## Typography

Başlıklar Manrope; gövde, bağlantı ve kontroller Inter. İki satırlı manşet geniş ekranda en çok 98 px, dar ekranda en çok 60 px’e çıkar; bunlar yalnızca onaylı açılışın ölçeğidir. Bölüm başlıkları daha küçüktür. Fontlar Latin ve Latin Extended WOFF2 olarak yerelde sunulur, `font-display: swap` ve sistem yazı tipi yığını korunur. Logoyu yazıyla ya da bir fontla yeniden üretme.

## Layout

Ana içerik 1320 px’e kadar yayılır; hero fotoğrafı sağ kenara taşar. Geniş ekranda navbar görsele oturur, Ivory metin alanı S biçimli vektör sınırla fotoğrafa geçer. Görsel üç adım, geniş Forest paneli, panelsiz tema galerisi (geniş başlık, büyük sahne, yan bilgi ve film şeridi), fayda şeridi ve fotoğraflı CTA bu sırayı korur. Dar ekranda bağlantılar kapanmadan satırlara ayrılır; metin ve eylemden sonra masayı, kartı ve telefonu birlikte tutan ayrı hero kadrajı gelir. Galeri dar ekranda ortalanmış tek sütuna dizilir: sahne üstte, bilgi ortada, tam genişlikte şerit altta bitişiktir ve seçim sayfayı kaydırmadan sahneye yansır.

## Elevation & Depth

Gölge; adım görsellerini, cihaz kasasını ve tema etiketlerini yüzeyden ayırır. Panel mockup’ı hafif perspektifle bandın alt kenarına uzanır; gerçek ürün satırları görünür kalır. Bölümler arası ritmi ölçülü boşluk, fotoğraf ve açık/koyu yüzey değişimi kurar.

## Shapes

Temel köşe ölçeği 12/16/24 px; landing eylemleri referanstaki gibi pill formundadır. Telefonlar kasalı, geniş Forest bantları 24 px köşelidir. Kavisli alt çizgi, ayrık ışınlar ve kapanış düğmesinin çevresindeki Digital Scan köşeleri dekoratiftir. Bunları logo ya da taranabilir kod yerine kullanma.

## Components

- **CTA:** Lime üzerinde Forest; ikincil sayfa içi bağlantı Forest konturludur. Odakta açık yüzeyde Forest, koyu Forest bandında Lime çizgi kullanılır.
- **Marka:** Üst barda mevcut slogansız, açık footer’da mevcut sloganlı SVG. Favicon kaynak dizindeki özgün dosyadır.
- **Ürün sahnesi:** Üretilmiş kafe fotoğrafında temsili QR baskısı ve gerçek Cafe ekranı; Forest bantta gerçek ürün yönetimi ekranı. Örnek QR yalnızca düz metin kodlar ve menü açmaz. Kaynaklar `public/landing/approved/*.webp.json` dosyalarında kayıtlıdır. Adım/panel/tema yuvalarındaki gerçek ürün kırpıntıları `public/landing/real/*.webp` (+ `*.webp.json` kaynak notları) altındadır; `docs/product-screenshots/` ham çekimlerden türetilir.
- **Canlı ürün demosu:** Forest vitrinin devamında, gerçek yönetim paneli ekranı değişmeden kalır. Altındaki örnek Flat White düzenleyicisinde fiyat ve “Stokta var” durumu değiştirilir; karşısındaki Cafe tarzı telefon son geçerli fiyatı gösterir. “Tükendi”, gerçek Cafe temasındaki gibi fotoğraf üzerinde görünür; ürün ve fiyat menüden kaybolmaz. Dar ekranda düzenleyici ve misafir görünümü alt alta gelir. Demo gerçek kaydetme adımını taklit etmez.
- **Tema galerisi:** On tema, kayıt defterindeki sıra ve açıklamayla SSR ile tam liste gelir; her biri gerçek Blade çekimidir (`landing/themes/{variant}.webp` 780×1280, şerit `…-thumb.webp` 195×320). Büyük sahne ve yanındaki editoryal bilgi (büyük tema adı, açıklama, sayaç, önceki/sonraki) seçili temayı gösterir; film şeridi masaüstünde yanda, mobilde tam genişlikte altta durur ve sayfayı kaydırmadan seçimi değiştirir. JS yokken ilk tema, tüm küçük görseller ve gerçek görsel bağlantıları görünür; oklar gizli kalır. Tema adları (Canvas, Noir vb.) paket veya abonelik değildir.
- **Demo sınırı:** Fiyat ve stok bu sayfanın belleğinde kalır; sıfırlama veya yenileme varsayılanları getirir. Demo hiçbir uygulama isteği göndermez, depolama kullanmaz ve tenant verisi okumaz. JavaScript olmadan on tema ve örnek ürün görünür, çalışmayan kontroller gizli kalır. QR anlatımı dekoratiftir; canlı demo adresi veya tarama aksiyonu sunmaz.
- **Örnek fiyat:** Alan ondalık virgül veya nokta kabul eder; misafir fiyatı `1.234,50 ₺` biçimindedir. Bu örnekte aralık `0–99.999,99 ₺` ile sınırlıdır. Boş ya da geçersiz girişte son geçerli fiyat korunur; hata alan terk edildiğinde veya Enter ile tamamlandığında görünür ve alanla ilişkilendirilir.

## Motion (landing)

Kılavuz ([brand-guidelines §8+§11](docs/brand-guidelines.md)) üstündür; burası yalnızca iniş sayfasındaki uygulamayı belgeler. Motion with purpose: yönlendirme ve geri bildirim; dekorasyon yok, redesign yok.

- **Kapsam:** Hareket `.mv-landing` ile sınırlıdır. Koreografi `resources/js/landing-motion.ts` ile; demo geri bildirimi ve stilleri onun yüklediği `resources/js/landing-demos.ts` ve `resources/css/landing-demos.css` ile çalışır. Demo varlıkları yönetim veya tenant sayfalarına yüklenmez; JavaScript yoksa ana içerik görünür.
- **Süre token'ları:** `--mv-ease` aynen (`cubic-bezier(0.2, 0.8, 0.2, 1)`); `--mv-dur-micro: 150ms`, `--mv-dur-comp: 220ms`, `--mv-dur-section: 400ms`, `--mv-dur-hero: 600ms`.
- **Hero girişi (~950 ms, bir kez):** header fade; `h1` satırları `12px + opacity` (50/130 ms); alt çizgi `scaleX` wipe (400 ms); lead/CTA/micro kademeli; hero foto `1.05 → 1` (1000 ms). Satırlar sunucuda span ile ayrılır (`data-hero`).
- **Kaydırma yerleşmesi (IO, `once:true`, eşik 0.2, tek tetik):** bloklar `12px + opacity`; adımlar 0/60/120 ms; tablet `16px` (+80 ms) ardından yay/ışınlar 100/180 ms; sahne ve şerit tek seferde kademesiz; fayda şeridi kademesiz; final CTA bandı + köşe tik'i (220 ms, 0/60/120/180 ms). Mobilde süreler −50 ms. Scroll listener/scroll-jacking yok.
- **Mikro (`hover:hover` + `focus-visible` paritesi):** primary `#B5E655`, basma `#A8D94D + 1px + .985`; ikincil beyaza + 1 px (büyükte 2 px); ok `3px`; nav/footer çizgisi soldan wipe; kutu `2px` + gölge `≤24px/%10`, iç foto `1.025x`.
- **Demo geri bildirimi:** Geçerli fiyat ve stok değişiklikleri DOM'a hemen yansır. `--mv-dur-comp` ve `--mv-ease` ile kısa bir fiyat/rozet vurgusu yapılır; yeni işlem önceki vurguyu iptal eder. Galeri seçimi sahne görselini, bilgiyi ve sayacı aynı hareket diliyle günceller (220 ms vurgu, azaltılmış harekette yok); hızlı gezinmede bayat yükleme sahneyi geri sarmaz. Azaltılmış harekette seçim, fiyat, hata ve stok göstergeleri hareket olmadan çalışır.
- **QR kararı:** Hero'da tarama çizgisi yok (raster + S-eğrisi `clip-path` hizalama riski; örnek QR taranabilir izlenimi vermez). Tarama metaforu yalnızca final CTA köşe tik'i.
- **Erişilebilirlik/performans:** `prefers-reduced-motion` translate/scale/wipe'ı kapatır, anlık renk/opacity korunur; yalnızca `transform`/`opacity`; `will-change` sadece `.is-animating` süresince; `forced-colors` bloğu korunur.

## Do's and Don'ts

- Doğrudan, doğal Türkçe kullan; QR kodun misafire ve işletmeye ne sağladığını somutlaştır.
- Ana sayfanın stillerini `.mv-landing` altında tut. Tenant temalarının ve yönetim panellerinin renklerini, fontlarını veya bileşenlerini geçersiz kılma.
- Müşteri kanıtı, gerçek işletme verisi veya gereksiz dekoratif hareket ekleme. Örnek içeriği örnek olarak işaretle; landing demosunu gerçek tenant veya ürün yazma yollarına bağlama.

---

## Uygulama panelleri (Operate)

Bu bölüm platform yönetim arayüzlerinin (işletme paneli, platform admin, auth) ortak tasarım sistemini belgeler. Marka kararları değişmez; [kılavuz](docs/brand-guidelines.md) üstündür. Ziyaretçi menüleri ayrı bir [tema koleksiyonu](docs/theme-collection.md) kullanır.

### Token'lar

`resources/css/app.css` içindeki `@theme` tek kaynaktır: `brand-forest/lime/ivory/sage/white`, `accent-hover/active`, `border`, `control-border`, `muted-surface`, `inverse-muted`, semantik `success/warning/danger` ve yüzeyleri, `font-brand-display` (Manrope) + `font-brand-body` (Inter), `radius-brand-sm/md/lg/xl` (6/12/16/24), `shadow-brand-card/demo`, `ease-brand`. shadcn semantik token'ları (`background`, `primary`, `muted`, `border`, `input`, `ring`, `sidebar`…) bu değerlere eşlenir; açık tema Ivory zemin/Forest metin, koyu tema Forest zemin/Ivory metindir. Yardımcı sınıflar: `.mv-app` (panel kapsamı), `.mv-eyebrow`, `.mv-price` (`tabular-nums`), `.mv-surface-card`, `.mv-field-hint`, `.mv-status-success/warning/danger`.

### Layout kuralları

- İşletme paneli: masaüstünde sol Forest sidebar (gerçek SVG wordmark, 6 ikonlu nav, aktif sayfada Lime zemin), üstte ince context bar; içerik `max-w-6xl`, Ivory zemin. Tablette ve mobilde sidebar çekmeceye (Sheet) kapanır; 44px dokunma hedefleri korunur.
- Platform admin: rol ayrımı için açık header + `PLATFORM` rozeti, tek bağlantılı nav; tenant paneliyle aynı token'lar, farklı kabuk.
- Auth: Forest marka paneli (gerçek logo, değer önerisi, 3 madde) + Ivory form kartı; mobilde marka bandı üste iner. Tüm formlarda görünür etiket, `aria-describedby` ipucu/hata bağı, korunmuş autocomplete ve throttle davranışları.

### Panel tasarım dili

Kısıtlı (Restrained) Operate dili: nötr yüzeyler, tek vurgu (Lime yalnızca birincil aksiyon/seçili durum), Forest başlıklar (Manrope 800), Inter gövde, 12px kontroller, 16px kartlar, ince border + hafif gölge. Jenerik dashboard istatistik kartı, uydurma metrik, gradient/glassmorphism ve iç içe kartlar yasaktır. Birincil görev (menü CRUD) iki sütunlu kategori/ürün düzeninde kalır; sıralama okları + `sort_order`, görünürlük ve `Tükendi` rozetleri birebir korunur. Fiyatlar panelde de `1.234,50 ₺` biçiminde (`lib/format.ts`, backend `PriceInput::formatTr` ile aynı algoritma).

### Form standartları

44–48px yükseklik, 12px köşe, Sage işlevsel sınır, Forest focus + 3px offset; hata metni `destructive` renkte ve ilgili alanın altında; sunucu hataları `FormErrorSummary` ile ve ilk hataya odaklanarak duyurulur. Kaydedilmemiş değişiklikte `router.before` + `beforeunload` koruması ve çift gönderim kilidi korunur. Yıkıcı işlemler onay diyaloğundan geçer; silme kuralları (ürünlü kategori vb.) değişmez.

### Responsive yaklaşım

Kesme noktaları: mobil çekmece nav, tek sütun kartlar; tablet iki sütun; masaüstü sidebar + geniş içerik. Tablolar ve yoğun listeler mobilde kart satırlarına dönüşür (mekanik küçültme yok); tema önizleme masaüstünde yapışkan, mobilde alta iner. 320/390/768/1440 px ve %200 zoom hedeflenir; yatay taşma yoktur (320px'te uzun CTA metinleri sarar).

### Erişilebilirlik

Tek `h1`, `aria-current` aktif nav, görünür focus, 4.5:1 metin kontrastı (Sage/Ivory 4.62:1), 3:1 focus/göstergeler, klavye ile kapanan diyaloglar, `prefers-reduced-motion` desteği, 44px hedefler. Renk tek başına anlam taşımaz (Gizli/Tükendi/Aktif rozetleri metinlidir).

### Tema izolasyonu

Ziyaretçi menüleri `themes/*` Blade ile, ortak menü CSS'i ve yalnızca seçili temanın Vite girdisiyle sunulur; panel `app.css` menülere yüklenmez. `.mv-app` ve `.mv-landing` kuralları kendi yüzeylerinde kalır.
