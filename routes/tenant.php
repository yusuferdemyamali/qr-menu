<?php

use App\Modules\Auth\Http\Controllers\TenantLoginController;
use App\Modules\Auth\Http\Controllers\TenantPasswordResetController;
use App\Modules\Auth\Http\Middleware\RequiresTenantOwner;
use App\Modules\Auth\Http\Middleware\TenantGuest;
use App\Modules\Business\Http\Controllers\BusinessMediaController;
use App\Modules\Business\Http\Controllers\BusinessSettingsController;
use App\Modules\Menu\Http\Controllers\MenuCategoryController;
use App\Modules\Menu\Http\Controllers\MenuController;
use App\Modules\Menu\Http\Controllers\MenuProductController;
use App\Modules\Menu\Http\Controllers\MenuProductImageController;
use App\Modules\Menu\Http\Controllers\PublicMenuController;
use Illuminate\Session\Middleware\AuthenticateSession;
use App\Modules\Pages\Http\Controllers\PageBlockController;
use App\Modules\Pages\Http\Controllers\PageBlockImageController;
use App\Modules\Pages\Http\Controllers\PageController;
use App\Modules\Pages\Http\Controllers\PublicPageController;
use App\Modules\Pages\PageSlug;
use App\Modules\QrCode\Http\Controllers\QrCodeController;
use App\Modules\Subscriptions\Http\Controllers\SubscriptionController;
use App\Modules\Tenancy\Http\Controllers\DashboardController;
use App\Modules\Themes\Http\Controllers\ThemePreviewController;
use App\Modules\Themes\Http\Controllers\ThemeSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Domain Routes ({slug}.BASE_DOMAIN)
|--------------------------------------------------------------------------
|
| Every route is served under the tenant resolved from the trusted host by
| ResolveTenantHost (global). {category}, {product}, {page} and {block} use
| tenant-scoped explicit bindings registered in AppServiceProvider::boot
| (provider boot always runs; a cached route table never executes this
| file, so bindings cannot live here): foreign IDs resolve to 404, never
| to another tenant's rows. Controllers read the bound model from the
| request (never from a positional scalar) because the {slug} domain
| placeholder occupies the first route parameter.
*/

// Tenant route-model bindings live in AppServiceProvider::boot (always
// executed, cached routes included) — never here, where route:cache would
// silently drop them.

