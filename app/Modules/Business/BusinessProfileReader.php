<?php

namespace App\Modules\Business;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaPath;
use App\Shared\Media\TenantMediaStorage;

/**
 * Single read point for business profile data.
 *
 * Always resolves the current tenant from the trusted host context and
 * re-reads a fresh row (never a stale context model). Media references
 * become URLs only when owned by the tenant and actually present on the
 * private disk.
 */
final class BusinessProfileReader
{
    public static function current(): BusinessProfileData
    {
        $tenant = TenantContext::require();

        $fresh = Tenant::query()
            ->whereKey($tenant->getKey())
            ->firstOrFail(['id', 'name', 'description', 'slug', 'logo_path', 'cover_path']);

        $tenantId = (int) $fresh->getKey();

        return new BusinessProfileData(
            name: (string) $fresh->getAttribute('name'),
            description: $fresh->getAttribute('description') !== null
                ? (string) $fresh->getAttribute('description')
                : null,
            slug: (string) $fresh->getAttribute('slug'),
            logoUrl: self::mediaUrl($fresh, 'logo', $tenantId),
            coverUrl: self::mediaUrl($fresh, 'cover', $tenantId),
        );
    }

    private static function mediaUrl(Tenant $tenant, string $kind, int $tenantId): ?string
    {
        $field = TenantMediaPath::fieldForKind($kind);

        if ($field === null) {
            return null;
        }

        $path = $tenant->getAttribute($field);

        if (! is_string($path) || ! TenantMediaPath::isOwnedBy($path, $tenantId)) {
            return null;
        }

        try {
            if (! TenantMediaStorage::disk()->exists($path)) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return '/medya/'.$kind.'?v='.sha1($path);
    }
}
