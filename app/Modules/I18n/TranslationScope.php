<?php

namespace App\Modules\I18n;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Route-scoped Inertia translation shares (i18n Phase 01).
 *
 * Never dumps the whole dictionary: each route name maps to a small set of
 * lang-file namespaces, and the loader reads only those files (current
 * locale over fallback locale for missing-key fallback). Namespaces without
 * a lang file contribute nothing and never 500.
 *
 * Namespaces: landing (platform landing + guest auth layouts), auth,
 * common, errors, passwords, validation, ui (shared on every Inertia
 * route) + page-specific namespaces (dashboard, business, menu, pages,
 * qr, admin, subscription for the owner/admin screens, themes for the
 * appearance screens, notifications for the owner management area).
 */
final class TranslationScope
{
    /**
     * @return list<string>
     */
    public static function namespacesFor(?string $routeName): array
    {
        if (! is_string($routeName) || $routeName === '') {
            return ['common', 'ui'];
        }

        if ($routeName === 'home') {
            return ['landing', 'common', 'errors', 'ui'];
        }

        if (in_array($routeName, ['register', 'find-business'], true)) {
            return ['auth', 'landing', 'common', 'errors', 'ui'];
        }

        if (in_array($routeName, ['tenant.login', 'tenant.password.request', 'tenant.password.reset'], true)) {
            return ['auth', 'landing', 'common', 'errors', 'ui', 'notifications'];
        }

        if (in_array($routeName, ['tenant.theme', 'tenant.theme.preview'], true)) {
            return ['themes', 'subscription', 'common', 'errors', 'ui', 'notifications'];
        }

        if ($routeName === 'tenant.dashboard') {
            return ['dashboard', 'subscription', 'common', 'errors', 'ui', 'notifications'];
        }

        if ($routeName === 'tenant.settings') {
            return ['business', 'subscription', 'common', 'errors', 'ui', 'notifications'];
        }

        if (str_starts_with($routeName, 'tenant.menu.')) {
            return ['menu', 'subscription', 'common', 'errors', 'ui', 'notifications'];
        }

        if (str_starts_with($routeName, 'tenant.pages.')) {
            return ['pages', 'subscription', 'common', 'errors', 'ui', 'notifications'];
        }

        if (str_starts_with($routeName, 'tenant.qr-code')) {
            return ['qr', 'subscription', 'common', 'errors', 'ui', 'notifications'];
        }

        if (str_starts_with($routeName, 'tenant.subscription')) {
            return ['subscription', 'common', 'errors', 'ui', 'notifications'];
        }

        if (str_starts_with($routeName, 'tenant.')) {
            return ['notifications', 'common', 'errors', 'ui'];
        }

        if ($routeName === 'admin.login') {
            return ['auth', 'landing', 'common', 'errors', 'ui'];
        }

        if (
            str_starts_with($routeName, 'admin.businesses.')
            || str_starts_with($routeName, 'admin.subscriptions.')
        ) {
            return ['admin', 'common', 'auth', 'errors', 'ui'];
        }

        if (str_starts_with($routeName, 'admin.')) {
            return ['common', 'auth', 'errors', 'ui'];
        }

        return ['common', 'errors', 'ui'];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function forRequest(Request $request): array
    {
        return self::forRoute($request->route()?->getName(), app()->getLocale());
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function forRoute(?string $routeName, ?string $locale = null): array
    {
        $locale = Locales::normalize($locale) ?? Locales::default();
        $fallback = (string) config('i18n.fallback', 'en');

        $scoped = [];

        foreach (self::namespacesFor($routeName) as $namespace) {
            $lines = self::loadNamespace($namespace, $locale, $fallback);

            if ($lines !== []) {
                $scoped[$namespace] = $lines;
            }
        }

        return $scoped;
    }

    /**
     * @return array<string, string>
     */
    private static function loadNamespace(string $namespace, string $locale, string $fallback): array
    {
        if (! preg_match('#\A[a-z0-9_]+\z#', $namespace)) {
            return [];
        }

        $primary = self::readGroupFile($namespace, $locale);
        $secondary = $locale === $fallback ? [] : self::readGroupFile($namespace, $fallback);

        $merged = array_replace_recursive($secondary, $primary);

        $flat = Arr::dot($merged);

        /** @var array<string, string> $strings */
        $strings = array_filter($flat, fn (mixed $value): bool => is_string($value));

        return $strings;
    }

    /**
     * @return array<string, mixed>
     */
    private static function readGroupFile(string $namespace, string $locale): array
    {
        $path = lang_path($locale.'/'.$namespace.'.php');

        if (! is_file($path)) {
            return [];
        }

        $lines = require $path;

        return is_array($lines) ? $lines : [];
    }
}
