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
 * Guard for tenant guest pages (login, forgot/reset password, GET and POST).
 *
 * - No session: continue as guest.
 * - Already authenticated as THIS tenant's owner: redirect to /yonetim.
 * - Already authenticated as anyone else (another tenant's owner or a
 *   platform admin): the session does not belong on this host, so end it
 *   (logout, invalidate, rotate) and continue as guest instead of leaking
 *   the foreign identity into this tenant's pages.
 */
class TenantGuest
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User) {
            $tenant = TenantContext::current();

            if ($tenant !== null
                && $user->role === User::ROLE_TENANT_OWNER
                && (int) $user->tenant_id === (int) $tenant->getKey()
                && $request->getHost() === $request->session()->get('tenant_host', $request->getHost())
            ) {
                return redirect()->to(TenantUrl::to($tenant, '/yonetim'));
            }

            $this->endSession($request);
        }

        return $next($request);
    }

    private function endSession(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
