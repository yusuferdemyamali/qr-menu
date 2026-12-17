<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Events\SubscriptionBillingCycleChanged;
use App\Modules\Subscriptions\Events\SubscriptionDowngraded;
use App\Modules\Subscriptions\Events\SubscriptionExpired;
use App\Modules\Subscriptions\Models\SubscriptionAudit;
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
 * Period-end materialization + expiration marking (Faz 10.4 §13).
 *
 * Idempotent: re-running applies nothing twice. Scheduler and
 * request-time checks share isValid() semantics; a late scheduler never
 * grants stale rights because entitlement reads already fail closed.
 */
final class ProcessSubscriptionExpiration
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly SubscriptionCacheInvalidator $cache,
    ) {}

    /**
     * Applies ONE tenant's due rows. Safe to call concurrently: tenant row
     * lock serializes with owner/admin mutations.
     *
     * @return array<int, string> applied event names.
     */
    public function handleTenant(Tenant $tenant, string $actor = 'scheduler'): array
    {
        $due = DB::transaction(function () use ($tenant, $actor): array {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            PlanCatalogSync::sync();

            $applied = [];
            $now = Carbon::now();
            $pending = $this->lifecycle->pendingChange($locked);

            // Passive tenants keep their pending rows untouched: nothing is
            // applied (and no event emitted) until reactivation. Rights stay
            // gated by is_active at the host layer regardless.
            $effectiveAt = $pending !== null ? $pending->getAttribute('effective_at') : null;

            if ($pending !== null && $locked->is_active && $effectiveAt instanceof \DateTimeInterface && $now->gte($effectiveAt)) {
                $this->applyPending($locked, $pending, $actor);

                // PERF-003: applyPending() created a new latest row (and
                // may have mutated the memoized instance in place). The
                // activeFor()/latestMain() re-reads below must re-query,
                // not serve the pre-application row — lifecycle events
                // (and their listener forget) only fire after this
                // transaction commits, which is too late for them.
                $this->subscriptions->forget($locked);

                $applied[] = (string) $pending->getAttribute('kind');
            }

            $active = $this->subscriptions->activeFor($locked);

            if ($active === null && $this->markExpiredOnce($locked, $actor)) {
                $applied[] = 'expired';
            }

            return $applied;
        });

        if ($due !== []) {
            $this->cache->invalidate($tenant);

            foreach ($due as $kind) {
                if ($kind === SubscriptionScheduledChange::KIND_DOWNGRADE) {
                    event(new SubscriptionDowngraded($tenant, null, $actor, null, 'system'));
                } elseif ($kind === SubscriptionScheduledChange::KIND_CYCLE_CHANGE) {
                    event(new SubscriptionBillingCycleChanged($tenant, null, $actor, null, 'system'));
                } elseif ($kind === 'expired') {
                    event(new SubscriptionExpired($tenant, null, $actor, null, 'system'));
                }
            }
        }

        return $due;
    }

    /**
     * @throws LogicException
     */
    private function applyPending(Tenant $locked, SubscriptionScheduledChange $pending, string $actor): void
    {
        $targetKey = PlanCatalog::planKeyFor($pending->target_plan_slug);
        $targetCycle = PlanCatalog::cycleFor($pending->target_plan_slug);

        if ($targetKey === null || $targetCycle === null) {
            $pending->update(['status' => SubscriptionScheduledChange::STATUS_SUPERSEDED]);
            $this->lifecycle->audit($locked, 'pending_change_superseded', $actor, null, null, $pending->target_plan_slug, null, null, null, null, 'system', 'Hedef paket çözümlenemedi.');

            return;
        }

        $latest = $this->subscriptions->latestMain($locked);

        if ($latest === null) {
            $pending->update(['status' => SubscriptionScheduledChange::STATUS_SUPERSEDED]);
            $this->lifecycle->audit($locked, 'pending_change_superseded', $actor, null, null, (string) $pending->getAttribute('target_plan_slug'), null, null, null, $this->priceOf($pending), 'system', 'Uygulama anında abonelik geçmişi yok.');

            return;
        }

        $expectedId = $pending->getAttribute('subscription_id');

        if ($expectedId !== null && (int) $latest->getKey() !== (int) $expectedId) {
            $pending->update(['status' => SubscriptionScheduledChange::STATUS_SUPERSEDED]);
            $this->lifecycle->audit($locked, 'pending_change_superseded', $actor, null, $latest, (string) $pending->getAttribute('target_plan_slug'), null, null, null, $this->priceOf($pending), 'system', 'Planlanan abonelik değişmiş.');

            return;
        }

        if ($latest->getAttribute('canceled_at') !== null) {
            $pending->update(['status' => SubscriptionScheduledChange::STATUS_CANCELLED]);
            $this->lifecycle->audit($locked, 'pending_change_cancelled', $actor, null, $latest, (string) $pending->getAttribute('target_plan_slug'), null, null, null, $this->priceOf($pending), 'system', 'Dönem sonu iptali varken planlı geçiş uygulanmadı.');

            return;
        }

        /** @var Plan $plan */
        $plan = Plan::query()->where('slug', (string) $pending->getAttribute('target_plan_slug'))->firstOrFail();

        $effectiveRaw = $pending->getAttribute('effective_at');
        $effective = $effectiveRaw instanceof \DateTimeInterface && Carbon::now()->gte($effectiveRaw)
            ? Carbon::parse($effectiveRaw->format('Y-m-d H:i:s'))
            : Carbon::now();

        $period = $this->lifecycle->periodFor($targetCycle, $effective);

        $latestEnds = $latest->getAttribute('ends_at');

        if ($latestEnds instanceof \DateTimeInterface && $latestEnds > $effective) {
            $latest->update(['ends_at' => $effective]);
        }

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

        $pending->update(['status' => SubscriptionScheduledChange::STATUS_APPLIED]);

        $kind = (string) $pending->getAttribute('kind');
        $targetSlug = (string) $pending->getAttribute('target_plan_slug');
        $priceKurus = $pending->getAttribute('price_kurus');
        $event = $kind === SubscriptionScheduledChange::KIND_DOWNGRADE ? 'downgraded' : 'billing_cycle_changed';
        $this->lifecycle->audit($locked, $event, $actor, null, $created, (string) $latest->plan->slug, $targetSlug, $effective, $created->ends_at, is_numeric($priceKurus) ? (int) $priceKurus : null, 'system', null);
    }

    private function priceOf(SubscriptionScheduledChange $pending): ?int
    {
        $price = $pending->getAttribute('price_kurus');

        return is_numeric($price) ? (int) $price : null;
    }

    /**
     * Writes the once-only expiry audit. Returns true only when this call
     * wrote it, so callers emit the Expired event exactly once.
     */
    private function markExpiredOnce(Tenant $locked, string $actor): bool
    {
        $latest = $this->subscriptions->latestMain($locked);

        if ($latest === null) {
            return false;
        }

        $already = SubscriptionAudit::query()
            ->where('tenant_id', $locked->getKey())
            ->where('event', 'expired')
            ->where('subscription_id', $latest->getKey())
            ->exists();

        if ($already) {
            return false;
        }

        $this->lifecycle->audit($locked, 'expired', $actor, null, $latest, (string) $latest->plan->slug, null, $latest->ends_at, $latest->ends_at, null, 'system', null);

        return true;
    }
}
