<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Laravelcm\Subscriptions\Models\Subscription;

/**
 * Read model for a tenant's main subscription (slug 'main').
 *
 * All LaravelCM calls stay inside this class; the rest of the application
 * only deals in PlanKey/BillingCycle/dates. A subscription counts as valid
 * while the package reports it active (not ended, not on a dead trial);
 * reaching ends_at therefore invalidates it without any extra flag.
 */
final class SubscriptionService
{
    public const string MAIN_SLUG = 'main';

    public function activeFor(Tenant $tenant): ?Subscription
    {
        /** @var Subscription|null $subscription */
        $subscription = $tenant->planSubscriptions()
            ->where('slug', self::MAIN_SLUG)
            ->latest('id')
            ->first();

        if ($subscription === null || ! $subscription->active()) {
            return null;
        }

        return $subscription;
    }

    public function hasActive(Tenant $tenant): bool
    {
        return $this->activeFor($tenant) !== null;
    }

    /**
     * Latest main subscription row regardless of validity (Faz 10.3,
     * read-only history for the "expired" overview state). Additive
     * method — existing signatures untouched.
     */
    public function latestMain(Tenant $tenant): ?Subscription
    {
        /** @var Subscription|null $subscription */
        $subscription = $tenant->planSubscriptions()
            ->where('slug', self::MAIN_SLUG)
            ->latest('id')
            ->first();

        return $subscription;
    }

    public function planKey(Tenant $tenant): ?PlanKey
    {
        $subscription = $this->activeFor($tenant);

        if ($subscription === null) {
            return null;
        }

        return PlanCatalog::planKeyFor((string) $subscription->plan->slug);
    }

    public function cycle(Tenant $tenant): ?BillingCycle
    {
        $subscription = $this->activeFor($tenant);

        if ($subscription === null) {
            return null;
        }

        return PlanCatalog::cycleFor((string) $subscription->plan->slug);
    }

    /**
     * @return array{starts_at: CarbonInterface, ends_at: CarbonInterface}|null
     */
    public function period(Tenant $tenant): ?array
    {
        $subscription = $this->activeFor($tenant);

        if ($subscription === null || $subscription->starts_at === null || $subscription->ends_at === null) {
            return null;
        }

        return ['starts_at' => $subscription->starts_at, 'ends_at' => $subscription->ends_at];
    }

    /**
     * Whole remaining days, rounded up (a subscription ending in 1 hour
     * still reports 1). Null when there is no active subscription.
     */
    public function remainingDays(Tenant $tenant): ?int
    {
        $period = $this->period($tenant);

        if ($period === null) {
            return null;
        }

        $seconds = Carbon::now()->diffInSeconds($period['ends_at'], false);

        if ($seconds <= 0) {
            return 0;
        }

        return (int) ceil($seconds / 86400);
    }
}
