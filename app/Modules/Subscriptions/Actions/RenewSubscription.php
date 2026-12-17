<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Events\SubscriptionRenewed;
use App\Modules\Subscriptions\Models\SubscriptionAudit;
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
 * Manual renewal (Faz 10.4 §10). No auto-charge, simulated only.
 *
 * - Active early renewal: new ends = old ends + period (remaining kept).
 * - Expired renewal: new period starts now, same package preserved.
 * - Quotas are never reset; history prices untouched.
 * - Pending change / scheduled cancel block renewal unless explicitly
 *   confirmed (never silently dropped or moved).
 * - Idempotency-Key dedupes double submits (unique per tenant).
 */
final class RenewSubscription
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
        ?string $cycle = null,
        string $actor = 'owner',
        ?int $actorId = null,
        string $source = 'simulated',
        ?string $reason = null,
        ?string $idempotencyKey = null,
        bool $confirmPending = false,
    ): Subscription {
        if ($source !== 'admin' && (string) config('subscription.activation_mode', 'disabled') !== 'simulated') {
            throw new LogicException(__('errors.subscription.simulation_locked_renew'));
        }

        if (! $tenant->is_active) {
            throw new LogicException(__('errors.subscription.passive_renew'));
        }

        $requestedCycle = $cycle !== null ? BillingCycle::tryFrom($cycle) : null;

        if ($cycle !== null && $requestedCycle === null) {
            throw new LogicException(__('errors.subscription.invalid_renew_cycle'));
        }

        if ($idempotencyKey !== null) {
            $existing = SubscriptionAudit::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->where('event', 'renewed')
                ->latest('id')
                ->first();

            if ($existing instanceof SubscriptionAudit && $existing->subscription_id !== null) {
                // Never trust a memo primed before this check: a concurrent
                // cancellation/replacement may already be committed.
                $this->subscriptions->forget($tenant);
                $current = $this->subscriptions->activeFor($tenant);

                if ($current !== null && (int) $current->getKey() === (int) $existing->subscription_id) {
                    return $current;
                }
            }
        }

        $result = DB::transaction(function () use ($tenant, $requestedCycle, $actor, $actorId, $source, $reason, $idempotencyKey, $confirmPending): Subscription {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException(__('errors.subscription.passive_renew'));
            }

            if ($idempotencyKey !== null) {
                $dup = SubscriptionAudit::query()
                    ->where('tenant_id', $locked->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->where('event', 'renewed')
                    ->latest('id')
                    ->first();

                if ($dup instanceof SubscriptionAudit && $dup->subscription_id !== null) {
                    /** @var Subscription|null $same */
                    $same = $locked->planSubscriptions()->whereKey($dup->subscription_id)->first();

                    if ($same !== null && $this->subscriptions->isValid($same)) {
                        return $same;
                    }
                }
            }

            PlanCatalogSync::sync();

            $active = $this->subscriptions->activeFor($locked);

            if ($active !== null && $active->canceled_at !== null) {
                throw new LogicException(__('errors.subscription.cancel_blocks_renew'));
            }

            $pending = $this->lifecycle->pendingChange($locked);

            if ($pending !== null && ! $confirmPending) {
                throw new LogicException(__('errors.subscription.pending_confirm_renew'));
            }

            if ($active !== null) {
                $currentSlug = (string) $active->plan->slug;
                $currentKey = PlanCatalog::planKeyFor($currentSlug);
                $currentCycle = PlanCatalog::cycleFor($currentSlug);

                if ($currentKey === null || $currentCycle === null || $active->ends_at === null) {
                    throw new LogicException(__('errors.subscription.subscription_unresolvable'));
                }

                $useCycle = $requestedCycle ?? $currentCycle;
                $newEnds = $this->lifecycle->extendPeriod($useCycle, $active->ends_at);
                $fromEnds = $active->ends_at;
                $priceKurus = PlanCatalog::priceKurus($currentKey, $useCycle);

                $active->update(['ends_at' => $newEnds]);

                if ($pending !== null) {
                    $pending->update(['effective_at' => $newEnds]);
                    $this->lifecycle->audit($locked, 'pending_change_moved_by_renewal', $actor, $actorId, $active, $pending->target_plan_slug, $pending->target_plan_slug, $fromEnds, $newEnds, $pending->price_kurus, $source, $reason ?? 'Yenileme ile açık onayla taşındı.');
                }

                $this->lifecycle->audit($locked, 'renewed', $actor, $actorId, $active, $currentSlug, $currentSlug, $fromEnds, $newEnds, $priceKurus, $source, $reason, $idempotencyKey);

                $active->refresh();

                return $active;
            }

            $history = $this->subscriptions->latestMain($locked);

            if ($history === null) {
                throw new LogicException(__('errors.subscription.no_history_renew'));
            }

            $historySlug = (string) $history->plan->slug;
            $historyKey = PlanCatalog::planKeyFor($historySlug);
            $historyCycle = PlanCatalog::cycleFor($historySlug);

            if ($historyKey === null || $historyCycle === null) {
                throw new LogicException(__('errors.subscription.history_plan_unresolvable'));
            }

            $useCycle = $requestedCycle ?? $historyCycle;
            $targetSlug = PlanCatalog::slugFor($historyKey, $useCycle);

            /** @var Plan $plan */
            $plan = Plan::query()->where('slug', $targetSlug)->firstOrFail();

            $now = Carbon::now();
            $period = $this->lifecycle->periodFor($useCycle, $now);
            $priceKurus = PlanCatalog::priceKurus($historyKey, $useCycle);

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

            $this->lifecycle->audit($locked, 'renewed', $actor, $actorId, $created, $historySlug, $targetSlug, $history->ends_at, $created->ends_at, $priceKurus, $source, $reason, $idempotencyKey);

            return $created;
        });

        $this->cache->invalidate($tenant);
        event(new SubscriptionRenewed($tenant, $result, $actor, $actorId, $source));

        $result->refresh();

        return $result;
    }
}
