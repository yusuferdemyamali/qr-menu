<?php

namespace App\Modules\Subscriptions;

use App\Modules\Subscriptions\Activators\SimulatedSubscriptionActivator;
use App\Modules\Subscriptions\Contracts\StorageUsageProvider;
use App\Modules\Subscriptions\Contracts\SubscriptionActivator;
use App\Modules\Subscriptions\Services\DbStorageUsage;
use Illuminate\Support\ServiceProvider;

/**
 * Subscription module wiring (Faz 10.1).
 *
 * Only binding: the activator contract resolves to the simulated backend.
 * Whether the HTTP endpoint runs at all is decided by
 * config('subscription.activation_mode') inside the controller — binding
 * alone never opens the endpoint.
 *
 * Faz 10.2: the storage meter contract resolves to the tenant_media ledger
 * reader. Tests may rebind the contract to a fake; production metering
 * never lists R2.
 */
class SubscriptionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SubscriptionActivator::class, SimulatedSubscriptionActivator::class);
        $this->app->bind(StorageUsageProvider::class, DbStorageUsage::class);
    }
}
