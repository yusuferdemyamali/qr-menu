<?php

namespace App\Modules\Subscriptions\Activators;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Contracts\SubscriptionActivator;
use App\Modules\Tenancy\Models\Tenant;
use Laravelcm\Subscriptions\Models\Subscription;

/**
 * Test/simulated backend (Faz 10.1).
 *
 * There is no payment, no receipt, no invoice number and no card form —
 * this activator only records the catalog-defined subscription so the
 * entitlement model can be exercised end to end. The HTTP layer exposes
 * the activation mode so the UI can always label this as a simulation.
 */
final class SimulatedSubscriptionActivator implements SubscriptionActivator
{
    public function __construct(private readonly ActivateSubscription $activate) {}

    public function activate(Tenant $tenant, string $planSlug): Subscription
    {
        return $this->activate->handle($tenant, $planSlug);
    }
}
