<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Auth\Http\Middleware\EnsureNoTenantSessionOnRoot;
use App\Modules\Tenancy\Http\Middleware\ResolveTenantHost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Files loaded here do NOT inherit the web group automatically,
            // so it is applied explicitly (StartSession, CSRF, bindings...).
            Route::middleware('web')->group(base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Tenant resolution runs before sessions, bindings and policies.
        $middleware->prepend(ResolveTenantHost::class);

        // Proxy configuration point: TRUSTED_PROXIES must be a REAL container
        // environment variable (not just a .env file entry — the .env file
        // loads after this closure runs). env()/config() cannot be used here
        // because the container does not exist yet, so the OS environment is
        // read directly. Default is empty = trust none, which makes
        // X-Forwarded-Host never authoritative. Never configure '*'.
        $trusted = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) ($_SERVER['TRUSTED_PROXIES'] ?? ''))
        )));

        if ($trusted !== []) {
            $middleware->trustProxies(at: $trusted);
        }

        $middleware->web(append: [
            HandleAppearance::class,
            // Before HandleInertiaRequests: Inertia shares auth.user on the
            // way IN, so tenant-bound auth replayed onto root must already
            // be cleared here (session is started by this point).
            EnsureNoTenantSessionOnRoot::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
