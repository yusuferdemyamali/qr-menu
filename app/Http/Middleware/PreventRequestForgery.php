<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as BasePreventRequestForgery;

/**
 * CSRF middleware with a narrow bridge for the stateless public locale form
 * (WS-B).
 *
 * /locale stays in the web stack with StartSession + CSRF unchanged. A
 * visitor coming from a stateless public page has no session token yet, so
 * it submits the double-submit token issued by IssuePublicFormToken. This
 * bridge accepts that pair ONLY for the /locale path, seeds the freshly
 * started session token from the verified token, and then lets the parent
 * validation proceed normally (which also covers existing session tokens
 * and XSRF-TOKEN posts from management Inertia pages). Every other
 * state-changing route keeps the strict session-token check.
 */
class PreventRequestForgery extends BasePreventRequestForgery
{
    protected function tokensMatch($request)
    {
        if (parent::tokensMatch($request)) {
            return true;
        }

        if (trim($request->path(), '/') !== 'locale') {
            return false;
        }

        $token = $this->getTokenFromRequest($request);
        $publicToken = $request->cookie(IssuePublicFormToken::COOKIE);

        if (! is_string($token) || $token === ''
            || ! is_string($publicToken) || $publicToken === ''
            || hash_equals($publicToken, $token) === false) {
            return false;
        }

        // The double-submit pair already matched above. Deliberately do
        // NOT write it into the session: promoting the short-lived public
        // token to the session-wide CSRF token would invalidate forms
        // already open in an existing session and give the public token
        // power beyond this one endpoint.
        return true;
    }
}
