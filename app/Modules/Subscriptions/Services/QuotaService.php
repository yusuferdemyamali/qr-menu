<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Contracts\StorageUsageProvider;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Exceptions\QuotaExceededException;
use App\Modules\Tenancy\Models\Tenant;
use InvalidArgumentException;

/**
 * Quota enforcement counts (Faz 10.2 CORE).
 *
 * usage() counts LIVE tenant rows — every row counts, including hidden
 * products, unavailable products and draft pages; hard deletes free quota
 * immediately (there are no soft deletes on counted models). Storage reads
 * through the bound StorageUsageProvider (default: tenant_media ledger).
 *
 * Limits come from EntitlementService (null = unlimited), so legacy
 * grandfathering and planless-denied semantics apply here automatically.
 * Counters are per-tenant (server-assigned tenant_id); cross-tenant reads
 * are impossible by construction.
 */
final class QuotaService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly StorageUsageProvider $storage,
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function usage(Tenant $tenant, ResourceKey $resource): int
    {
        // Explicit tenant_id counts: the BelongsToTenant 'tenant' global
        // scope is bypassed on purpose. The relations already constrain by
        // the given tenant's id, so counts stay correct even when no tenant
        // (or a different one) sits in the ambient context — e.g. console,
        // jobs, or platform-admin reads. Never count via ambient context.
        return match ($resource) {
            ResourceKey::Products => (int) $tenant->products()->withoutGlobalScope('tenant')->count(),
            ResourceKey::Categories => (int) $tenant->categories()->withoutGlobalScope('tenant')->count(),
            ResourceKey::Pages => (int) $tenant->pages()->withoutGlobalScope('tenant')->count(),
            ResourceKey::StorageBytes => $this->storage->bytesFor($tenant),
        };
    }

    /**
     * Plan limit for a resource: null = unlimited (entitled), 0 = none.
     */
    public function limit(Tenant $tenant, ResourceKey $resource): ?int
    {
        return $this->entitlements->limit($tenant, $resource->featureKey());
    }

    public function unlimited(Tenant $tenant, ResourceKey $resource): bool
    {
        return $this->limit($tenant, $resource) === null;
    }

    /**
     * Headroom before the next create: null = unlimited.
     */
    public function remaining(Tenant $tenant, ResourceKey $resource): ?int
    {
        $limit = $this->limit($tenant, $resource);

        if ($limit === null) {
            return null;
        }

        return max(0, $limit - $this->usage($tenant, $resource));
    }

    public function canCreate(Tenant $tenant, ResourceKey $resource, int $count = 1): bool
    {
        if ($count < 1) {
            throw new InvalidArgumentException('Count must be at least 1.');
        }

        $limit = $this->limit($tenant, $resource);

        if ($limit === null) {
            return true;
        }

        return $this->usage($tenant, $resource) + $count <= $limit;
    }

    /**
     * @throws QuotaExceededException
     */
    public function assertCanCreate(Tenant $tenant, ResourceKey $resource, int $count = 1): void
    {
        if ($this->canCreate($tenant, $resource, $count)) {
            return;
        }

        throw new QuotaExceededException(
            resource: $resource,
            currentUsage: $this->usage($tenant, $resource),
            limit: $this->limit($tenant, $resource),
            requiredPlan: $this->subscriptions->planKey($tenant)?->value,
        );
    }

    /**
     * Limit for a raw limit FeatureKey (convenience for callers holding
     * FeatureKey instead of ResourceKey).
     *
     * @throws InvalidArgumentException for non-limit keys
     */
    public function limitForFeature(Tenant $tenant, FeatureKey $key): ?int
    {
        if (! in_array($key, FeatureKey::limits(), true)) {
            throw new InvalidArgumentException("Feature [{$key->value}] is not a limit.");
        }

        return $this->entitlements->limit($tenant, $key);
    }
}
