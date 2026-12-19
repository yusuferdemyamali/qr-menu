<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\PlanCatalogSync;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravelcm\Subscriptions\Models\Plan;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;

/**
 * Creates a tenant's FIRST main subscription (slug 'main').
 *
 * Invariants (every caller, every mode):
 * - The plan slug is the only client-controlled input; price, dates and
 *   features always come from PlanCatalog, never from the request.
 * - The tenant row is locked (lockForUpdate) inside a transaction: two
 *   concurrent first-activation attempts serialize, the second sees the
 *   first one's row and is rejected — no duplicates.
 * - At most one valid main subscription: a still-valid one blocks creation
 *   (no upgrade/change through this endpoint); expired history is kept.
 * - A passive tenant (is_active=false) can never be activated here.
 * - Periods are calendar months/years without overflow (Jan 31 + 1 month
 *   = Feb 28/29, never Mar 2/3; Feb 29 + 1 year = Feb 28).
 * - Any failure rolls the transaction back: no partial rows.
 */
final class ActivateSubscription
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /**
     * @throws LogicException on any invariant violation
     */
    public function handle(Tenant $tenant, string $planSlug): Subscription
    {
        $key = PlanCatalog::planKeyFor($planSlug);
        $cycle = PlanCatalog::cycleFor($planSlug);

        if ($key === null || $cycle === null) {
            throw new LogicException("Unknown plan slug [{$planSlug}].");
        }

        if (! $tenant->is_active) {
            throw new LogicException('Passive tenants cannot be activated.');
        }

        $subscription = DB::transaction(function () use ($tenant, $planSlug, $cycle): Subscription {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException('Passive tenants cannot be activated.');
            }

            // The endpoint works even if the seeder was never run; the sync
            // itself is idempotent and never touches subscriptions.
            PlanCatalogSync::sync();

            /** @var Plan $plan */
            $plan = Plan::query()->where('slug', $planSlug)->firstOrFail();

            if ($this->subscriptions->activeFor($locked) !== null) {
                throw new LogicException('Tenant already has a valid subscription.');
            }

            $startsAt = Carbon::now();
            $endsAt = $cycle === BillingCycle::Monthly
                ? (clone $startsAt)->addMonthNoOverflow()
                : (clone $startsAt)->addYearNoOverflow();

            /** @var Subscription $subscription */
            $subscription = $locked->planSubscriptions()->create([
                'name' => ['tr' => 'Ana abonelik', 'en' => 'Main subscription'],
                'slug' => SubscriptionService::MAIN_SLUG,
                'plan_id' => $plan->getKey(),
                'trial_ends_at' => null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);

            // The package's slug hook enforces uniqueness per subscriber, so
            // a re-activation after expiry would come back as 'main-1'. The
            // active main subscription is defined to carry slug 'main' (the
            // DB unique constraint was removed upstream, history rows may
            // share it), so normalize it here, inside the same transaction.
            // Updates never re-trigger the hook (no generate-on-update).
            if ($subscription->slug !== SubscriptionService::MAIN_SLUG) {
                $subscription->update(['slug' => SubscriptionService::MAIN_SLUG]);
            }

            return $subscription;
        });

        // PERF-003: activation dispatches no lifecycle event, and the
        // activeFor() probe above memoized this tenant's previous
        // (null/expired) latest row in the scoped SubscriptionService.
        // Forget it so later reads in this request see the new row.
        $this->subscriptions->forget($tenant);

        return $subscription;
    }
}
