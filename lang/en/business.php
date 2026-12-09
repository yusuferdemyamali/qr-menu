<?php

return [
    'head_title' => 'Business settings',
    'header' => [
        'eyebrow' => 'Management',
        'title' => 'Business settings',
        'description' => 'Edit your business name, description and images.',
    ],
    'basic' => [
        'title' => 'Basic information',
        'description' => 'Name and description appear on the published menu; the address cannot be changed.',
        'name_label' => 'Business name',
        'name_help' => 'At most 120 characters.',
        'desc_label' => 'Description',
        'desc_help' => 'Optional, at most 1000 characters. (:count/1000)',
        'slug_label' => 'Web address (subdomain)',
        'slug_help' => 'This address cannot be changed.',
    ],
    'logo' => [
        'title' => 'Logo',
        'description' => 'Shown in the menu header. JPG, PNG or WebP; at most 2 MB.',
        'none' => 'No logo added yet.',
        'file_label' => 'Logo file',
        'help' => 'JPG, PNG or WebP. At most 2 MB, at most 4096x4096 pixels.',
        'remove' => 'Remove current logo',
        'alt_new' => 'Selected new logo preview',
        'alt_saved' => 'Saved business logo',
    ],
    'cover' => [
        'title' => 'Cover image',
        'description' => 'Shown as a wide banner above the menu header. JPG, PNG or WebP; at most 5 MB.',
        'none' => 'No cover image added yet.',
        'file_label' => 'Cover file',
        'help' => 'JPG, PNG or WebP. At most 5 MB, at most 4096x4096 pixels.',
        'remove' => 'Remove current cover',
        'alt_new' => 'Selected new cover preview',
        'alt_saved' => 'Saved cover image',
    ],
    'storage' => [
        'used' => 'Storage: :used',
        'unlimited' => '· unlimited',
    ],
];
