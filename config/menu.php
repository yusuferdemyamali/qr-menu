<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Menu Validation Limits
    |--------------------------------------------------------------------------
    |
    | Category names up to 120 chars, product names up to 160, descriptions
    | up to 2000. Prices are plain decimals 0..9999999999.99 (see
    | PriceInput); the NUMERIC(12,2) column enforces the range at the DB.
    |
    */

    'category_name_max' => 120,

    'product_name_max' => 160,

    'product_description_max' => 2000,

    'product_ingredients_max' => 2000,

    /*
    |--------------------------------------------------------------------------
    | Product Image Limits
    |--------------------------------------------------------------------------
    |
    | Product images up to 2048 KB and at most 4096x4096 px. JPG, PNG and
    | WebP only — no SVG, scripts or executables. Served exclusively through
    | tenant-scoped routes, never a public disk or symlink.
    |
    */

    'product_image_max_kb' => 2048,

    'max_image_width' => 4096,

    'max_image_height' => 4096,

    'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],

    'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],

];
