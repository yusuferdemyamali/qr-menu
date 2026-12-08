<?php

namespace App\Providers;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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
        $this->configureTenantRouteBindings();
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
     * Tenant-scoped explicit route-model bindings (fail closed to 404).
     *
     * Registered here — NOT in routes/tenant.php — because a cached route
     * table never executes the route source files: bindings registered
     * there silently disappear under `route:cache` and every controller
     * reading a bound model receives the raw string instead (404). Provider
     * boot always runs, cached or not. Controllers keep reading the bound
     * model from the request (never a positional scalar) because the {slug}
     * domain placeholder occupies the first route parameter.
     */
    protected function configureTenantRouteBindings(): void
    {
        // Phase 04 menu bindings.
        Route::bind('category', function (string $value): Category {
            $category = (new Category)->resolveRouteBinding($value);

            if (! $category instanceof Category) {
                abort(404);
            }

            return $category;
        });

        Route::bind('product', function (string $value): Product {
            $product = (new Product)->resolveRouteBinding($value);

            if (! $product instanceof Product) {
                abort(404);
            }

            return $product;
        });

        // Phase 06 page/block bindings.
        Route::bind('page', function (string $value): Page {
            $page = (new Page)->resolveRouteBinding($value);

            if (! $page instanceof Page) {
                abort(404);
            }

            return $page;
        });

        Route::bind('block', function (string $value): PageBlock {
            $block = (new PageBlock)->resolveRouteBinding($value);

            if (! $block instanceof PageBlock) {
                abort(404);
            }

            return $block;
        });
    }

    /**
     * Meaningful throttles: login is keyed by tenant + email + IP so one
     * attacker's failures never lock out another tenant's owner.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('tenant-login', function (Request $request): Limit {
            // Hostile non-string email input (e.g. an array) must degrade to
            // an empty key segment — never a (string) cast, which emits an
            // "Array to string conversion" warning (same normalization as
            // the admin-login limiter below).
            $email = $request->input('email');

            $key = implode('|', [
                (string) (TenantContext::id() ?? $request->getHost()),
                mb_strtolower(trim(is_string($email) ? $email : '')),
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

        RateLimiter::for('subscription-mutations', function (Request $request): Limit {
            $key = implode('|', [
                (string) (TenantContext::id() ?? $request->getHost()),
                (string) $request->ip(),
            ]);

            return Limit::perMinute(20)->by($key);
        });
    }
}
