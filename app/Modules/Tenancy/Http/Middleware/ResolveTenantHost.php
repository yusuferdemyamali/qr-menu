<?php

namespace App\Modules\Tenancy\Http\Middleware;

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
 * - Inactive tenants are indistinguishable from unknown ones => 404.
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

        if ($tenant === null || ! $tenant->is_active) {
            abort(404);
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
