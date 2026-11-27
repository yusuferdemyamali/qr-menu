<?php

use App\Modules\Auth\Http\Controllers\FindBusinessController;
use App\Modules\Auth\Http\Controllers\RegistrationController;
use App\Modules\PlatformAdmin\Http\Controllers\AdminBusinessController;
use App\Modules\PlatformAdmin\Http\Controllers\AdminLoginController;
use App\Modules\PlatformAdmin\Http\Middleware\PlatformAdminGuest;
use App\Modules\PlatformAdmin\Http\Middleware\RequiresPlatformAdmin;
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

    Route::get('/kayit', [RegistrationController::class, 'show'])->name('register');
    Route::post('/kayit', [RegistrationController::class, 'store'])->middleware('throttle:registration');

    Route::get('/giris', [FindBusinessController::class, 'show'])->name('find-business');
    Route::post('/giris', [FindBusinessController::class, 'store'])->middleware('throttle:find-business');

    // Platform admin (Phase 08): root domain only, no public registration.
    Route::middleware([PlatformAdminGuest::class])->group(function (): void {
        Route::get('/admin/giris', [AdminLoginController::class, 'show'])->name('admin.login');
        Route::post('/admin/giris', [AdminLoginController::class, 'store'])->middleware('throttle:admin-login');
    });

    Route::middleware([RequiresPlatformAdmin::class])->group(function (): void {
        Route::get('/admin', [AdminBusinessController::class, 'index'])->name('admin.businesses.index');
        Route::get('/admin/isletmeler/{tenant}', [AdminBusinessController::class, 'show'])
            ->whereNumber('tenant')
            ->name('admin.businesses.show');
        Route::patch('/admin/isletmeler/{tenant}/durum', [AdminBusinessController::class, 'updateStatus'])
            ->whereNumber('tenant')
            ->name('admin.businesses.status');
        Route::post('/admin/cikis', [AdminLoginController::class, 'destroy'])->name('admin.logout');
    });
});
