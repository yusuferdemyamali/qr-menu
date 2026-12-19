<?php

namespace App\Modules\Subscriptions\Console;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Events\SubscriptionLegacyMigrated;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Legacy → subscription migration (Faz 10.4 §18).
 *
 * - Never assigns a paid plan in bulk without an explicit tenant.
 * - --dry-run reports without writing.
 * - --tenant=ID --plan=slug assigns exactly one tenant (simulated source).
 * - Successful activation clears the legacy exception permanently: legacy
 *   keys off "no active subscription", so it cannot return; and a later
 *   expiry moves the tenant to expired, never back to legacy.
 */
final class LegacyMigrationCommand extends Command
{
    protected $signature = 'subscriptions:migrate-legacy
        {--dry-run : Report without writing}
        {--tenant= : Explicit tenant id for single assignment}
        {--plan= : Target plan slug for --tenant}';

    protected $description = 'Report or migrate legacy tenants into the subscription system';

    public function handle(
        LegacyAccess $legacy,
        SubscriptionService $subscriptions,
        SubscriptionLifecycleService $lifecycle,
        ActivateSubscription $activate,
    ): int {
        $dryRun = (bool) $this->option('dry-run');
        $tenantId = $this->option('tenant');
        $planSlug = $this->option('plan');

        if ($tenantId !== null) {
            /** @var Tenant|null $tenant */
            $tenant = Tenant::query()->whereKey($tenantId)->first();

            if ($tenant === null) {
                $this->error("Tenant [{$tenantId}] bulunamadı.");

                return self::FAILURE;
            }

            if (! $legacy->isLegacy($tenant)) {
                $this->error('Tenant legacy değil; toplu atama yapılmadı.');

                return self::FAILURE;
            }

            if ($planSlug === null || ! PlanCatalog::isValidSlug($planSlug)) {
                $this->error('Geçerli --plan=<paket>-<periyot> gerekli.');

                return self::FAILURE;
            }

            $preview = $lifecycle->previewDowngrade($tenant, PlanCatalog::planKeyFor($planSlug) ?? PlanKey::Standard, PlanCatalog::cycleFor($planSlug) ?? BillingCycle::Monthly);

            if ($dryRun) {
                $this->info("DRY-RUN tenant {$tenant->getKey()} -> {$planSlug}");
                $this->line('Kullanım: '.json_encode($preview['usage']).' Limitler: '.json_encode($preview['new_limits']));

                return self::SUCCESS;
            }

            try {
                $subscription = $activate->handle($tenant, $planSlug);
            } catch (\LogicException $e) {
                $this->error('Aktivasyon başarısız: '.$e->getMessage());

                return self::FAILURE;
            }
            $lifecycle->audit($tenant, 'legacy_migrated', 'system', null, $subscription, null, $planSlug, null, $subscription->ends_at, null, 'simulated', 'Legacy geçişi');
            event(new SubscriptionLegacyMigrated($tenant, $subscription, 'system', null, 'simulated'));
            $this->info("Tenant {$tenant->getKey()} -> {$planSlug} aktive edildi.");

            return self::SUCCESS;
        }

        $rows = Tenant::query()->orderBy('id')->get();
        $legacyRows = $rows->filter(fn (Tenant $t): bool => $legacy->isLegacy($t));

        $this->info('Toplam tenant: '.$rows->count().', legacy: '.$legacyRows->count());

        foreach ($legacyRows as $tenant) {
            $active = $subscriptions->latestMain($tenant);
            $this->line("- #{$tenant->getKey()} {$tenant->slug} created_at={$tenant->created_at} history=".($active !== null ? 'var' : 'yok'));
        }

        if ($dryRun) {
            $this->info('DRY-RUN: veri değiştirilmedi.');

            return self::SUCCESS;
        }

        $this->error('Toplu ücretli atama yasak: --tenant ve --plan ile tekil işlem yapın.');

        return self::FAILURE;
    }
}
