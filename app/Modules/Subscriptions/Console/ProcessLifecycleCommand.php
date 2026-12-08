<?php

namespace App\Modules\Subscriptions\Console;

use App\Modules\Subscriptions\Actions\ProcessSubscriptionExpiration;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Laravelcm\Subscriptions\Models\Subscription;

/**
 * Period-end lifecycle processing (Faz 10.4 §13).
 *
 * Idempotent, chunked, tenant-locked. Without --tenant processes due rows
 * only (pending effective_at <= now, or recently expired without audit).
 * Overlapping runs are safe: per-tenant row locks serialize; without
 *Overlap prevention use `php artisan subscriptions:process-lifecycle`
 * on a single scheduler host.
 */
final class ProcessLifecycleCommand extends Command
{
    protected $signature = 'subscriptions:process-lifecycle
        {--tenant= : Only process a single tenant id}
        {--chunk=500 : Chunk size for due-row scans}';

    protected $description = 'Apply due subscription downgrades/cycle changes and mark expirations';

    public function handle(ProcessSubscriptionExpiration $processor): int
    {
        $tenantId = $this->option('tenant');

        if ($tenantId !== null) {
            /** @var Tenant|null $tenant */
            $tenant = Tenant::query()->whereKey($tenantId)->first();

            if ($tenant === null) {
                $this->error("Tenant [{$tenantId}] bulunamadı.");

                return self::FAILURE;
            }

            $applied = $processor->handleTenant($tenant);
            $this->info('Tenant '.$tenant->getKey().': '.($applied === [] ? 'yapılacak işlem yok' : implode(',', $applied)));

            return self::SUCCESS;
        }

        $now = Carbon::now();
        $processed = 0;
        $appliedCount = 0;

        SubscriptionScheduledChange::query()
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
            ->where('effective_at', '<=', $now)
            ->orderBy('id')
            ->chunkById((int) $this->option('chunk'), function ($rows) use ($processor, &$processed, &$appliedCount): void {
                foreach ($rows as $row) {
                    /** @var Tenant|null $tenant */
                    $tenant = Tenant::query()->whereKey($row->tenant_id)->first();

                    if ($tenant === null) {
                        continue;
                    }

                    $applied = $processor->handleTenant($tenant);
                    $processed++;

                    if ($applied !== []) {
                        $appliedCount++;
                    }
                }
            });

        // Recently expired without audit: latest main ended <= now, no
        // active, no expired audit yet. Chunked by subscription id. Tenant
        // morph filter keeps the scan scoped to tenants.
        Subscription::query()
            ->where('subscriber_type', (new Tenant)->getMorphClass())
            ->where('slug', SubscriptionService::MAIN_SLUG)
            ->where('ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById((int) $this->option('chunk'), function ($rows) use ($processor, &$processed): void {
                foreach ($rows as $sub) {
                    /** @var Tenant|null $tenant */
                    $tenant = Tenant::query()->where('id', $sub->subscriber_id)->first();

                    if ($tenant === null) {
                        continue;
                    }

                    // handleTenant is idempotent; expired-only tenants get
                    // their once-only audit here.
                    $before = $processed;
                    $processor->handleTenant($tenant);
                    $processed = $before + 1;
                }
            });

        $this->info("Tamamlandı: {$processed} tenant tarandı, {$appliedCount} dönem-sonu geçiş uygulandı.");

        return self::SUCCESS;
    }
}
