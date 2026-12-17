<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Modules\I18n\Locales;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Explicit locale switch (i18n Phase 01).
 *
 * POST/PUT /locale (host-agnostic: same route serves BASE_DOMAIN and every
 * tenant host), named locale.update. The ONLY place a `locale` input is
 * honored — SetLocale never reads query/body params, so no other endpoint
 * can change the locale.
 *
 * Persists to the host-only `menuvilla_locale` cookie (1 year, Lax, Secure
 * in prod) for guests and additionally to users.locale when authenticated.
 * Redirects back only when the previous URL stays on the SAME host —
 * otherwise falls back to '/' — so a switch can never redirect across
 * tenants. The session is untouched (no logout/invalidate/rotate).
 */
class LocaleController
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', 'in:en,tr'],
        ]);

        /** @var string $locale */
        $locale = $validated['locale'];

        $user = $request->user();

        if ($user instanceof User && $this->ownsCurrentHost($user, $request)) {
            $user->forceFill(['locale' => $locale])->save();
        }

        return redirect()
            ->to($this->safeBack($request))
            ->withCookie(Locales::cookie($locale, $request));
    }

    /**
     * Profile persistence is same-host only: a replayed session from
     * another tenant (or a platform admin on a tenant host) may still
     * switch the cookie locale, but must never mutate the user's stored
     * locale. Tenant ownership is decided by the host-resolved context,
     * never by client input.
     */
    private function ownsCurrentHost(User $user, Request $request): bool
    {
        if ($request->attributes->get('tenant_scope') === 'root') {
            return $user->tenant_id === null;
        }

        $tenantId = TenantContext::id();

        return $tenantId !== null && (int) $user->tenant_id === (int) $tenantId;
    }

    /**
     * Previous URL only when it stays on the current host; '/' otherwise.
     *
     * SEC-004: a value beginning with '/' is NOT automatically same-host:
     * protocol-relative targets ('//evil.example/x', '/\evil.example/x',
     * encoded '%2f%2fevil.example/x') inherit the current scheme and leave
     * the site. Only a single-leading-slash relative path (no backslash,
     * no scheme, no host) or a same-host http(s) absolute URL — rebuilt
     * from its path+query below, so scheme/host/userinfo/port from the
     * candidate can never leak into the Location header — is honored.
     * Everything else (cross-host, malformed, control/whitespace-bearing,
     * backslash-bearing) falls back to '/'.
     */
    private function safeBack(Request $request): string
    {
        $previous = url()->previous('/');

        if ($previous === '' || preg_match('/[\s\x00-\x1F\x7F\\\\]/', $previous) === 1) {
            return $request->getSchemeAndHttpHost().'/';
        }

        // Encoded separators ('%2f', '%5c', ...) must not smuggle a
        // protocol-relative target past the checks below.
        $decodedPrefix = strtolower(substr(rawurldecode($previous), 0, 3));

        if (str_starts_with($decodedPrefix, '//') || str_starts_with($decodedPrefix, '/\\')) {
            return $request->getSchemeAndHttpHost().'/';
        }

        if (str_starts_with($previous, '/')) {
            // Single leading slash only: '//…' and '/\…' handled above.
            if (str_starts_with($previous, '//')) {
                return $request->getSchemeAndHttpHost().'/';
            }

            $parts = parse_url($previous);

            if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
                return $request->getSchemeAndHttpHost().'/';
            }

            return $this->sameHostTarget($request, $parts);
        }

        $parts = parse_url($previous);

        if ($parts === false) {
            return $request->getSchemeAndHttpHost().'/';
        }

        $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        $host = isset($parts['host']) ? strtolower((string) $parts['host']) : '';

        if (! in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || $host !== strtolower($request->getHost())
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== (int) $request->getPort())) {
            return $request->getSchemeAndHttpHost().'/';
        }

        return $this->sameHostTarget($request, $parts);
    }

    /**
     * Rebuild a same-host absolute target from path+query only (never the
     * raw candidate): scheme/host/port come from the CURRENT request, so
     * nothing the candidate claimed can leak into the Location header.
     *
     * The decoded path is re-inspected: url()->previous() absolutizes
     * odd candidates (e.g. '%2f%2fevil…', 'javascript:…') onto the
     * current host as paths, so encoded separators, decoded
     * protocol-relative prefixes and a ':' in the first segment are
     * rejected here even though they would now resolve same-host.
     *
     * @param  array<string, mixed>  $parts  parse_url() components
     */
    private function sameHostTarget(Request $request, array $parts): string
    {
        $fallback = $request->getSchemeAndHttpHost().'/';

        $path = isset($parts['path']) && is_string($parts['path']) && $parts['path'] !== ''
            ? $parts['path']
            : '/';

        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $fallback;
        }

        $decodedPath = rawurldecode($path);
        $firstSegment = explode('/', ltrim($decodedPath, '/'))[0];

        if (str_starts_with($decodedPath, '//')
            || str_starts_with($decodedPath, '/\\')
            || preg_match('/%(2f|5c)/i', $path) === 1
            || str_contains($firstSegment, ':')) {
            return $fallback;
        }

        $query = isset($parts['query']) && is_string($parts['query']) && $parts['query'] !== ''
            ? '?'.$parts['query']
            : '';

        return $request->getSchemeAndHttpHost().$path.$query;
    }
}
