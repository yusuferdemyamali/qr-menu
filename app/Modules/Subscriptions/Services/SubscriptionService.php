<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Enums\SubscriptionStatus;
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

        if ($subscription === null || ! $this->isValid($subscription)) {
            return null;
        }

        return $subscription;
    }

    /**
     * Server-side validity (Faz 10.4): starts_at <= now < ends_at plus the
     * package active() predicate. The package alone ignores starts_at, so a
     * future-dated scheduled row must never read as valid early.
     */
    public function isValid(Subscription $subscription): bool
    {
        $now = Carbon::now();

        if ($subscription->starts_at !== null && $now->lt($subscription->starts_at)) {
            return false;
        }

        if ($subscription->ends_at !== null && $now->gte($subscription->ends_at)) {
            return false;
        }

        return $subscription->active();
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

    /**
     * Conceptual status (Faz 10.4 §4). Single source: derived from the
     * latest main row + validity + canceled_at + legacy. Never stored in a
     * second table.
     *
     * - no_subscription: never had a main row
     * - legacy: no valid sub but grandfathered (LegacyAccess)
     * - active: valid and not scheduled-cancelled
     * - cancellation_scheduled: valid until ends_at with canceled_at set
     * - expired: had a main row, now invalid, not legacy
     */
    public function status(Tenant $tenant, LegacyAccess $legacy): string
    {
        $active = $this->activeFor($tenant);

        if ($active !== null) {
            return $active->canceled_at !== null
                ? SubscriptionStatus::CancellationScheduled->value
                : SubscriptionStatus::Active->value;
        }

        if ($legacy->isLegacy($tenant)) {
            return SubscriptionStatus::Legacy->value;
        }

        return $this->latestMain($tenant) !== null
            ? SubscriptionStatus::Expired->value
            : SubscriptionStatus::NoSubscription->value;
    }

    public function isCancellationScheduled(Tenant $tenant): bool
    {
        $active = $this->activeFor($tenant);

        return $active !== null && $active->canceled_at !== null;
    }
}
