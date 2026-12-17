<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequestObservability;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Modules\Auth\Http\Middleware\EnsureNoTenantSessionOnRoot;
use App\Modules\Tenancy\Http\Middleware\ResolveTenantHost;
use App\Shared\Http\TrustedProxyParser;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

return Application::configure(basePath: dirname(__DIR__))
    // Event discovery for app/Listeners (LogSecurityEvents). Already the
    // framework default in Application::configure; stated explicitly so
    // the security-event trail never silently depends on a default.
    ->withEvents()
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Readiness (WS-E / REL-003): separate from liveness `/up`.
            // No web group — no session, no cookies, no tenant DB writes;
            // the global tenant-host middleware still requires a valid
            // base/tenant Host, exactly like `/up` probes. Database is
            // required; Redis is reported as degraded-but-ready because
            // throttles/sessions are DB-backed and cache loss is
            // degradable (renditions fall back to originals). The payload
            // is machine-readable and contains no configuration values.
            Route::get('/ready', function () {
                $database = 'up';

                try {
                    DB::connection()->select('select 1');
                } catch (Throwable) {
                    $database = 'down';
                }

                $limiterStore = (string) (config('cache.limiter') ?? config('cache.default'));
                $limiterDefinition = (array) config(
                    'cache.stores.'.$limiterStore,
                    [],
                );
                $redisBacked = $limiterStore === 'redis'
                    || config('cache.default') === 'redis'
                    || (($limiterDefinition['driver'] ?? null) === 'failover'
                        && in_array('redis', $limiterDefinition['stores'] ?? [], true));

                $cache = 'disabled';

                if ($redisBacked) {
                    try {
                        Redis::connection('cache')->ping();
                        $cache = 'up';
                    } catch (Throwable) {
                        $cache = 'degraded';
                    }
                }

                return response()->json([
                    'status' => $database === 'up' ? 'ready' : 'not_ready',
                    'database' => $database,
                    'cache' => $cache,
                ], $database === 'up' ? 200 : 503);
            });

            // Files loaded here do NOT inherit the web group automatically,
            // so it is applied explicitly (StartSession, CSRF, bindings...).
            Route::middleware('web')->group(base_path('routes/tenant.php'));

            // WS-C / PERF-002: public media are session-less GETs. The
            // `tenant-media` group (defined above) keeps bindings + security
            // headers without StartSession/cookies/CSRF/Inertia.
            Route::middleware('tenant-media')->group(base_path('routes/media.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // SEC-003: when AuthenticateSession revokes a stale session (or
        // any guest redirect fires), land on the SAME host's login
        // screen — tenant host -> tenant login, base host -> platform
        // admin login. This must be set here: the framework registers
        // its own redirectGuestsTo(route('login')) default in the same
        // afterResolving step before this callback runs, and there is
        // no route named 'login' in this app.
        $middleware->redirectGuestsTo(function (Request $request): string {
            $baseDomain = (string) config('app.base_domain', 'localhost');
            $path = $request->getHost() === $baseDomain ? '/admin/giris' : '/yonetim/giris';

            return $request->getSchemeAndHttpHost().$path;
        });

        // Correlation ID + bounded slow-request logging on every request
        // (cheap; health paths excluded from slow logging). No session,
        // tenant or auth semantics.
        $middleware->append(RequestObservability::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Tenant resolution runs before sessions, bindings and policies.
        $middleware->prepend(ResolveTenantHost::class);

        // Proxy configuration point: TRUSTED_PROXIES must be a REAL container
        // environment variable (not just a .env file entry — the .env file
        // loads after this closure runs). env()/config() cannot be used here
        // because the container does not exist yet, so the OS environment is
        // read directly ($_SERVER, then $_ENV, then getenv). Only valid
        // explicit IPs/CIDRs are trusted; '*', blanks and invalid values
        // are dropped fail-closed. Default is empty = trust none, which
        // makes X-Forwarded-Host never authoritative. Never configure '*'.
        $trusted = TrustedProxyParser::fromServerEnvironment();

        if ($trusted !== []) {
            $middleware->trustProxies(at: $trusted);

            // TrustProxies must run BEFORE tenant resolution on every
            // request: ResolveTenantHost is prepended (first in the global
            // stack) while the framework's TrustProxies entry sorts after
            // prepends, so without this the tenant would resolve from the
            // direct Host even behind an operator-trusted proxy (and static
            // trust state could leak across requests). Prepending here puts
            // TrustProxies first; array_unique keeps its single first slot.
            $middleware->prepend(TrustProxies::class);
        }

        // WS-C / PERF-002: minimal stateless stack for public media GETs
        // (routes/media.php). No session, no cookies, no CSRF, no Inertia
        // share: an <img> request must not create/persist a DB session. The
        // same baseline security headers as `web` are kept; SecurityHeaders
        // never overwrites controller headers (Cache-Control/ETag).
        $middleware->group('tenant-media', [
            SubstituteBindings::class,
            SecurityHeaders::class,
        ]);

        $middleware->web(append: [
            // SEC-001: response security headers (see SecurityHeaders).
            SecurityHeaders::class,
            HandleAppearance::class,
            // Before HandleInertiaRequests: Inertia shares auth.user on the
            // way IN, so tenant-bound auth replayed onto root must already
            // be cleared here (session is started by this point).
            EnsureNoTenantSessionOnRoot::class,
            // i18n Phase 01: tenant already resolved (global), root
            // session hygiene done, Inertia shares not yet built.
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Controlled 503 for dependency connection failures (WS-E /
        // REL-003): a Redis/PostgreSQL outage must surface as a localized
        // service-unavailable page — never a raw 500 or stack trace, in
        // any APP_DEBUG mode. Only connection-class failures match;
        // query/programming errors keep the default handling. The
        // exception is still reported/logged by the framework.
        $exceptions->renderable(function (Throwable $e, Request $request) {
            $isRedisConnection = in_array($e::class, [
                'Predis\Connection\ConnectionException',
                'Predis\TimeoutException',
                'RedisException',
            ], true) || str_starts_with($e::class, 'Predis\Connection\\');

            $isDatabaseConnection = ($e instanceof QueryException || $e instanceof PDOException)
                && preg_match('/SQLSTATE\[08|Connection refused|timed out|timeout expired|could not connect|server closed the connection|No such host/i', $e->getMessage()) === 1;

            if (! $isRedisConnection && ! $isDatabaseConnection) {
                return null;
            }

            $response = ($request->is('api/*') || $request->expectsJson())
                ? response()->json(['message' => __('errors.503.message')], 503)
                : response()->view('errors.503', [], 503);

            // Exceptions bypass the observability middleware's post-processing,
            // so attach the correlation id here when one was assigned.
            $requestId = $request->attributes->get('request_id');

            if (is_string($requestId) && $requestId !== '') {
                $response->headers->set('X-Request-Id', $requestId);
            }

            return $response;
        });
    })->create();
