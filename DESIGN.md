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
        fontSize: '76px'
        fontWeight: 800
        lineHeight: 1
        letterSpacing: '-0.04em'
    display-compact:
        fontFamily: 'Manrope, ui-sans-serif, system-ui, sans-serif'
        fontSize: '36px'
        fontWeight: 800
        lineHeight: 1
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
spacing:
    sm: '12px'
    md: '24px'
    lg: '48px'
    xl: '96px'
components:
    button-primary:
        backgroundColor: '{colors.lime}'
        textColor: '{colors.forest}'
        rounded: '{rounded.control}'
        padding: '12px 24px'
        height: '48px'
    button-primary-hover:
        backgroundColor: '{colors.accent-hover}'
    button-primary-active:
        backgroundColor: '{colors.accent-active}'
    scan-stage:
        backgroundColor: '{colors.forest}'
        textColor: '{colors.inverse-muted}'
        rounded: '{rounded.stage}'
---

# Design System: Menuvilla

## Overview

Bu dosya [marka kılavuzunun](docs/brand-guidelines.md) platform ana sayfasındaki uygulamasını belgeler; kılavuzun yerine geçmez. **Masadan Ekrana** yönü, fiziksel QR biletini ve misafirin gördüğü dijital menüyü tek kadrajda bir araya getirir. Geniş tipografik manşet ile gerçek masa fotoğrafı, teknolojiyi kullanıldığı ortamda gösterir.

## Colors

Ivory akışı taşır; Forest tarama sahnesini ve kapanışı ayırır. `muted` tema sergisinin zemini, White baskı bileti ve örnek menü satırlarının yüzeyidir. Lime, kayıt çağrısına ve tarama işaretlerine ayrılır. Forest üzerinde ikincil metin için Sage değil `inverse-muted` kullan. Sage, Ivory ve White üzerinde okunur; `muted` zemin üzerindeki metin Forest olmalıdır.

## Typography

Başlıklar Manrope; gövde, bağlantı ve kontroller Inter. Açılış manşeti 36–76 px aralığında akışkan ölçeklenir; bölüm başlıkları daha küçük, fiyatlar tabular rakamlarla hizalıdır. Fontlar Latin ve Latin Extended WOFF2 olarak yerelde sunulur; `font-display: swap` ve sistem yazı tipi yığını korunur. Logoyu yazıyla ya da bir fontla yeniden üretme.

## Layout

Ortak içerik sargısı metin hizasını kurar; fotoğraflı açılış sahnesi bu sargıdan daha geniştir. Geniş ekranda fotoğraf ve Forest iki görsel düzlem oluşturur, menü ekranı birleşim noktasında durur. Dar ekranda metin ve kayıt çağrısı önce gelir; fotoğraf, basılı kod ve dijital menü üst üste akan tek sahne oluşturur. QR bileti menü verisini kapatmamalıdır. Tema sergisi masaüstünde asimetrik, dar ekranda tek sütundur. Giriş ve kayıt her genişlikte erişilebilir kalır.

## Elevation & Depth

Gölge öncelikle tarama sahnesinde QR bileti ile menü ekranının katmanlarını ayırır. Takip eden bölümlerde ritmi zemin değişimi, geniş ürün kesitleri, kılavuz çizgileri ve ölçülü boşluk kurar.

## Shapes

Kontroller 12 px, tema çerçeveleri 16 px, telefon ve kod–menü diyagramı 20 px, geniş tarama sahnesi 24 px köşelidir. Digital Scan’den türetilen lime köşeler, yalnızca QR’dan menüye geçişi gösteren sahneyi işaretler. Bunları yan şeritli kartlara veya logo yerine dönüşecek bir motife çevirme.

## Components

- **CTA:** Lime üzerinde Forest; ikincil bağlantı daha sessizdir. Odakta açık yüzeyde Forest, koyuda Lime çizgi kullanılır.
- **Marka:** Üst barda mevcut slogansız SVG; kapanışta koyu zemine uygun sloganlı SVG. Digital Scan, favicon ve küçük işaretlerde kaynak dosyadan kullanılır.
- **Ürün sahnesi:** Lisanslı ortam fotoğrafının üzerinde temsili QR baskısı ve gerçek Cafe tema ekranı birlikte görülür. Fotoğraf kaynağı alt bilgide ve görselin yanındaki kaynak kaydındadır.
- **Değişmeyen kod:** Basılı kod ile güncellenebilen menü satırlarını aynı görsel akışta eşleştir. Örnek satırları panel arayüzü gibi sunma.
- **Tema sergisi:** Aynı hayalî Avlu menüsünün üç Blade görünümünü sergile. Ürün listesi ve fotoğraf düzeni arasındaki farkı görünür tut; platform stillerini tenant sayfasına taşıma.

## Do's and Don'ts

- Doğrudan, doğal Türkçe kullan; QR kodun misafire ve işletmeye ne sağladığını somutlaştır.
- Ana sayfanın stillerini `.mv-landing` altında tut. Tenant temalarının ve yönetim panellerinin renklerini, fontlarını veya bileşenlerini geçersiz kılma.
- Henüz müşteri kanıtı, gerçek işletme verisi, dekoratif hareket ya da etkileşimli demo ekleme. Örnek içeriği örnek olarak işaretle.
