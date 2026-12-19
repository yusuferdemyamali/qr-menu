<?php

use App\Modules\Business\Http\Controllers\BusinessMediaController;
use App\Modules\Menu\Http\Controllers\MenuProductImageController;
use App\Modules\Pages\Http\Controllers\PageBlockImageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Tenant Media Routes ({slug}.BASE_DOMAIN)
|--------------------------------------------------------------------------
|
| WS-C / PERF-002: public image bytes are read-only, host-tenant-scoped
| GETs that need no session, cookie, CSRF token or Inertia share. They are
| deliberately NOT wrapped in the `web` group: StartSession would open and
| persist a DB session and emit Set-Cookie on every <img> request (30+ per
| menu view). This file loads under the shared stateless `public` group
| (bootstrap/app.php): cookie decryption/queueing, root-session replay
| hygiene, SubstituteBindings, SecurityHeaders, appearance, public locale,
| preload link headers and the stateless public form token. On image
| responses the form-token cookie is never issued (HTML only), and
| SecurityHeaders never overwrites controller headers (Cache-Control/ETag).
|
| - SubstituteBindings: tenant-scoped {product}/{block} bindings (foreign
|   IDs => 404) registered in AppServiceProvider::boot.
| - SecurityHeaders: same baseline headers as the web group.
|
| Global ResolveTenantHost still runs first (unknown host 404, inactive
| tenant 503 before bindings/controller), the throttle keeps the abuse
| ceiling, and every controller re-checks visibility/publication/ownership
| from fresh DB rows BEFORE any ETag/304 shortcut.
*/

$baseDomain = (string) config('app.base_domain');

Route::domain('{slug}.'.$baseDomain)->group(function (): void {
    // Public branding images: current active host tenant only, no auth.
    Route::get('/medya/{kind}', [BusinessMediaController::class, 'show'])
        ->where('kind', 'logo|cover')
        ->middleware('throttle:public-media')
        ->name('tenant.media');

    // Public product images: current tenant only AND visible product in a
    // visible category, otherwise 404. No auth by design.
    Route::get('/medya/urun/{product}', [MenuProductImageController::class, 'public'])
        ->whereNumber('product')
        ->middleware('throttle:public-media')
        ->name('tenant.product-media');

    // Public page block images (Phase 06): current tenant only AND the
    // block's page published, otherwise 404. No auth by design.
    Route::get('/medya/sayfa/{block}/{slot}', [PageBlockImageController::class, 'public'])
        ->whereNumber(['block', 'slot'])
        ->middleware('throttle:public-media')
        ->name('tenant.page-media');
});
