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
    inverse-muted: '#D1DAD0'
    accent-hover: '#B5E655'
    accent-active: '#A8D94D'
typography:
    display:
        fontFamily: 'Manrope, ui-sans-serif, system-ui, sans-serif'
        fontSize: '64px'
        fontWeight: 800
        lineHeight: 1.05
        letterSpacing: '-0.035em'
    body:
        fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif'
        fontSize: '16px'
        fontWeight: 400
        lineHeight: 1.6
rounded:
    control: '12px'
    frame: '16px'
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

Bu dosya [marka kılavuzunun](docs/brand-guidelines.md) platform ana sayfasındaki uygulamasını belgeler; kılavuzun yerine geçmez. Fresh Tech’in açık yüzeyleri ve belirgin başlıkları ürünü anlaşılır kılar. Forest, tarama vitriniyle kapanışı belirginleştirir; Lime, aksiyonları ve tarama işaretlerini vurgular.

## Colors

Ivory ana zemin, White alternatif içerik yüzeyidir. Forest ana metin, Sage ise Ivory ve White üzerindeki ikincil metindir. Sage metnin opaklığını düşürme. Forest yüzey üzerindeki ikincil metin `inverse-muted`, Lime zemin üzerindeki metin Forest olmalıdır. İnce sınırlar dekoratiftir; gerekli kontrol sınırlarını ve odağı yalnızca soluk bir çizgiyle belirtme.

## Typography

Başlıklar Manrope; gövde, bağlantı ve kontroller Inter. Açılış başlığı dar ekranda 40 px, geniş ekranda 64 px’dir. Fontlar Latin ve Latin Extended WOFF2 olarak yerelde sunulur; `font-display: swap` ve sistem yazı tipi yığını korunur. Logoyu yazıyla ya da bir fontla yeniden üretme.

## Layout

Ortak sargı ve esnek yatay boşluklar, üst menü ile içerik bölümlerini hizalar. Ana içerik dar ekranda tek sütuna iner. QR biletiyle menü görüntüsünün eşleşmesi korunur, ancak hiçbiri diğerini örtmez. Giriş ve kayıt üst barda her genişlikte görünür kalır. Bölümler içerik yüksekliğine göre büyür.

## Elevation & Depth

Açık zemin üzerine oturan tarama vitrini, baskı bileti ve menü örneği için yalnızca yumuşak gölgeler kullanılır. Diğer bölümlerde yüzey rengi, hizalama ve boşluk yeterlidir.

## Shapes

Kontroller 12 px; menü ve QR örneği çerçeveleri 16 px; tarama vitrini 24 px köşelidir. Lime tarama köşeleri tablonun işlevini anlatır. Bunları genel dekorasyon ya da logo yerine kullanma.

## Components

- **CTA:** Lime üzerinde Forest; ikincil bağlantı daha sessizdir. Odakta açık yüzeyde Forest, koyuda Lime çizgi kullanılır.
- **Marka:** Üst barda mevcut slogansız SVG; kapanışta koyu zemine uygun sloganlı SVG. Digital Scan, favicon ve küçük işaretlerde kaynak dosyadan kullanılır.
- **Tema örnekleri:** Aynı hayalî menünün üç Blade görünümünden alınır. Bir temayı değiştirmek için platform stillerini tenant sayfasına taşımak gerekmez.

## Do's and Don'ts

- Doğrudan, doğal Türkçe kullan; QR kodun misafire ve işletmeye ne sağladığını somutlaştır.
- Ana sayfanın stillerini `.mv-landing` altında tut. Tenant temalarının ve yönetim panellerinin renklerini, fontlarını veya bileşenlerini geçersiz kılma.
- Henüz müşteri kanıtı, gerçek işletme verisi, dekoratif hareket ya da etkileşimli demo ekleme. Örnek içeriği örnek olarak işaretle.
