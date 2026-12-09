<?php

return [
    'head_title' => 'İşletme Ayarları',
    'header' => [
        'eyebrow' => 'Yönetim',
        'title' => 'İşletme Ayarları',
        'description' => 'İşletme adını, açıklamasını ve görsellerini düzenleyin.',
    ],
    'basic' => [
        'title' => 'Temel bilgiler',
        'description' => 'Ad ve açıklama yayınlanan menüde görünür; adres değiştirilemez.',
        'name_label' => 'İşletme adı',
        'name_help' => 'En fazla 120 karakter.',
        'desc_label' => 'Açıklama',
        'desc_help' => 'İsteğe bağlı, en fazla 1000 karakter. (:count/1000)',
        'slug_label' => 'İnternet adresi (subdomain)',
        'slug_help' => 'Bu adres değiştirilemez.',
    ],
    'logo' => [
        'title' => 'Logo',
        'description' => 'Menü başlığında görünür. JPG, PNG veya WebP; en fazla 2 MB.',
        'none' => 'Henüz logo eklenmedi.',
        'file_label' => 'Logo dosyası',
        'help' => 'JPG, PNG veya WebP. En fazla 2 MB, en fazla 4096x4096 piksel.',
        'remove' => 'Mevcut logoyu kaldır',
        'alt_new' => 'Seçilen yeni logo önizlemesi',
        'alt_saved' => 'Kayıtlı işletme logosu',
    ],
    'cover' => [
        'title' => 'Kapak görseli',
        'description' => 'Menü başlığının üstünde geniş banner olarak görünür. JPG, PNG veya WebP; en fazla 5 MB.',
        'none' => 'Henüz kapak görseli eklenmedi.',
        'file_label' => 'Kapak dosyası',
        'help' => 'JPG, PNG veya WebP. En fazla 5 MB, en fazla 4096x4096 piksel.',
        'remove' => 'Mevcut kapağı kaldır',
        'alt_new' => 'Seçilen yeni kapak önizlemesi',
        'alt_saved' => 'Kayıtlı kapak görseli',
    ],
    'storage' => [
        'used' => 'Depolama: :used',
        'unlimited' => '· sınırsız',
    ],
];
