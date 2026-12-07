<?php

namespace App\Modules\Subscriptions\Enums;

/**
 * Quota-countable resources (Faz 10.2).
 *
 * Each resource maps to exactly one limit FeatureKey; QuotaService counts
 * live tenant rows (hard deletes free quota) and EntitlementService
 * supplies the limit. Values are stable API strings for error payloads.
 */
enum ResourceKey: string
{
    case Products = 'products';
    case Categories = 'categories';
    case Pages = 'pages';
    case StorageBytes = 'storage_bytes';

    public function featureKey(): FeatureKey
    {
        return match ($this) {
            self::Products => FeatureKey::ProductsLimit,
            self::Categories => FeatureKey::CategoriesLimit,
            self::Pages => FeatureKey::PagesLimit,
            self::StorageBytes => FeatureKey::StorageLimitBytes,
        };
    }

    /**
     * Turkish unit noun used in quota error messages.
     */
    public function unitName(): string
    {
        return match ($this) {
            self::Products => 'ürün',
            self::Categories => 'kategori',
            self::Pages => 'sayfa',
            self::StorageBytes => 'depolama',
        };
    }
}
