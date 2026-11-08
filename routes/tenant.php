<?php

use App\Modules\Auth\Http\Controllers\TenantLoginController;
use App\Modules\Auth\Http\Controllers\TenantPasswordResetController;
use App\Modules\Auth\Http\Middleware\RequiresTenantOwner;
use App\Modules\Auth\Http\Middleware\TenantGuest;
use App\Modules\Business\Http\Controllers\BusinessMediaController;
use App\Modules\Business\Http\Controllers\BusinessSettingsController;
use App\Modules\Tenancy\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Domain Routes ({slug}.BASE_DOMAIN)
|--------------------------------------------------------------------------
|
| Every route is served under the tenant resolved from the trusted host by
| ResolveTenantHost (global). The public menu root stays an explicit 404
| until Phase 04 — no placeholder menu is rendered.
*/

$baseDomain = (string) config('app.base_domain');

Route::domain('{slug}.'.$baseDomain)->group(function (): void {
    // Public tenant root: not built until Phase 04.
    Route::get('/', fn (): never => abort(404));

    // Public branding images: current active host tenant only, no auth.
    Route::get('/medya/{kind}', [BusinessMediaController::class, 'show'])
        ->where('kind', 'logo|cover')
        ->name('tenant.media');

    Route::middleware([TenantGuest::class])->group(function (): void {
        Route::get('/yonetim/giris', [TenantLoginController::class, 'show'])->name('tenant.login');
        Route::post('/yonetim/giris', [TenantLoginController::class, 'store'])->middleware('throttle:tenant-login');

        Route::get('/yonetim/sifremi-unuttum', [TenantPasswordResetController::class, 'requestShow'])->name('tenant.password.request');
        Route::post('/yonetim/sifremi-unuttum', [TenantPasswordResetController::class, 'requestStore'])->middleware('throttle:tenant-password');

        Route::get('/yonetim/sifre-sifirla/{token}', [TenantPasswordResetController::class, 'resetShow'])->name('tenant.password.reset');
        Route::post('/yonetim/sifre-sifirla', [TenantPasswordResetController::class, 'resetStore'])->middleware('throttle:tenant-password');
    });

    Route::middleware([RequiresTenantOwner::class])->group(function (): void {
        Route::get('/yonetim', [DashboardController::class, 'show'])->name('tenant.dashboard');
        Route::post('/yonetim/cikis', [TenantLoginController::class, 'destroy'])->name('tenant.logout');
        Route::get('/yonetim/isletme-ayarlari', [BusinessSettingsController::class, 'show'])->name('tenant.settings');
        Route::patch('/yonetim/isletme-ayarlari', [BusinessSettingsController::class, 'update']);
    });
});
