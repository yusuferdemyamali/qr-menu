<?php

namespace App\Modules\I18n;

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Single choke point for interface-locale resolution (i18n Phase 01).
 *
 * Laravel native only, zero new dependencies. Supported locales are
 * exactly ['en', 'tr']; default and fallback are both 'en'.
 *
 * Resolution order (spec): explicit switch (validated `locale` input on the
 * locale.update route only — never a generic query/body param) >
 * authenticated users.locale > host-only cookie > 'en'. Invalid values
 * anywhere fall back to 'en' and never 500.
 *
 * This class never reads tenant_id from the request and never influences
 * tenant resolution: it only reads the authenticated user and the
 * host-only cookie, and only writes app()->setLocale().
 */
final class Locales
{
    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        /** @var mixed $configured */
        $configured = config('i18n.supported_locales', ['en', 'tr']);

        $supported = is_array($configured)
            ? array_values(array_filter($configured, fn (mixed $locale): bool => is_string($locale) && $locale !== ''))
            : [];

        return $supported === [] ? ['en', 'tr'] : $supported;
    }

    public static function default(): string
    {
        $default = config('i18n.default', 'en');

        return is_string($default) && in_array($default, self::supported(), true)
            ? $default
            : 'en';
    }

    /**
     * Normalize any candidate to a supported locale, or null when invalid.
     */
    public static function normalize(mixed $candidate): ?string
    {
        if (! is_string($candidate)) {
            return null;
        }

        $candidate = strtolower(trim($candidate));

        return in_array($candidate, self::supported(), true) ? $candidate : null;
    }

    /**
     * Resolve the request locale: authenticated users.locale first, then
     * the host-only cookie, then default. Never throws, never 500s.
     */
    public static function resolve(Request $request): string
    {
        $user = Auth::guard('web')->user();

        if ($user !== null) {
            $stored = self::normalize($user->getAttribute('locale'));

            if ($stored !== null) {
                return $stored;
            }
        }

        return self::fromCookie($request) ?? self::default();
    }

    /**
     * Host-only cookie value only (no user lookup). Null when absent/invalid.
     */
    public static function fromCookie(Request $request): ?string
    {
        return self::normalize($request->cookie((string) config('i18n.cookie', 'menuvilla_locale')));
    }

    /**
     * Raw-cookie read for middleware running BEFORE EncryptCookies
     * (ResolveTenantHost is global-first, so the cookie bag still holds
     * the encrypted value there). Mirrors the framework's own decrypt for
     * this single cookie only — never mutates the request, so the normal
     * EncryptCookies pass later works untouched. Any failure (tampered,
     * unparseable) falls back to a plain-text read, then null.
     */
    public static function fromRawCookie(Request $request): ?string
    {
        $raw = $request->cookies->get(self::cookieName());

        if (is_string($raw) && $raw !== '') {
            try {
                // Mirrors EncryptCookies::decryptCookie: the framework
                // encrypts without serialization by default.
                $decrypted = app('encrypter')->decrypt($raw, false);

                if (is_string($decrypted)) {
                    $validated = CookieValuePrefix::validate(
                        self::cookieName(), $decrypted, app('encrypter')->getAllKeys()
                    );

                    $locale = self::normalize(is_string($validated) ? $validated : null);

                    if ($locale !== null) {
                        return $locale;
                    }
                }
            } catch (\Throwable) {
                // Fall through to the plain-text read below.
            }

            $plain = self::normalize($raw);

            if ($plain !== null) {
                return $plain;
            }
        }

        return null;
    }

    /**
     * Host-only persistence cookie: domain null (host-only, never shared
     * with a parent domain or sibling subdomain), SameSite=Lax, HttpOnly,
     * Secure in production.
     */
    public static function cookie(string $locale, Request $request): Cookie
    {
        $secure = $request->isSecure() || app()->environment('production');

        $minutes = (int) config('i18n.cookie_ttl_minutes', 60 * 24 * 365);

        return new Cookie(
            (string) config('i18n.cookie', 'menuvilla_locale'),
            $locale,
            // Symfony Cookie expects an ABSOLUTE unix timestamp here, not
            // minutes (passing minutes lands in 1970 and deletes the cookie).
            time() + $minutes * 60,
            '/',
            null,
            $secure,
            true,
            false,
            'lax'
        );
    }

    public static function cookieName(): string
    {
        return (string) config('i18n.cookie', 'menuvilla_locale');
    }

    /**
     * og:locale content tag value for the current app locale.
     */
    public static function ogLocale(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        /** @var mixed $map */
        $map = config('i18n.og_locales', []);

        if (is_array($map) && isset($map[$locale]) && is_string($map[$locale])) {
            return $map[$locale];
        }

        return $locale === 'tr' ? 'tr_TR' : 'en_US';
    }
}
