<?php

namespace App\Modules\Subscriptions\Listeners;

use App\Modules\Subscriptions\Events\SubscriptionLifecycleEvent;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;

/**
 * Post-commit tenant cache invalidation (Faz 10.4 §16).
 */
final class InvalidateTenantSubscriptionCache
{
    public function __construct(private readonly SubscriptionCacheInvalidator $cache) {}

    public function handle(SubscriptionLifecycleEvent $event): void
    {
        $this->cache->invalidate($event->tenant);
    }
}
