<?php

namespace App\Modules\Tenancy\TenantFinder;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\TenantFinder\TenantFinder;

/**
 * Finds the tenant from the trusted request host only.
 *
 * Only exact BASE_DOMAIN (root, no tenant) or {slug}.BASE_DOMAIN resolve.
 * Everything else — unknown, malformed or tampered hosts — returns null so
 * the caller answers 404 without leaking which slugs exist.
 *
 * Port numbers are stripped for local development (Request::getHost()).
 * X-Forwarded-Host is NOT authoritative: no proxy is trusted by default,
 * so the host always comes from the direct connection.
 */
class HostTenantFinder extends TenantFinder
{
    public function findForRequest(Request $request): ?IsTenant
    {
        $parsed = self::parse($request);

        if ($parsed === null || $parsed['slug'] === null) {
            return null;
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->where('slug', $parsed['slug'])->first();

        return $tenant;
    }

    /**
     * Parse the request host into root vs tenant-subdomain.
     *
     * @return array{slug: string|null}|null null when the host is not ours at all
     */
    public static function parse(Request $request): ?array
    {
        try {
            $host = mb_strtolower($request->getHost());
        } catch (\Throwable) {
            // Malformed host (Symfony would 500) => treat as unknown.
            return null;
        }

        $base = mb_strtolower((string) config('app.base_domain'));

        if ($host === '' || $base === '') {
            return null;
        }

        if ($host === $base) {
            return ['slug' => null];
        }

        $suffix = '.'.$base;

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $slug = substr($host, 0, -strlen($suffix));

        // Exactly one label: reject deep nesting like a.b.base.
        if ($slug === '' || str_contains($slug, '.')) {
            return null;
        }

        return ['slug' => $slug];
    }

    public static function isOurs(Request $request): bool
    {
        return self::parse($request) !== null;
    }
}
