<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\I18n\Locales;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantFinder\HostTenantFinder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First middleware in the global stack: resolves the tenant from the
 * trusted host BEFORE sessions, route binding and policies run.
 *
 * - Forces host-only session cookies (session.domain = null) on every
 *   request, irrespective of ENV, so cookies are never shared with a
 *   parent domain or sibling subdomain.
 * - Clears any stale Spatie tenant context before resolving.
 * - Unknown, malformed or tampered hosts (incl. bad X-Forwarded-Host,
 *   which is never authoritative — no proxy is trusted by default) => 404.
 * - Known but inactive tenants => 503 neutral unavailable screen (no tenant
 *   context, no session-dependent data): response()->view(
 *   'public.unavailable', [], 503) with private/no-store + noindex, before
 *   sessions, route binding, controllers, previews and media. Unknown hosts
 *   stay 404 and are never confused with inactive ones.
 * - Spatie current/forget lifecycle runs in try/finally so errors can
 *   never leave a stale tenant behind in this process.
 */
class ResolveTenantHost
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Host-only cookies: never let a session cookie escape to a parent domain.
        config(['session.domain' => null]);

        // Clean before each request: no stale context, ever.
        TenantContext::forget();

        // i18n Phase 01: responses rendered from THIS middleware (unknown
        // host 404, inactive-tenant 503) never reach SetLocale (web stack),
        // so resolve the guest cookie locale here for their display
        // language. Read-only: host + cookie only, never tenant_id, and it
        // cannot influence resolution below. SetLocale re-resolves
        // (user > cookie > default) for all normal requests afterwards.
        // fromRawCookie: this middleware runs before EncryptCookies, so the
        // bag still holds the encrypted value here.
        app()->setLocale(Locales::fromRawCookie($request) ?? Locales::default());

        $parsed = HostTenantFinder::parse($request);

        if ($parsed === null) {
            abort(404);
        }

        if ($parsed['slug'] === null) {
            $request->attributes->set('tenant_scope', 'root');

            return $next($request);
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->where('slug', $parsed['slug'])->first();

        if ($tenant === null) {
            abort(404);
        }

        if (! $tenant->is_active) {
            // Known inactive tenant: neutral 503 with no tenant context so
            // nothing downstream (session guards, bindings, controllers,
            // previews, media) can serve or mutate its content. Headers keep
            // the screen out of indexes and private caches. Long-lived
            // public media caches (e.g. immutable branding/product images)
            // may still serve a previously cached 200 until they expire;
            // no Phase 09 cache project is started here.
            TenantContext::forget();

            return response()->view('public.unavailable', [], 503, [
                'Cache-Control' => 'private, no-store',
                'X-Robots-Tag' => 'noindex',
            ]);
        }

        $request->attributes->set('tenant_scope', 'tenant');

        try {
            $tenant->makeCurrent();

            return $next($request);
        } finally {
            TenantContext::forget();
        }
    }
}
