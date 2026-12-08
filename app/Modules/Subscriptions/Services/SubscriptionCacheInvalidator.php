<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Tenancy\Models\Tenant;

/**
 * Tenant-scoped cache invalidation (Faz 10.4 §16).
 *
 * The application currently holds no subscription-derived cache (deliberate
 * 10.1/10.2 choice), so invalidation is exact-key forgets only — never a
 * global flush, never another tenant's keys. New caches must register
 * their exact keys here.
 */
final class SubscriptionCacheInvalidator
{
    /**
     * @return list<string> forgotten keys (for tests).
     */
    public function invalidate(Tenant $tenant): array
    {
        $id = $tenant->getKey();
        $keys = [
            "tenant:{$id}:subscription",
            "tenant:{$id}:entitlements",
            "tenant:{$id}:quotas",
            "tenant:{$id}:public-menu",
            "tenant:{$id}:public-cms",
            "tenant:{$id}:theme-render",
            "tenant:{$id}:branding-render",
        ];

        $forgotten = [];

        foreach ($keys as $key) {
            try {
                if (cache()->has($key)) {
                    cache()->forget($key);
                    $forgotten[] = $key;
                }
            } catch (\Throwable) {
                // Cache backend down must never break paid-rights
                // authorization: fail closed on writes, open nothing.
                break;
            }
        }

        return $forgotten;
    }
}
