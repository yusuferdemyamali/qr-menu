<?php

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Single access point for the server-side tenant context.
 *
 * The context is set ONLY by ResolveTenantHost from the trusted request
 * host and cleaned (forgotten) before every request and after every
 * request (try/finally), so no stale tenant can leak between requests,
 * jobs or tests in the same process.
 */
final class TenantContext
{
    public static function current(): ?Tenant
    {
        /** @var Tenant|null $tenant */
        $tenant = Tenant::current();

        return $tenant;
    }

    /**
     * @throws HttpException (404 when no tenant is in context)
     */
    public static function require(): Tenant
    {
        $tenant = self::current();

        if ($tenant === null) {
            abort(404);
        }

        return $tenant;
    }

    public static function check(): bool
    {
        return Tenant::checkCurrent();
    }

    public static function forget(): void
    {
        Tenant::forgetCurrent();
    }

    public static function id(): ?int
    {
        return self::current()?->getKey();
    }
}
