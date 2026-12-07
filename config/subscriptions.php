<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Legacy cutoff (Faz 10.2)
    |--------------------------------------------------------------------------
    |
    | Grandfather line for pre-subscription tenants: a tenant with NO active
    | subscription whose created_at is at or before this datetime keeps full
    | access (quotas unlimited, every feature allowed, all themes).
    |
    | - null (default): no legacy — a planless tenant has zero paid rights.
    | - datetime string (e.g. "2026-01-01 00:00:00", app timezone): tenants
    |   created at/before it are legacy; tenants created after it are not.
    | - unparseable values are treated as null (fail closed, never legacy).
    |
    | Server-side only; never expose this to the client.
    |
    */

    'legacy_cutoff' => env('SUBSCRIPTIONS_LEGACY_CUTOFF'),

];
