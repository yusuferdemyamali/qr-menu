<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\PlanKey;
use Laravelcm\Subscriptions\Models\Feature;
use Laravelcm\Subscriptions\Models\Plan;

/**
 * Idempotent catalog -> database sync.
 *
 * updateOrCreate by stable slug (plans) and (plan_id, slug) (features):
 * re-running never duplicates, never changes plan ids, and never touches
 * the subscriptions table — existing subscriptions keep their plan and
 * their dates. Accepted (historical) prices are therefore unaffected; only
 * the current plan row carries the catalog price.
 */
final class PlanCatalogSync
{
    public static function sync(): void
    {
        foreach (PlanKey::cases() as $key) {
            foreach (BillingCycle::cases() as $cycle) {
                $plan = Plan::query()->updateOrCreate(
                    ['slug' => PlanCatalog::slugFor($key, $cycle)],
                    [
                        'name' => PlanCatalog::planName($key, $cycle),
                        'description' => PlanCatalog::planDescription($key, $cycle),
                        'is_active' => true,
                        'price' => PlanCatalog::priceTl($key, $cycle),
                        'signup_fee' => '0.00',
                        'currency' => PlanCatalog::CURRENCY,
                        'trial_period' => 0,
                        'trial_interval' => 'day',
                        'invoice_period' => 1,
                        'invoice_interval' => PlanCatalog::invoiceInterval($cycle),
                        'grace_period' => 0,
                        'grace_interval' => 'day',
                    ]
                );

                foreach (FeatureKey::cases() as $feature) {
                    $value = PlanCatalog::featureValue($key, $feature);

                    Feature::query()->updateOrCreate(
                        ['plan_id' => $plan->getKey(), 'slug' => $feature->value],
                        [
                            'name' => PlanCatalog::featureName($feature),
                            'value' => PlanCatalog::toStorageValue($value),
                            'resettable_period' => 0,
                            'resettable_interval' => 'month',
                        ]
                    );
                }
            }
        }
    }
}
