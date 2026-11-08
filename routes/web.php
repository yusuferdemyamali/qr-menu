<?php

use App\Modules\Auth\Http\Controllers\FindBusinessController;
use App\Modules\Auth\Http\Controllers\RegistrationController;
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
    Route::inertia('/', 'welcome')->name('home');

    Route::get('/kayit', [RegistrationController::class, 'show'])->name('register');
    Route::post('/kayit', [RegistrationController::class, 'store'])->middleware('throttle:registration');

    Route::get('/giris', [FindBusinessController::class, 'show'])->name('find-business');
    Route::post('/giris', [FindBusinessController::class, 'store'])->middleware('throttle:find-business');
});
