<?php

use App\Http\Controllers\LocaleController;
use App\Modules\Auth\Http\Controllers\FindBusinessController;
use App\Modules\Auth\Http\Controllers\RegistrationController;
use App\Modules\PlatformAdmin\Http\Controllers\AdminBusinessController;
use App\Modules\PlatformAdmin\Http\Controllers\AdminLoginController;
use App\Modules\PlatformAdmin\Http\Controllers\AdminSubscriptionController;
use App\Modules\PlatformAdmin\Http\Middleware\PlatformAdminGuest;
use App\Modules\PlatformAdmin\Http\Middleware\RequiresPlatformAdmin;
use App\Modules\Showcase\Http\Controllers\DemoController;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Root Domain Routes (BASE_DOMAIN only)
|--------------------------------------------------------------------------
|
| Public entry points: landing, business registration and business lookup.
| No authenticated tenant management ever happens here.
*/

$baseDomain = (string) config('app.base_domain');

Route::domain($baseDomain)->group(function (): void {
    Route::view('/', 'platform.landing')->name('home');

    // Public read-only live demo (Phase 03 showcase): synthetic Avlu menu
    // through the real public.menu Blade. No auth, no writes, no session.
    Route::get('/demo', DemoController::class)
        ->middleware('throttle:public-demo')
        ->name('demo');

    Route::get('/kayit', [RegistrationController::class, 'show'])->name('register');
    Route::post('/kayit', [RegistrationController::class, 'store'])->middleware('throttle:registration');

    Route::get('/giris', [FindBusinessController::class, 'show'])->name('find-business');
    Route::post('/giris', [FindBusinessController::class, 'store'])->middleware('throttle:find-business');

    // Platform admin (Phase 08): root domain only, no public registration.
    Route::middleware([PlatformAdminGuest::class])->group(function (): void {
        Route::get('/admin/giris', [AdminLoginController::class, 'show'])->name('admin.login');
        Route::post('/admin/giris', [AdminLoginController::class, 'store'])->middleware('throttle:admin-login');
    });

    // SEC-003: see tenant routes — revocation applies to admin panel only.
    Route::middleware([AuthenticateSession::class, RequiresPlatformAdmin::class])->group(function (): void {
        Route::get('/admin', [AdminBusinessController::class, 'index'])->name('admin.businesses.index');
        Route::get('/admin/isletmeler/{tenant}', [AdminBusinessController::class, 'show'])
            ->whereNumber('tenant')
            ->name('admin.businesses.show');
        Route::patch('/admin/isletmeler/{tenant}/durum', [AdminBusinessController::class, 'updateStatus'])
            ->whereNumber('tenant')
            ->name('admin.businesses.status');
        Route::post('/admin/abonelikler/ata', [AdminSubscriptionController::class, 'assign'])->name('admin.subscriptions.assign');
        Route::post('/admin/abonelikler/degistir', [AdminSubscriptionController::class, 'change'])->name('admin.subscriptions.change');
        Route::post('/admin/abonelikler/uzat', [AdminSubscriptionController::class, 'extend'])->name('admin.subscriptions.extend');
        Route::post('/admin/abonelikler/yenile', [AdminSubscriptionController::class, 'renew'])->name('admin.subscriptions.renew');
        Route::post('/admin/abonelikler/iptal-planla', [AdminSubscriptionController::class, 'scheduleCancel'])->name('admin.subscriptions.cancel');
        Route::post('/admin/abonelikler/bekleyen-iptal', [AdminSubscriptionController::class, 'cancelPending'])->name('admin.subscriptions.cancel-pending');
        Route::post('/admin/abonelikler/legacy-gecis', [AdminSubscriptionController::class, 'migrateLegacy'])->name('admin.subscriptions.migrate');
        Route::post('/admin/cikis', [AdminLoginController::class, 'destroy'])->name('admin.logout');
    });
});

/*
|--------------------------------------------------------------------------
| Explicit locale switch (i18n Phase 01)
|--------------------------------------------------------------------------
|
| Host-agnostic on purpose: the same route serves BASE_DOMAIN and every
| tenant host, so the switch redirects back on the SAME host/page and can
| never carry a session across tenants. Validated input (in:en,tr) only.
*/
Route::match(['post', 'put'], '/locale', [LocaleController::class, 'update'])->name('locale.update');
