<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Events\SubscriptionDowngradeScheduled;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\PlanCatalogSync;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Period-end downgrade scheduling (Faz 10.4 §7).
 *
 * Rights stay intact until the current ends_at; the target plan activates
 * at that timestamp via the scheduler. At most one pending change.
 */
final class ScheduleDowngrade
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
        bool $confirmReplace = false,
    ): SubscriptionScheduledChange {
        $targetKey = PlanCatalog::planKeyFor($targetPlanSlug);
        $targetCycle = PlanCatalog::cycleFor($targetPlanSlug);

        if ($targetKey === null || $targetCycle === null) {
            throw new LogicException(__('errors.subscription.invalid_plan_slug', ['slug' => $targetPlanSlug]));
        }

        if ($source !== 'admin' && (string) config('subscription.activation_mode', 'disabled') !== 'simulated') {
            throw new LogicException(__('errors.subscription.simulation_locked_downgrade'));
        }

        if (! $tenant->is_active) {
            throw new LogicException(__('errors.subscription.passive_change'));
        }

        $result = DB::transaction(function () use ($tenant, $targetPlanSlug, $targetKey, $targetCycle, $actor, $actorId, $source, $reason, $confirmReplace): SubscriptionScheduledChange {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException(__('errors.subscription.passive_change'));
            }

            PlanCatalogSync::sync();

            $active = $this->subscriptions->activeFor($locked);

            if ($active === null || $active->ends_at === null) {
                throw new LogicException(__('errors.subscription.no_active_plan_downgrade'));
            }

            $currentSlug = (string) $active->plan->slug;
            $currentKey = PlanCatalog::planKeyFor($currentSlug);

            if ($currentKey === null) {
                throw new LogicException(__('errors.subscription.plan_unresolvable'));
            }

            if ($currentSlug === $targetPlanSlug) {
                throw new LogicException(__('errors.subscription.same_plan_downgrade'));
            }

            if (! PlanCatalog::isDowngrade($currentKey, $targetKey)) {
                throw new LogicException(__('errors.subscription.downgrade_only_endpoint'));
            }

            if ($active->canceled_at !== null) {
                throw new LogicException(__('errors.subscription.cancel_blocks_downgrade'));
            }

            $existing = $this->lifecycle->pendingChange($locked);

            if ($existing !== null) {
                if (! $confirmReplace) {
                    throw new LogicException(__('errors.subscription.pending_confirm_change'));
                }
                $existing->update(['status' => SubscriptionScheduledChange::STATUS_CANCELLED]);
                $this->lifecycle->audit($locked, 'pending_change_cancelled', $actor, $actorId, $active, $existing->target_plan_slug, null, null, null, null, $source, 'Açık onayla değiştirildi.');
            }

            $priceKurus = PlanCatalog::priceKurus($targetKey, $targetCycle);

            /** @var SubscriptionScheduledChange $row */
            $row = SubscriptionScheduledChange::query()->create([
                'tenant_id' => $locked->getKey(),
                'subscription_id' => $active->getKey(),
                'kind' => SubscriptionScheduledChange::KIND_DOWNGRADE,
                'target_plan_slug' => $targetPlanSlug,
                'effective_at' => $active->ends_at,
                'status' => SubscriptionScheduledChange::STATUS_PENDING,
                'actor' => $actor,
                'actor_id' => $actorId,
                'price_kurus' => $priceKurus,
                'currency' => PlanCatalog::CURRENCY,
                'reason' => $reason,
            ]);

            $this->lifecycle->audit($locked, 'downgrade_scheduled', $actor, $actorId, $active, $currentSlug, $targetPlanSlug, $active->ends_at, $active->ends_at, $priceKurus, $source, $reason);

            return $row;
        });

        $this->cache->invalidate($tenant);
        event(new SubscriptionDowngradeScheduled($tenant, null, $actor, $actorId, $source));

        return $result;
    }
}
