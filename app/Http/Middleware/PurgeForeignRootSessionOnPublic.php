<?php

namespace App\Http\Middleware;

use App\Modules\Auth\Http\Middleware\EnsureNoTenantSessionOnRoot;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Root-domain session hygiene on the stateless public stack (WS-B).
 *
 * Anonymous public requests must not start a session. The one exception
 * is a BASE_DOMAIN request that actually presents the framework session
 * cookie: a replayed tenant session must still be purged and can never
 * survive on the root domain. Requests without that cookie (the normal
 * anonymous case) never touch the session handler at all.
 */
class PurgeForeignRootSessionOnPublic
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $sessionCookie = (string) config('session.cookie');
        $isRoot = $request->attributes->get('tenant_scope') === 'root';

        if (! $isRoot || $sessionCookie === '' || ! $request->cookies->has($sessionCookie)) {
            return $next($request);
        }

        $hygiene = app(EnsureNoTenantSessionOnRoot::class);

        return app(StartSession::class)->handle(
            $request,
            static fn (Request $request): Response => $hygiene->handle($request, $next),
        );
    }
}
