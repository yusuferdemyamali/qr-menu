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

        // SEC-002: gentle public throttles. Restaurant visitors share
        // egress IPs (one NAT per venue, dozens of phones), so the
        // ceilings are deliberately far above any plausible legitimate
        // per-IP rate — they exist to cap unbounded scraping and the
        // full-render/rendition CPU surface per client, never to shape
        // real visitor traffic. Buckets are keyed per tenant + IP where
        // a tenant context exists, so one tenant's abuse neither locks
        // out another tenant's menu nor shares a bucket with it.
        // Failure-mode contract (with WS-E reliability): limiters run on
        // the configured cache store; if that store is unreachable the
        // request fails closed (error response) rather than silently
        // bypassing the limit. Any Redis-outage fallback is WS-E's
        // decision to make centrally — never a catch-and-allow here.
        RateLimiter::for('public-menu', function (Request $request): Limit {
            $key = implode('|', [
                (string) (TenantContext::id() ?? $request->getHost()),
                (string) $request->ip(),
            ]);

            return Limit::perMinute(300)->by($key);
        });

        RateLimiter::for('public-media', function (Request $request): Limit {
            // A menu page load fetches many images at once and a shared
            // venue NAT multiplies that (a full house scanning menus at
            // once is ~100 clients x ~30 images inside one minute), hence
            // the much higher ceiling: it only bites sustained scraping /
            // rendition-miss loops. If a ceiling is ever hit legitimately,
            // browsers do not retry <img> requests, so the worst case is
            // broken images on that first load that heal on reload —
            // fail-safe, never a wrong image. Raise with traffic evidence.
            $key = implode('|', [
                (string) (TenantContext::id() ?? $request->getHost()),
                (string) $request->ip(),
            ]);

            return Limit::perMinute(3000)->by($key);
        });

        RateLimiter::for('public-demo', function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) $request->ip());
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
