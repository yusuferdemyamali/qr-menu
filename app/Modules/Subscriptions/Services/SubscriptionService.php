<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Enums\SubscriptionStatus;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    /**
     * Request-scoped memo of the latest 'main' subscription row per tenant
     * (PERF-003). activeFor() and latestMain() ran the identical query —
     * latest row where slug='main' — so one render executed it 5–13 times
     * plus a lazy `plan` load per fresh instance. Both now share this one
     * cached row (null included: array_key_exists, never isset on values).
     *
     * Lifecycle: this service is bound `scoped` (service provider), so the
     * memo dies with the request/job scope — flushed between requests by
     * Octane/queue workers and irrelevant under FrankenPHP classic mode
     * (container rebuilt per request; worker mode is never used, see
     * Dockerfile). No static/process-global state, no Redis.
     *
     * Validity is NOT memoized: isValid() is re-derived from the cached
     * row's dates on every activeFor() call, so time travel inside one
     * request still flips active/expired correctly.
     *
     * Same-request mutations must call forget() (see listener + actions);
     * production mutations only happen via Actions, all of which either
     * dispatch a lifecycle event (listener forgets) or forget explicitly.
     *
     * Entries are also keyed by the current database transaction level:
     * authorization decisions are taken under a tenant row lock in their
     * own transaction, so a row read before that lock (or in another
     * transaction) is never reused as if it were fresh. Post-commit reads
     * re-query instead of trusting a pre-lock snapshot.
     *
     * @var array<string, array{level: int, subscription: Subscription|null}>
     */
    private array $latestMainByTenant = [];

    public function activeFor(Tenant $tenant): ?Subscription
    {
        $subscription = $this->latestMainCached($tenant);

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
        return $this->latestMainCached($tenant);
    }

    /**
     * Drop the memoized latest-main row for one tenant (same-request
     * mutation freshness). Keys are tenant-scoped — forgetting one tenant
     * never touches another tenant's entry.
     */
    public function forget(Tenant $tenant): void
    {
        unset($this->latestMainByTenant[$this->memoKey($tenant)]);
    }

    /**
     * Drop every memoized row. Intended for lifecycle boundaries that have
     * no single tenant (tests simulating a new request scope, console
     * batch hygiene) — never needed for cross-request freshness, which
     * the scoped binding already guarantees.
     */
    public function forgetAll(): void
    {
        $this->latestMainByTenant = [];
    }

    private function latestMainCached(Tenant $tenant): ?Subscription
    {
        $key = $this->memoKey($tenant);

        if ($key === null) {
            // Unsaved tenant has no subscription identity to memoize on.
            return $this->fetchLatestMain($tenant);
        }

        $level = DB::transactionLevel();
        $entry = $this->latestMainByTenant[$key] ?? null;

        if ($entry !== null && $entry['level'] === $level) {
            return $entry['subscription'];
        }

        $this->latestMainByTenant[$key] = [
            'level' => $level,
            'subscription' => $this->fetchLatestMain($tenant),
        ];

        return $this->latestMainByTenant[$key]['subscription'];
    }

    private function fetchLatestMain(Tenant $tenant): ?Subscription
    {
        /** @var Subscription|null $subscription */
        $subscription = $tenant->planSubscriptions()
            ->where('slug', self::MAIN_SLUG)
            ->latest('id')
            ->first();

        // Deliberately no with('plan'): the shared instance caches the
        // lazy `plan` relation after its first access, so plan SQL runs
        // at most once per request and only when a caller actually needs
        // the plan. Eager loading here would add a plans query to
        // gate-only paths (e.g. media) that never read the plan.
        return $subscription;
    }

    private function memoKey(Tenant $tenant): ?string
    {
        $id = $tenant->getKey();

        if ($id === null || $id === '') {
            return null;
        }

        return $tenant->getMorphClass().':'.(string) $id;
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
