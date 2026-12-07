<?php

namespace App\Modules\Subscriptions;

use App\Modules\Subscriptions\Activators\SimulatedSubscriptionActivator;
use App\Modules\Subscriptions\Contracts\SubscriptionActivator;
use Illuminate\Support\ServiceProvider;

/**
 * Subscription module wiring (Faz 10.1).
 *
 * Only binding: the activator contract resolves to the simulated backend.
 * Whether the HTTP endpoint runs at all is decided by
 * config('subscription.activation_mode') inside the controller — binding
 * alone never opens the endpoint.
 */
class SubscriptionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SubscriptionActivator::class, SimulatedSubscriptionActivator::class);
    }
}
