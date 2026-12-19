<?php

namespace App\Modules\Subscriptions;

use App\Modules\Subscriptions\Activators\SimulatedSubscriptionActivator;
use App\Modules\Subscriptions\Console\LegacyMigrationCommand;
use App\Modules\Subscriptions\Console\ProcessLifecycleCommand;
use App\Modules\Subscriptions\Contracts\StorageUsageProvider;
use App\Modules\Subscriptions\Contracts\SubscriptionActivator;
use App\Modules\Subscriptions\Events\SubscriptionActivated;
use App\Modules\Subscriptions\Events\SubscriptionBillingCycleChanged;
use App\Modules\Subscriptions\Events\SubscriptionCancellationRevoked;
use App\Modules\Subscriptions\Events\SubscriptionCancellationScheduled;
use App\Modules\Subscriptions\Events\SubscriptionChangedByAdmin;
use App\Modules\Subscriptions\Events\SubscriptionDowngraded;
use App\Modules\Subscriptions\Events\SubscriptionDowngradeScheduled;
use App\Modules\Subscriptions\Events\SubscriptionExpired;
use App\Modules\Subscriptions\Events\SubscriptionLegacyMigrated;
use App\Modules\Subscriptions\Events\SubscriptionPendingChangeCancelled;
use App\Modules\Subscriptions\Events\SubscriptionRenewed;
use App\Modules\Subscriptions\Events\SubscriptionUpgraded;
use App\Modules\Subscriptions\Listeners\InvalidateTenantSubscriptionCache;
use App\Modules\Subscriptions\Services\DbStorageUsage;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Subscription module wiring (Faz 10.1 + 10.4).
 *
 * Only binding: the activator contract resolves to the simulated backend.
 * Whether the HTTP endpoint runs at all is decided by
 * config('subscription.activation_mode') inside the controller — binding
 * alone never opens the endpoint.
 *
 * Faz 10.2: the storage meter contract resolves to the tenant_media ledger
 * reader. Tests may rebind the contract to a fake; production metering
 * never lists R2.
 *
 * Faz 10.4: lifecycle events invalidate tenant-scoped caches post-commit;
 * console commands process period-end rows and legacy migration.
 */
class SubscriptionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SubscriptionActivator::class, SimulatedSubscriptionActivator::class);
        $this->app->bind(StorageUsageProvider::class, DbStorageUsage::class);

        // PERF-003: request/job-scoped so SubscriptionService's per-tenant
        // latest-main memo (null included) lives exactly one request.
        // Flushed between requests by Octane and between jobs by queue
        // workers; FrankenPHP classic mode rebuilds the container per
        // request regardless. Transient consumers (EntitlementService,
        // LegacyAccess, gate, middleware) all receive this one scoped
        // instance, which is what makes the memo effective app-wide.
        $this->app->scoped(SubscriptionService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ProcessLifecycleCommand::class,
                LegacyMigrationCommand::class,
            ]);
        }

        foreach ([
            SubscriptionActivated::class,
            SubscriptionUpgraded::class,
            SubscriptionDowngradeScheduled::class,
            SubscriptionDowngraded::class,
            SubscriptionRenewed::class,
            SubscriptionCancellationScheduled::class,
            SubscriptionCancellationRevoked::class,
            SubscriptionExpired::class,
            SubscriptionBillingCycleChanged::class,
            SubscriptionPendingChangeCancelled::class,
            SubscriptionLegacyMigrated::class,
            SubscriptionChangedByAdmin::class,
        ] as $event) {
            Event::listen($event, InvalidateTenantSubscriptionCache::class);
        }
    }
}
