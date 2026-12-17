<?php

use App\Modules\Business\Http\Controllers\BusinessMediaController;
use App\Modules\Menu\Http\Controllers\MenuProductImageController;
use App\Modules\Menu\Http\Controllers\PublicMenuController;
use App\Modules\Pages\Http\Controllers\PageBlockImageController;
use App\Modules\Pages\Http\Controllers\PublicPageController;
use App\Modules\Pages\PageSlug;
use App\Modules\Showcase\Http\Controllers\DemoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public stateless routes (WS-B)
|--------------------------------------------------------------------------
|
| Loaded with the `public` middleware group (no StartSession, no DB
| session rows, no CSRF/session state). Everything here is anonymous,
| read-only HTML/media: platform landing, /demo, tenant menu/page and
| public media. Management, auth and /locale stay in the web stack.
|
| Tenant route-model bindings live in AppServiceProvider::boot (always
| executed, cached routes included) — never here.
*/

$baseDomain = (string) config('app.base_domain');

Route::domain($baseDomain)->group(function (): void {
    Route::view('/', 'platform.landing')->name('home');

    // Public read-only live demo (Phase 03 showcase): synthetic Avlu menu
    // through the real public.menu Blade. No auth, no writes, no session.
    Route::get('/demo', DemoController::class)
        ->middleware('throttle:public-demo')
        ->name('demo');
});

Route::domain('{slug}.'.$baseDomain)->group(function (): void {
    // Public tenant menu root (Phase 04): server-rendered Blade.
    // SEC-002: gentle per-tenant+IP ceiling (see AppServiceProvider).
    Route::get('/', [PublicMenuController::class, 'show'])
        ->middleware('throttle:public-menu')
        ->name('tenant.menu');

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

    // Public page (Phase 06): published pages only (drafts 404, even for
    // the owner). Catchall LAST so /yonetim/* and /medya/* win; the menu
    // root (/) above is unchanged. Reserved/system heads are excluded at
    // route matching (PageSlug::routePattern) so they keep router-level
    // 404/405 instead of being swallowed by the catchall.
    Route::get('/{pageSlug}', [PublicPageController::class, 'show'])
        ->where('pageSlug', PageSlug::routePattern())
        ->middleware('throttle:public-menu')
        ->name('tenant.page');
});