$baseDomain = (string) config('app.base_domain');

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

    Route::middleware([TenantGuest::class])->group(function (): void {
        Route::get('/yonetim/giris', [TenantLoginController::class, 'show'])->name('tenant.login');
        Route::post('/yonetim/giris', [TenantLoginController::class, 'store'])->middleware('throttle:tenant-login');

        Route::get('/yonetim/sifremi-unuttum', [TenantPasswordResetController::class, 'requestShow'])->name('tenant.password.request');
        Route::post('/yonetim/sifremi-unuttum', [TenantPasswordResetController::class, 'requestStore'])->middleware('throttle:tenant-password');

        Route::get('/yonetim/sifre-sifirla/{token}', [TenantPasswordResetController::class, 'resetShow'])->name('tenant.password.reset');
        Route::post('/yonetim/sifre-sifirla', [TenantPasswordResetController::class, 'resetStore'])->middleware('throttle:tenant-password');
    });

    // SEC-003: AuthenticateSession runs ONLY on management routes — a
    // session whose password hash changed elsewhere (reset on another
    // device) is revoked here and redirected to this host's login.
    // Public routes intentionally skip it: a stale owner cookie must
    // never block the public menu/media (treated as guest there).
    Route::middleware([AuthenticateSession::class, RequiresTenantOwner::class])->group(function (): void {
        Route::get('/yonetim', [DashboardController::class, 'show'])->name('tenant.dashboard');
        Route::post('/yonetim/cikis', [TenantLoginController::class, 'destroy'])->name('tenant.logout');

        // Appearance (Phase 05): theme + color/font settings with a
        // read-only live preview through the real public renderer.
        Route::get('/yonetim/gorunum', [ThemeSettingsController::class, 'show'])->name('tenant.theme');
        Route::patch('/yonetim/gorunum', [ThemeSettingsController::class, 'update'])->name('tenant.theme.update');
        Route::get('/yonetim/gorunum/onizleme', [ThemePreviewController::class, 'show'])->name('tenant.theme.preview');

        // Subscription (Phase 10.1): JSON status + simulated first
        // activation behind the activation-mode gate in the controller.
        // Faz 10.4 lifecycle: upgrade immediate; downgrade/cycle at
        // period end; renew keeps remaining; cancel at period end.
        Route::get('/yonetim/abonelik', [SubscriptionController::class, 'show'])->name('tenant.subscription');
        Route::post('/yonetim/abonelik/ilk-aktivasyon', [SubscriptionController::class, 'activate'])->name('tenant.subscription.activate');
        Route::get('/yonetim/abonelik/onizleme', [SubscriptionController::class, 'preview'])->name('tenant.subscription.preview');
        Route::post('/yonetim/abonelik/yukselt', [SubscriptionController::class, 'upgrade'])->middleware('throttle:subscription-mutations')->name('tenant.subscription.upgrade');
        Route::post('/yonetim/abonelik/downgrade-planla', [SubscriptionController::class, 'scheduleDowngrade'])->middleware('throttle:subscription-mutations')->name('tenant.subscription.downgrade');
        Route::post('/yonetim/abonelik/periyot-degistir', [SubscriptionController::class, 'changeCycle'])->middleware('throttle:subscription-mutations')->name('tenant.subscription.cycle');
        Route::post('/yonetim/abonelik/yenile', [SubscriptionController::class, 'renew'])->middleware('throttle:subscription-mutations')->name('tenant.subscription.renew');
        Route::post('/yonetim/abonelik/iptal-planla', [SubscriptionController::class, 'scheduleCancel'])->middleware('throttle:subscription-mutations')->name('tenant.subscription.cancel');
        Route::post('/yonetim/abonelik/iptal-geri-al', [SubscriptionController::class, 'revokeCancel'])->middleware('throttle:subscription-mutations')->name('tenant.subscription.revoke');
        Route::post('/yonetim/abonelik/bekleyen-iptal', [SubscriptionController::class, 'cancelPending'])->middleware('throttle:subscription-mutations')->name('tenant.subscription.cancel-pending');

        // QR code (Phase 07): fixed public-menu target, local PNG/SVG only.
        Route::get('/yonetim/qr-kod', [QrCodeController::class, 'index'])->name('tenant.qr-code');
        Route::get('/yonetim/qr-kod/onizleme', [QrCodeController::class, 'preview'])->name('tenant.qr-code.preview');
        Route::get('/yonetim/qr-kod/indir/{format}', [QrCodeController::class, 'download'])->where('format', 'png|svg')->name('tenant.qr-code.download');

        Route::get('/yonetim/isletme-ayarlari', [BusinessSettingsController::class, 'show'])->name('tenant.settings');
        Route::patch('/yonetim/isletme-ayarlari', [BusinessSettingsController::class, 'update']);

        // Menu management (Phase 04). Reorder routes are registered BEFORE
        // the dynamic {category}/{product} routes so "siralama" is never
        // captured as an ID.
        Route::get('/yonetim/menu', [MenuController::class, 'index'])->name('tenant.menu.index');

        Route::post('/yonetim/menu/kategoriler', [MenuCategoryController::class, 'store'])->name('tenant.menu.categories.store');
        Route::patch('/yonetim/menu/kategoriler/siralama', [MenuCategoryController::class, 'reorder'])->name('tenant.menu.categories.reorder');
        Route::get('/yonetim/menu/kategoriler/{category}', [MenuCategoryController::class, 'show'])->whereNumber('category')->name('tenant.menu.categories.show');
        Route::patch('/yonetim/menu/kategoriler/{category}', [MenuCategoryController::class, 'update'])->whereNumber('category')->name('tenant.menu.categories.update');
        Route::delete('/yonetim/menu/kategoriler/{category}', [MenuCategoryController::class, 'destroy'])->whereNumber('category')->name('tenant.menu.categories.destroy');

        Route::post('/yonetim/menu/urunler', [MenuProductController::class, 'store'])->name('tenant.menu.products.store');
        Route::patch('/yonetim/menu/urunler/siralama', [MenuProductController::class, 'reorder'])->name('tenant.menu.products.reorder');
        Route::get('/yonetim/menu/urunler/{product}/gorsel', [MenuProductImageController::class, 'owner'])->whereNumber('product')->name('tenant.menu.products.image');
        Route::get('/yonetim/menu/urunler/{product}', [MenuProductController::class, 'show'])->whereNumber('product')->name('tenant.menu.products.show');
        Route::patch('/yonetim/menu/urunler/{product}', [MenuProductController::class, 'update'])->whereNumber('product')->name('tenant.menu.products.update');
        Route::delete('/yonetim/menu/urunler/{product}', [MenuProductController::class, 'destroy'])->whereNumber('product')->name('tenant.menu.products.destroy');

        // Page management (Phase 06). Reorder routes are registered BEFORE
        // the dynamic {page}/{block} routes so "siralama" is never
        // captured as an ID.
        Route::get('/yonetim/sayfalar', [PageController::class, 'index'])->name('tenant.pages.index');
        Route::post('/yonetim/sayfalar', [PageController::class, 'store'])->name('tenant.pages.store');
        Route::patch('/yonetim/sayfalar/siralama', [PageController::class, 'reorder'])->name('tenant.pages.reorder');
        Route::get('/yonetim/sayfalar/{page}', [PageController::class, 'edit'])->whereNumber('page')->name('tenant.pages.edit');
        Route::patch('/yonetim/sayfalar/{page}', [PageController::class, 'update'])->whereNumber('page')->name('tenant.pages.update');
        Route::delete('/yonetim/sayfalar/{page}', [PageController::class, 'destroy'])->whereNumber('page')->name('tenant.pages.destroy');

        Route::post('/yonetim/sayfalar/{page}/bloklar', [PageBlockController::class, 'store'])->whereNumber('page')->name('tenant.pages.blocks.store');
        Route::patch('/yonetim/sayfalar/{page}/bloklar/siralama', [PageBlockController::class, 'reorder'])->whereNumber('page')->name('tenant.pages.blocks.reorder');
        Route::get('/yonetim/sayfalar/{page}/bloklar/{block}/gorsel/{slot}', [PageBlockImageController::class, 'owner'])->whereNumber(['page', 'block', 'slot'])->name('tenant.pages.blocks.image');
        Route::patch('/yonetim/sayfalar/{page}/bloklar/{block}', [PageBlockController::class, 'update'])->whereNumber(['page', 'block'])->name('tenant.pages.blocks.update');
        Route::delete('/yonetim/sayfalar/{page}/bloklar/{block}', [PageBlockController::class, 'destroy'])->whereNumber(['page', 'block'])->name('tenant.pages.blocks.destroy');
    });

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
