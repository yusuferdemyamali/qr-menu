<?php

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Models\Tenant;

/**
 * Absolute URL builder for root and tenant hosts.
 *
 * Hosts always derive from the trusted BASE_DOMAIN config plus the
 * immutable tenant slug — never from user input or the incoming Host
 * header — so emailed links (e.g. password reset) stay canonical even
 * when triggered from a different host. The scheme (and local port)
 * derive from the configured APP_URL.
 */
final class TenantUrl
{
    public static function scheme(): string
    {
        $scheme = (string) parse_url((string) config('app.url'), PHP_URL_SCHEME);

        return $scheme !== '' ? $scheme : 'http';
    }

    public static function baseDomain(): string
    {
        return (string) config('app.base_domain');
    }

    public static function root(string $path = '/'): string
    {
        return self::scheme().'://'.self::baseDomain().self::portSuffix().$path;
    }

    public static function to(Tenant|string $tenant, string $path = '/'): string
    {
        $slug = $tenant instanceof Tenant ? $tenant->slug : $tenant;

        return self::scheme().'://'.$slug.'.'.self::baseDomain().self::portSuffix().$path;
    }

    private static function portSuffix(): string
    {
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);

        if ($port === null || $port === false
            || (self::scheme() === 'http' && $port === 80)
            || (self::scheme() === 'https' && $port === 443)) {
            return '';
        }

        return ':'.$port;
    }
}
