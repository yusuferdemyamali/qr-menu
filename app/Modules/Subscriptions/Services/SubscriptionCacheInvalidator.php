<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\I18n\Locales;
use App\Modules\Tenancy\Models\Tenant;

/**
 * Tenant-scoped cache invalidation (Faz 10.4 §16).
 *
 * The application currently holds no subscription-derived cache (deliberate
 * 10.1/10.2 choice), so invalidation is exact-key forgets only — never a
 * global flush, never another tenant's keys. New caches must register
 * their exact keys here.
 *
 * i18n Phase 01: locale-aware caches key per locale as
 * tenant:{id}:{base}:{locale} (see config/i18n.php supported_locales), so
 * invalidation forgets the un-suffixed base key (backward compatibility)
 * plus every locale variant. The public menu stays deliberately uncached
 * and is listed here only as a future-registration slot.
 */
final class SubscriptionCacheInvalidator
{
    /**
     * @return list<string> forgotten keys (for tests).
     */
    public function invalidate(Tenant $tenant): array
    {
        $id = $tenant->getKey();
        $baseKeys = [
            "tenant:{$id}:subscription",
            "tenant:{$id}:entitlements",
            "tenant:{$id}:quotas",
            "tenant:{$id}:public-menu",
            "tenant:{$id}:public-cms",
            "tenant:{$id}:theme-render",
            "tenant:{$id}:branding-render",
        ];

        // Locale variants for locale-aware caches
        // (tenant:{id}:{base}:{locale}). Base keys stay for caches that
        // are not locale-scoped.
        $keys = $baseKeys;

        foreach ($baseKeys as $base) {
            foreach (Locales::supported() as $locale) {
                $keys[] = "{$base}:{$locale}";
            }
        }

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
