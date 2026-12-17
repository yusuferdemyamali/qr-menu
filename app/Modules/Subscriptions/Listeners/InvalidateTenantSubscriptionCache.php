<?php

namespace App\Modules\Subscriptions\Listeners;

use App\Modules\Subscriptions\Events\SubscriptionLifecycleEvent;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionService;

/**
 * Post-commit tenant cache invalidation (Faz 10.4 §16).
 *
 * Also forgets the request-scoped SubscriptionService memo for the event
 * tenant (PERF-003): every mutating Action dispatches its lifecycle event
 * after commit, so any later read in the same request re-queries fresh
 * state instead of serving the pre-mutation row. Cross-request reads need
 * nothing here — the scoped instance is flushed at request end.
 */
final class InvalidateTenantSubscriptionCache
{
    public function __construct(
        private readonly SubscriptionCacheInvalidator $cache,
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function handle(SubscriptionLifecycleEvent $event): void
    {
        $this->cache->invalidate($event->tenant);
        $this->subscriptions->forget($event->tenant);
    }
}
