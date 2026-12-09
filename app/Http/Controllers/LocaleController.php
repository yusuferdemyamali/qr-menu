<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Modules\I18n\Locales;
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

        if ($user instanceof User) {
            $user->forceFill(['locale' => $locale])->save();
        }

        return redirect()
            ->to($this->safeBack($request))
            ->withCookie(Locales::cookie($locale, $request));
    }

    /**
     * Previous URL only when it stays on the current host; '/' otherwise.
     */
    private function safeBack(Request $request): string
    {
        $previous = url()->previous('/');

        // Relative previous URLs (no host part, e.g. test sessions without a
        // referer) are same-host by construction — keep them verbatim.
        if (str_starts_with($previous, '/')) {
            return $previous;
        }

        $host = parse_url($previous, PHP_URL_HOST);

        if (is_string($host) && $host !== '' && $host === $request->getHost()) {
            return $previous;
        }

        return '/';
    }
}
