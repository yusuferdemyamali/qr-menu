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

Ana içerik 1320 px’e kadar yayılır; hero fotoğrafı sağ kenara taşar. Geniş ekranda navbar görsele oturur, Ivory metin alanı S biçimli vektör sınırla fotoğrafa geçer. Görsel üç adım, geniş Forest paneli, yan yana üç telefon, fayda şeridi ve fotoğraflı CTA bu sırayı korur. Dar ekranda bağlantılar kapanmadan satırlara ayrılır; metin ve eylemden sonra masayı, kartı ve telefonu birlikte tutan ayrı hero kadrajı gelir. Tema cihazları tek sütuna geçer; gizli yatay karusel yoktur.

## Elevation & Depth

Gölge; adım görsellerini, cihaz kasasını ve tema etiketlerini yüzeyden ayırır. Panel mockup’ı hafif perspektifle bandın alt kenarına uzanır; gerçek ürün satırları görünür kalır. Bölümler arası ritmi ölçülü boşluk, fotoğraf ve açık/koyu yüzey değişimi kurar.

## Shapes

Temel köşe ölçeği 12/16/24 px; landing eylemleri referanstaki gibi pill formundadır. Telefonlar kasalı, geniş Forest bantları 24 px köşelidir. Kavisli alt çizgi, ayrık ışınlar ve kapanış düğmesinin çevresindeki Digital Scan köşeleri dekoratiftir. Bunları logo ya da taranabilir kod yerine kullanma.

## Components

- **CTA:** Lime üzerinde Forest; ikincil sayfa içi bağlantı Forest konturludur. Odakta açık yüzeyde Forest, koyu Forest bandında Lime çizgi kullanılır.
- **Marka:** Üst barda mevcut slogansız, açık footer’da mevcut sloganlı SVG. Favicon kaynak dizindeki özgün dosyadır.
- **Ürün sahnesi:** Üretilmiş kafe fotoğrafında temsili QR baskısı ve gerçek Cafe ekranı; Forest bantta gerçek ürün yönetimi ekranı. Örnek QR yalnızca düz metin kodlar ve menü açmaz. Kaynaklar `public/landing/approved/*.webp.json` dosyalarında kayıtlıdır.
- **Tema sergisi:** Aynı hayalî Avlu menüsünün üç mevcut Blade görünümünü üç statik cihazda sergile. Tema değiştirme ya da mockup içinde çalışan denetim yoktur.

## Do's and Don'ts

- Doğrudan, doğal Türkçe kullan; QR kodun misafire ve işletmeye ne sağladığını somutlaştır.
- Ana sayfanın stillerini `.mv-landing` altında tut. Tenant temalarının ve yönetim panellerinin renklerini, fontlarını veya bileşenlerini geçersiz kılma.
- Henüz müşteri kanıtı, gerçek işletme verisi, dekoratif hareket ya da etkileşimli demo ekleme. Örnek içeriği örnek olarak işaretle.
