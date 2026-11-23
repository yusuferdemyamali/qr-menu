<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Models\User;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Root-domain session hygiene.
 *
 * Runs in the web stack (after StartSession) on every host, but only acts
 * on the root domain: no tenant authentication exists there in Phase 02.
 * Tenant hosts legitimately carry tenant sessions and are never touched
 * here. Phase 08: a valid root platform_admin (NULL tenant_id) session is
 * preserved; any tenant session or other foreign identity is cleared.
 *
 * A request that arrives on BASE_DOMAIN carrying a tenant session (manual
 * cookie replay) or resolving any non-admin authenticated user must not
 * inherit or expose owner auth. The foreign identity is cleared (logout,
 * invalidate, rotate) and the request continues as guest, keeping the
 * shared Inertia auth.user null on root. Tenant host markers are always
 * cleaned on root, even for the preserved admin session.
 */
class EnsureNoTenantSessionOnRoot
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! TenantContext::check() && $request->hasSession()) {
            $user = Auth::guard('web')->user();

            $isValidAdmin = $user instanceof User
                && $user->role === User::ROLE_PLATFORM_ADMIN
                && $user->getAttribute('tenant_id') === null;

            if ($isValidAdmin) {
                $request->session()->forget(['tenant_id', 'tenant_host']);

                return $next($request);
            }

            $foreign = $request->session()->has('tenant_id')
                || $request->session()->has('tenant_host')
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
