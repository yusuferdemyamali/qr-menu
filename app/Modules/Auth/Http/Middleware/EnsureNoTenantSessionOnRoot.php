<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Root-domain session hygiene.
 *
 * Runs in the web stack (after StartSession) on every host, but only acts
 * on the root domain: no authentication exists there in Phase 02. Tenant
 * hosts legitimately carry tenant sessions and are never touched here.
 *
 * A request that arrives on BASE_DOMAIN carrying a tenant session (manual
 * cookie replay) or resolving any authenticated user must not inherit or
 * expose owner auth. The foreign identity is cleared (logout, invalidate,
 * rotate) and the request continues as guest, keeping the shared Inertia
 * auth.user null on root.
 */
class EnsureNoTenantSessionOnRoot
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! TenantContext::check() && $request->hasSession()) {
            $foreign = $request->session()->has('tenant_id')
                || Auth::guard('web')->check();

            if ($foreign) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return $next($request);
    }
}
