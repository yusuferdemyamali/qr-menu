<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Events\SubscriptionUpgraded;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\PlanCatalogSync;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravelcm\Subscriptions\Models\Plan;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;

/**
 * Immediate upgrade (Faz 10.4 §6): higher package takes effect NOW.
 *
 * - New period starts at confirmation time; remaining time is NOT carried
 *   over (simulation policy, shown pre-confirm).
 * - Previous period row is closed (ends_at = now) and kept as history.
 * - A pending downgrade/cycle change is atomically reconciled (cancelled).
 * - A scheduled period-end cancellation is atomically revoked.
 * - Paid path requires simulated mode; admin path (source admin + reason)
 *   bypasses the simulation gate but follows the same invariants.
 */
final class UpgradeSubscription
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly SubscriptionCacheInvalidator $cache,
    ) {}

    /**
     * @throws LogicException
     */
    public function handle(
        Tenant $tenant,
        string $targetPlanSlug,
        string $actor = 'owner',
        ?int $actorId = null,
        string $source = 'simulated',
        ?string $reason = null,
    ): Subscription {
        $targetKey = PlanCatalog::planKeyFor($targetPlanSlug);
        $targetCycle = PlanCatalog::cycleFor($targetPlanSlug);

        if ($targetKey === null || $targetCycle === null) {
            throw new LogicException(__('errors.subscription.invalid_plan_slug', ['slug' => $targetPlanSlug]));
        }

        if ($source !== 'admin' && (string) config('subscription.activation_mode', 'disabled') !== 'simulated') {
            throw new LogicException(__('errors.subscription.simulation_locked_upgrade'));
        }

        if (! $tenant->is_active) {
            throw new LogicException(__('errors.subscription.passive_change'));
        }

        $result = DB::transaction(function () use ($tenant, $targetPlanSlug, $targetKey, $targetCycle, $actor, $actorId, $source, $reason): array {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException(__('errors.subscription.passive_change'));
            }

            PlanCatalogSync::sync();

            $active = $this->subscriptions->activeFor($locked);

            if ($active === null) {
                throw new LogicException(__('errors.subscription.no_active_first_activation'));
            }

            $currentSlug = (string) $active->plan->slug;
            $currentKey = PlanCatalog::planKeyFor($currentSlug);

            if ($currentKey === null) {
                throw new LogicException(__('errors.subscription.plan_unresolvable'));
            }

            if ($currentSlug === $targetPlanSlug) {
                throw new LogicException(__('errors.subscription.same_plan_upgrade'));
            }

            if (! PlanCatalog::isUpgrade($currentKey, $targetKey)) {
                throw new LogicException(__('errors.subscription.upgrade_only_endpoint'));
            }

            /** @var Plan $plan */
            $plan = Plan::query()->where('slug', $targetPlanSlug)->firstOrFail();

            $now = Carbon::now();
            $period = $this->lifecycle->periodFor($targetCycle, $now);
            $priceKurus = PlanCatalog::priceKurus($targetKey, $targetCycle);
            $originalEnds = $active->ends_at;

            $active->update(['ends_at' => $now]);

            /** @var Subscription $created */
            $created = $locked->planSubscriptions()->create([
                'name' => ['tr' => 'Ana abonelik', 'en' => 'Main subscription'],
                'slug' => SubscriptionService::MAIN_SLUG,
                'plan_id' => $plan->getKey(),
                'trial_ends_at' => null,
                'starts_at' => $period['starts_at'],
                'ends_at' => $period['ends_at'],
                'canceled_at' => null,
            ]);

            if ($created->slug !== SubscriptionService::MAIN_SLUG) {
                $created->update(['slug' => SubscriptionService::MAIN_SLUG]);
            }

            $pending = $this->lifecycle->pendingChange($locked);

            if ($pending !== null) {
                $pending->update(['status' => SubscriptionScheduledChange::STATUS_SUPERSEDED]);
                $this->lifecycle->audit($locked, 'pending_change_superseded_by_upgrade', $actor, $actorId, $created, $pending->getAttribute('target_plan_slug'), $targetPlanSlug, null, $created->ends_at, $priceKurus, $source, $reason ?? 'Upgrade ile bekleyen değişiklik uzlaştırıldı.');
            }

            if ($active->getAttribute('canceled_at') !== null) {
                $this->lifecycle->audit($locked, 'cancellation_revoked', $actor, $actorId, $created, $currentSlug, $targetPlanSlug, null, $created->ends_at, $priceKurus, $source, $reason ?? 'Upgrade ile dönem sonu iptali geri alındı.');
            }

            $this->lifecycle->audit($locked, 'upgraded', $actor, $actorId, $created, $currentSlug, $targetPlanSlug, $originalEnds, $created->ends_at, $priceKurus, $source, $reason);

            return ['subscription' => $created, 'from' => $currentSlug];
        });

        /** @var Subscription $subscription */
        $subscription = $result['subscription'];

        $this->cache->invalidate($tenant);
        event(new SubscriptionUpgraded($tenant, $subscription, $actor, $actorId, $source));

        $subscription->refresh();

        return $subscription;
    }

    public static function targetCycle(string $planSlug): BillingCycle
    {
        return PlanCatalog::cycleFor($planSlug) ?? BillingCycle::Monthly;
    }
}
