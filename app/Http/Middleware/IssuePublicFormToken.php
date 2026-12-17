<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stateless form token for the public HTML stack (WS-B).
 *
 * The locale switcher on landing/menu/CMS pages is the only form on the
 * public surfaces. Those pages must not start a session, so they cannot
 * rely on the session CSRF token. Issuing a dedicated random token in an
 * encrypted, HttpOnly, host-only, SameSite=Lax cookie lets the locale POST
 * carry a double-submit token while keeping the full session + CSRF
 * contract on /locale (see App\Http\Middleware\PreventRequestForgery).
 *
 * One token per visitor: a valid existing cookie value is reused; a new
 * one is only generated (and only set on HTML responses) when absent or
 * malformed. No session, no database access.
 */
class IssuePublicFormToken
{
    public const string COOKIE = 'menuvilla_public_token';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $existing = $request->cookie(self::COOKIE);

        $issued = ! is_string($existing) || preg_match('/^[A-Za-z0-9]{40}$/', $existing) !== 1;
        $token = $issued ? Str::random(40) : $existing;

        $request->attributes->set('public_form_token', $token);

        $response = $next($request);

        if ($issued && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->setCookie(new Cookie(
                self::COOKIE,
                $token,
                time() + (int) config('i18n.cookie_ttl_minutes', 60 * 24 * 365) * 60,
                '/',
                null,
                $request->isSecure() || app()->environment('production'),
                true,
                false,
                'lax'
            ));
        }

        return $response;
    }
}
