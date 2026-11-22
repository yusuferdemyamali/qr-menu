<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Page Validation Limits
    |--------------------------------------------------------------------------
    |
    | Titles up to 160 chars, slugs ASCII lowercase up to 60 chars. Block
    | text limits mirror the structured content contract: heading text 200,
    | long text 5000, image alt 200, captions 300. Galleries hold at most
    | 12 items. Block images reuse the 2 MB / 4096px product image policy.
    |
    */

    'title_max' => 160,

    'slug_max' => 60,

    'heading_text_max' => 200,

    'text_max' => 5000,

    'alt_max' => 200,

    'caption_max' => 300,

    'gallery_max' => 12,

    'image_max_kb' => 2048,

    'max_image_width' => 4096,

    'max_image_height' => 4096,

    /*
    |--------------------------------------------------------------------------
    | Reserved Page Slugs
    |--------------------------------------------------------------------------
    |
    | Page slugs share the tenant host root (/{sayfa-slug}), so they must
    | never collide with tenant subdomains OR with real route path heads on
    | the tenant host (auth, yonetim, medya, system asset paths). Compared
    | case-insensitively against the normalized lowercase slug. Merged with
    | config('tenancy.reserved_slugs') at use time; either list denies.
    |
    */

    'reserved_slugs' => [
        'medya',
        'giris',
        'kayit',
        'sifremi-unuttum',
        'sifre-sifirla',
        'cikis',
        'yonetim',
        'menu',
        'gorunum',
        'onizleme',
        'isletme-ayarlari',
        'sayfalar',
        'bloklar',
        'siralama',
        'gorsel',
        'urunler',
        'kategoriler',
        'storage',
        'build',
        'up',
    ],

];
