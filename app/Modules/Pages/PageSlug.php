<?php

namespace App\Modules\Pages;

/**
 * Page slug policy (Phase 06).
 *
 * Page slugs live on the tenant host root (/{sayfa-slug}), so the deny
 * list combines the tenant-subdomain reservations with every real
 * tenant-host path head (auth, yonetim, medya, management sections and
 * system asset paths). Compared case-insensitively against the normalized
 * lowercase slug; either source list denies.
 */
final class PageSlug
{
    public static function pattern(): string
    {
        return '/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/';
    }

    /**
     * @return array<int, string>
     */
    public static function reserved(): array
    {
        /** @var array<int, string> $page */
        $page = config('pages.reserved_slugs', []);

        /** @var array<int, string> $tenancy */
        $tenancy = config('tenancy.reserved_slugs', []);

        return array_values(array_unique(array_merge($page, $tenancy)));
    }

    public static function isReserved(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        return in_array(mb_strtolower(trim($value)), self::reserved(), true);
    }

    /**
     * Single-segment route requirement for the public page catchall.
     *
     * The ASCII slug grammar (1–60 chars, no edge hyphens) with a negative
     * lookahead over the exact merged reservation list: reserved/system
     * heads never match the page route, so they keep their native
     * behavior (dedicated routes, or router-level 404/405) instead of
     * being swallowed by the catchall. Prefixes stay routable —
     * "menuler" is a valid page slug while "menu" is not.
     */
    public static function routePattern(): string
    {
        $reserved = array_map(
            static fn (mixed $slug): string => preg_quote((string) $slug, '/'),
            self::reserved()
        );

        $negative = $reserved === []
            ? ''
            : '(?!'.implode('$|', $reserved).'$)';

        return $negative.'[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?';
    }
}
