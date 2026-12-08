<?php

namespace App\Modules\Subscriptions\Events;

use App\Modules\Tenancy\Models\Tenant;
use Laravelcm\Subscriptions\Models\Subscription;

/**
 * Base subscription lifecycle event (Faz 10.4 §16).
 *
 * Dispatched AFTER the surrounding DB transaction commits — listeners
 * must never see rolled-back state. No financial data in the payload.
 */
abstract class SubscriptionLifecycleEvent
{
    public function __construct(
        public readonly Tenant $tenant,
        public readonly ?Subscription $subscription = null,
        public readonly string $actor = 'system',
        public readonly ?int $actorId = null,
        public readonly string $source = 'simulated',
    ) {}
}
