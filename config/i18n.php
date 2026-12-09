<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Menuvilla interface locales (i18n Phase 01)
    |--------------------------------------------------------------------------
    |
    | Exactly two supported interface locales. Default and fallback are both
    | 'en' (APP_LOCALE default stays 'en'; no env value is required for
    | English to work). Marketing/product copy translation is a separate
    | lane — this file only drives locale resolution, the <html lang>
    | attributes, Inertia shares and mail locale.
    |
    */

    'supported_locales' => ['en', 'tr'],

    'default' => 'en',

    'fallback' => 'en',

    /*
    | Guest persistence: host-only cookie (session domain is forced null, so
    | the cookie never crosses subdomains) with SameSite=Lax, Secure in
    | production. It survives EnsureNoTenantSessionOnRoot session
    | invalidation on the root domain by design (it is not session state).
    */

    'cookie' => 'menuvilla_locale',

    'cookie_ttl_minutes' => 60 * 24 * 365,

    'og_locales' => [
        'en' => 'en_US',
        'tr' => 'tr_TR',
    ],

];
