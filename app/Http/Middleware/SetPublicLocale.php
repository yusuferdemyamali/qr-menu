<?php

namespace App\Http\Middleware;

use App\Modules\I18n\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-request interface locale for the stateless public stack (WS-B).
 *
 * Same guest resolution contract as SetLocale, but deliberately WITHOUT
 * the authenticated user lookup: public pages run without StartSession
 * and must create no session row/query. A visitor's locale therefore
 * comes from the host-only cookie, then the configured default.
 *
 * Runs after EncryptCookies so the cookie bag is already decrypted.
 */
class SetPublicLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(Locales::fromCookie($request) ?? Locales::default());

        return $next($request);
    }
}
