<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reserved Tenant Slugs
    |--------------------------------------------------------------------------
    |
    | Single allow/deny-list source for slugs that can never become a tenant
    | subdomain (system, infrastructure and auth route names). Compared
    | case-insensitively against the normalized (lowercase, trimmed) slug.
    |
    */

    'reserved_slugs' => [
        'www',
        'admin',
        'api',
        'app',
        'mail',
        'support',
        'static',
        'assets',
        'yonetim',
        'login',
        'register',
    ],

];
