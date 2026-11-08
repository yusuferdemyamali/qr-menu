<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Models\User;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guard for every authenticated tenant-management request.
 *
 * The session is bound to the tenant host: the authenticated user must be
 * a tenant_owner whose tenant_id equals the current tenant from the
 * trusted host, AND the session tenant marker (written at login) must
 * agree when present. A session cookie manually replayed on another
 * tenant's host is therefore rejected: the foreign identity is logged
 * out (invalidate + rotate) and sent to that host's login page.
 *
 * Platform admins can never enter a tenant panel as owners.
 */
class RequiresTenantOwner
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();

        $marker = $request->hasSession() ? $request->session()->get('tenant_id') : null;

        $valid = $user instanceof User
            && $user->role === User::ROLE_TENANT_OWNER
            && (int) $user->tenant_id === (int) $tenant->getKey()
            && ($marker === null || (int) $marker === (int) $tenant->getKey());

        if (! $valid) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->to(TenantUrl::to($tenant, '/yonetim/giris'));
        }

        return $next($request);
    }
}
