<?php

namespace App\Providers;

use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Host-only session cookies in every runtime, irrespective of ENV:
        // a session cookie must never be shared with a parent domain.
        config(['session.domain' => null]);

        // Strict password floor in ALL environments (no external
        // uncompromised lookup dependency): min 12, same for register/reset.
        Password::defaults(fn (): Password => Password::min(12));
    }

    /**
     * Meaningful throttles: login is keyed by tenant + email + IP so one
     * attacker's failures never lock out another tenant's owner.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('tenant-login', function (Request $request): Limit {
            $key = implode('|', [
                (string) (TenantContext::id() ?? $request->getHost()),
                mb_strtolower(trim((string) $request->input('email'))),
                (string) $request->ip(),
            ]);

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('tenant-password', function (Request $request): Limit {
            $key = implode('|', [
                (string) (TenantContext::id() ?? $request->getHost()),
                (string) $request->ip(),
            ]);

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('registration', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('find-business', function (Request $request): Limit {
            return Limit::perMinute(20)->by((string) $request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request): Limit {
            $email = $request->input('email');

            $key = implode('|', [
                mb_strtolower(trim(is_string($email) ? $email : '')),
                (string) $request->ip(),
            ]);

            return Limit::perMinute(5)->by($key);
        });
    }
}
