<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Events\SubscriptionChangedByAdmin;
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
 * Immediate package replacement for platform-admin use (Faz 10.4 §17).
 *
 * Unlike the owner upgrade path, any rank move applies at once (up,
 * down or lateral) — downgrade data-protection still holds because rows
 * are never deleted, only the active plan pointer moves. Requires an
 * explicit reason, never touches is_active, and reuses the central
 * invariants (single valid main row, tenant lock, audit).
 */
final class ReplaceSubscriptionImmediately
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
        string $actor,
        ?int $actorId,
        string $source,
        ?string $reason,
        bool $confirmPending = false,
        bool $revokeCancel = false,
    ): Subscription {
        $targetKey = PlanCatalog::planKeyFor($targetPlanSlug);
        $targetCycle = PlanCatalog::cycleFor($targetPlanSlug);

        if ($targetKey === null || $targetCycle === null) {
            throw new LogicException(__('errors.subscription.invalid_plan_slug', ['slug' => $targetPlanSlug]));
        }

        if (! $tenant->is_active) {
            throw new LogicException(__('errors.subscription.passive_change'));
        }

        $result = DB::transaction(function () use ($tenant, $targetPlanSlug, $targetKey, $targetCycle, $actor, $actorId, $source, $reason, $confirmPending, $revokeCancel): array {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException(__('errors.subscription.passive_change'));
            }

            PlanCatalogSync::sync();

            $active = $this->subscriptions->activeFor($locked);

            if ($active === null) {
                throw new LogicException(__('errors.subscription.no_active_assign_first'));
            }

            $currentSlug = (string) $active->plan->slug;

            if ($currentSlug === $targetPlanSlug) {
                throw new LogicException(__('errors.subscription.same_plan'));
            }

            // Atomic reconciliation inside the same lock: a pending change
            // or scheduled cancellation is only dropped with explicit
            // confirmation, never silently.
            $pending = $this->lifecycle->pendingChange($locked);

            if ($pending !== null && ! $confirmPending) {
                throw new LogicException(__('errors.subscription.pending_confirm_admin'));
            }

            if ($pending !== null) {
                $pending->update(['status' => SubscriptionScheduledChange::STATUS_CANCELLED]);
                $this->lifecycle->audit($locked, 'pending_change_cancelled', $actor, $actorId, $active, (string) $pending->getAttribute('target_plan_slug'), null, null, null, null, $source, 'Admin değişimi: açık onayla kaldırıldı.');
            }

            if ($active->getAttribute('canceled_at') !== null && ! $revokeCancel) {
                throw new LogicException(__('errors.subscription.cancel_confirm_admin'));
            }

            if ($active->getAttribute('canceled_at') !== null) {
                $active->update(['canceled_at' => null]);
                $this->lifecycle->audit($locked, 'cancellation_revoked', $actor, $actorId, $active, $currentSlug, null, $active->ends_at, $active->ends_at, null, $source, 'Admin değişimi: iptal geri alındı.');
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

            $this->lifecycle->audit($locked, 'changed_by_admin', $actor, $actorId, $created, $currentSlug, $targetPlanSlug, $originalEnds, $created->ends_at, $priceKurus, $source, $reason);

            return ['subscription' => $created, 'from' => $currentSlug];
        });

        /** @var Subscription $subscription */
        $subscription = $result['subscription'];

        $this->cache->invalidate($tenant);
        event(new SubscriptionChangedByAdmin($tenant, $subscription, $actor, $actorId, $source));

        $subscription->refresh();

        return $subscription;
    }
}
