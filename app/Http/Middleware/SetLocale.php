<?php

namespace App\Http\Middleware;

use App\Modules\I18n\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-request interface locale (i18n Phase 01).
 *
 * Runs in the web stack AFTER ResolveTenantHost (global, so the tenant is
 * already resolved) and AFTER EnsureNoTenantSessionOnRoot (so a foreign
 * session cleared on root can never leak its owner's locale into this
 * request), but BEFORE HandleInertiaRequests (so shared `locale` /
 * `translations` props see the resolved locale).
 *
 * Never influences tenant resolution: reads only the authenticated user
 * and the host-only cookie, never tenant_id from the request, and writes
 * only app()->setLocale().
 */
class SetLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(Locales::resolve($request));

        return $next($request);
    }
}
