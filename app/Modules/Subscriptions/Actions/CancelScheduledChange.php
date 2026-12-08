<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Events\SubscriptionPendingChangeCancelled;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Cancels a pending period-end change before it takes effect (Faz 10.4 §7).
 */
final class CancelScheduledChange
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
    ): SubscriptionScheduledChange {
        if (! $tenant->is_active) {
            throw new LogicException('Pasif işletmede abonelik işlemi yapılamaz.');
        }

        $result = DB::transaction(function () use ($tenant, $actor, $actorId, $source, $reason): SubscriptionScheduledChange {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException('Pasif işletmede abonelik işlemi yapılamaz.');
            }

            $pending = $this->lifecycle->pendingChange($locked);

            if ($pending === null) {
                throw new LogicException('İptal edilecek bekleyen değişiklik yok.');
            }

            $pending->update(['status' => SubscriptionScheduledChange::STATUS_CANCELLED]);

            $active = $this->subscriptions->activeFor($locked);

            $this->lifecycle->audit($locked, 'pending_change_cancelled', $actor, $actorId, $active, $pending->target_plan_slug, null, null, null, $pending->price_kurus, $source, $reason);

            $pending->refresh();

            return $pending;
        });

        $this->cache->invalidate($tenant);
        event(new SubscriptionPendingChangeCancelled($tenant, null, $actor, $actorId, $source));

        return $result;
    }
}
