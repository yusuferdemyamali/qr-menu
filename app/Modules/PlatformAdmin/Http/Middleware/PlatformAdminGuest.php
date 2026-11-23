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
 * Guest guard for the root admin login (GET and POST).
 *
 * - Already authenticated as a valid platform_admin (NULL tenant): go to /admin.
 * - Already authenticated as anyone else (tenant owner or mismatched):
 *   the session does not belong on the root admin login, so end it
 *   (logout, invalidate, rotate) and continue as guest instead of leaking
 *   the foreign identity into the admin login page.
 */
class PlatformAdminGuest
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User) {
            $valid = ! TenantContext::check()
                && $user->role === User::ROLE_PLATFORM_ADMIN
                && $user->getAttribute('tenant_id') === null;

            if ($valid) {
                return redirect()->to(TenantUrl::root('/admin'));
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
