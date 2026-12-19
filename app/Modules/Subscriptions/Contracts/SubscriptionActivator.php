<?php

namespace App\Modules\Subscriptions\Contracts;

use App\Modules\Tenancy\Models\Tenant;
use Laravelcm\Subscriptions\Models\Subscription;

/**
 * Backend that creates a tenant's first main subscription.
 *
 * Implementations differ only in where the order comes from (simulated in
 * Faz 10.1 — no real payment exists). Shared invariants live in
 * ActivateSubscription and apply to every implementation.
 */
interface SubscriptionActivator
{
    public function activate(Tenant $tenant, string $planSlug): Subscription;
}
