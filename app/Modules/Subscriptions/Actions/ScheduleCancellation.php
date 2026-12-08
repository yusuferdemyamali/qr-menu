<?php

namespace App\Modules\Subscriptions\Actions;

use App\Modules\Subscriptions\Events\SubscriptionCancellationScheduled;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;

/**
 * Period-end cancellation (Faz 10.4 §11). Never immediate: rights persist
 * until ends_at. Revocation restores the open period without new rows.
 */
final class ScheduleCancellation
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
        bool $confirmDropPending = false,
    ): Subscription {
        if (! $tenant->is_active) {
            throw new LogicException('Pasif işletmede abonelik işlemi yapılamaz.');
        }

        $result = DB::transaction(function () use ($tenant, $actor, $actorId, $source, $reason, $confirmDropPending) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw new LogicException('Pasif işletmede abonelik işlemi yapılamaz.');
            }

            $active = $this->subscriptions->activeFor($locked);

            if ($active === null) {
                throw new LogicException('İptal edilecek aktif abonelik yok.');
            }

            if ($active->canceled_at !== null) {
                throw new LogicException('Abonelik zaten dönem sonunda iptal planlı.');
            }

            $pending = $this->lifecycle->pendingChange($locked);

            if ($pending !== null && ! $confirmDropPending) {
                throw new LogicException('Bekleyen değişiklik varken iptal için açık onay gerekli.');
            }

            if ($pending !== null) {
                $pending->update(['status' => SubscriptionScheduledChange::STATUS_CANCELLED]);
                $this->lifecycle->audit($locked, 'pending_change_cancelled', $actor, $actorId, $active, $pending->target_plan_slug, null, null, null, null, $source, 'İptal ile açık onayla kaldırıldı.');
            }

            $active->update(['canceled_at' => Carbon::now()]);

            $this->lifecycle->audit($locked, 'cancellation_scheduled', $actor, $actorId, $active, (string) $active->plan->slug, null, $active->ends_at, $active->ends_at, null, $source, $reason);

            return $active;
        });

        $this->cache->invalidate($tenant);
        event(new SubscriptionCancellationScheduled($tenant, $result, $actor, $actorId, $source));

        $result->refresh();

        return $result;
    }
}
