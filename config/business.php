<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business Media Disk
    |--------------------------------------------------------------------------
    |
    | Private Laravel storage only (existing local disk or the existing
    | S3-compatible R2 adapter). Never the direct public disk, a symlink or
    | a public bucket URL: public images are served exclusively through the
    | tenant-scoped /medya/{kind} route. Set via BUSINESS_MEDIA_DISK; only
    | "local" and "s3" are accepted, anything else fails closed at use time.
    |
    */

    'media_disk' => env('BUSINESS_MEDIA_DISK', 'local'),

    'allowed_media_disks' => ['local', 's3'],

    /*
    |--------------------------------------------------------------------------
    | Business Media Limits
    |--------------------------------------------------------------------------
    |
    | Logo up to 2048 KB, cover up to 5120 KB; both at most 4096x4096 px.
    | JPG/JPEG, PNG and WebP only — no SVG, scripts or executables.
    |
    */

    'logo_max_kb' => 2048,

    'cover_max_kb' => 5120,

    'max_image_width' => 4096,

    'max_image_height' => 4096,

    'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],

    'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],

    'mime_extension_map' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ],

];
