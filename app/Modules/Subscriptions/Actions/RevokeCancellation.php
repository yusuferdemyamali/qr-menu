<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Events\SubscriptionCancellationRevoked;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;

/**
 * Revokes a period-end cancellation (Faz 10.4 §11). No new period rows.
 */
final class RevokeCancellation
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
        string $actor = 'owner',
        ?int $actorId = null,
        string $source = 'simulated',
        ?string $reason = null,
    ): Subscription {
        if (! $tenant->is_active) {
            throw new LogicException(__('errors.subscription.passive_operation'));
        }

        $result = DB::transaction(function () use ($tenant, $actor, $actorId, $source, $reason) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException(__('errors.subscription.passive_operation'));
            }

            $active = $this->subscriptions->activeFor($locked);

            if ($active === null) {
                throw new LogicException(__('errors.subscription.no_active_revoke'));
            }

            if ($active->canceled_at === null) {
                throw new LogicException(__('errors.subscription.no_scheduled_cancel'));
            }

            $active->update(['canceled_at' => null]);

            $this->lifecycle->audit($locked, 'cancellation_revoked', $actor, $actorId, $active, (string) $active->plan->slug, null, $active->ends_at, $active->ends_at, null, $source, $reason);

            return $active;
        });

        $this->cache->invalidate($tenant);
        event(new SubscriptionCancellationRevoked($tenant, $result, $actor, $actorId, $source));

        $result->refresh();

        return $result;
    }
}
