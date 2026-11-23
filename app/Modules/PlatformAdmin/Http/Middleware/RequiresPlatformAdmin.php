<?php

namespace App\Modules\PlatformAdmin\Http\Middleware;

use App\Models\User;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guard for every protected platform-admin request (root domain only).
 *
 * Only a platform_admin with a NULL tenant_id passes. Tenant owners,
 * guests and any tenant-bound session are logged out (invalidate +
 * rotate) and sent to the fixed root admin login — never leaking
 * business data. Runs on root admin routes before any tenant binding
 * or business data is resolved.
 */
class RequiresPlatformAdmin
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Admin lives only on the root domain; a tenant context here means
        // the route is misused — fail closed to the admin login.
        if (TenantContext::check()) {
            $this->endSession($request);

            return redirect()->to(TenantUrl::root('/admin/giris'));
        }

        $user = Auth::guard('web')->user();

        $valid = $user instanceof User
            && $user->role === User::ROLE_PLATFORM_ADMIN
            && $user->getAttribute('tenant_id') === null;

        if (! $valid) {
            $this->endSession($request);

            return redirect()->to(TenantUrl::root('/admin/giris'));
        }

        // A valid admin never carries tenant host markers; drop them if a
        // replay left them behind, keeping the admin session intact.
        if ($request->hasSession()) {
            $request->session()->forget(['tenant_id', 'tenant_host']);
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
