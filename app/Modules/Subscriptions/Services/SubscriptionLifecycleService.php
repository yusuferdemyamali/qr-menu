<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Models\SubscriptionAudit;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Laravelcm\Subscriptions\Models\Subscription;

/**
 * Central lifecycle reads (Faz 10.4 §5).
 *
 * Date math is calendar month/year with NoOverflow (Jan 31 + 1 month =
 * Feb 28/29). Validity is starts_at <= now < ends_at; the scheduler only
 * materializes period-end rows — request-time checks never depend on it.
 *
 * Scheduled-change price policy (§21): the catalog price at schedule time
 * is snapshotted (price_kurus) and honored at apply time even if the
 * catalog changed since. Re-confirmation is therefore never silently
 * required; the snapshot is audited.
 */
final class SubscriptionLifecycleService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly QuotaService $quotas,
    ) {}

    public function pendingChange(Tenant $tenant): ?SubscriptionScheduledChange
    {
        /** @var SubscriptionScheduledChange|null $row */
        $row = SubscriptionScheduledChange::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
            ->latest('id')
            ->first();

        return $row;
    }

    /**
     * @return array{starts_at: CarbonInterface, ends_at: CarbonInterface}
     */
    public function periodFor(BillingCycle $cycle, ?\DateTimeInterface $from = null): array
    {
        $starts = $from instanceof \DateTimeInterface
            ? Carbon::parse($from->format('Y-m-d H:i:s'))
            : Carbon::now();

        $ends = $cycle === BillingCycle::Monthly
            ? (clone $starts)->addMonthNoOverflow()
            : (clone $starts)->addYearNoOverflow();

        return ['starts_at' => $starts, 'ends_at' => $ends];
    }

    public function extendPeriod(BillingCycle $cycle, \DateTimeInterface $fromEndsAt): CarbonInterface
    {
        $base = Carbon::parse($fromEndsAt->format('Y-m-d H:i:s'));

        return $cycle === BillingCycle::Monthly
            ? $base->addMonthNoOverflow()
            : $base->addYearNoOverflow();
    }

    /**
     * Server-computed downgrade preview (Faz 10.4 §7). No mutation.
     *
     * @return array{target_plan: string, target_plan_slug: string, effective_at: string|null, current_plan: string|null, lost_features: list<string>, new_limits: array<string, int|null>, usage: array<string, int>, over_quota: array<string, bool>, public_notes: list<string>}
     */
    public function previewDowngrade(Tenant $tenant, PlanKey $target, BillingCycle $targetCycle): array
    {
        $active = $this->subscriptions->activeFor($tenant);
        $currentKey = $this->subscriptions->planKey($tenant);

        $usage = [
            'products' => $this->quotas->usage($tenant, ResourceKey::Products),
            'categories' => $this->quotas->usage($tenant, ResourceKey::Categories),
            'pages' => $this->quotas->usage($tenant, ResourceKey::Pages),
            'storage_bytes' => $this->quotas->usage($tenant, ResourceKey::StorageBytes),
        ];

        $newLimits = [
            'products' => $this->catalogLimit($target, FeatureKey::ProductsLimit),
            'categories' => $this->catalogLimit($target, FeatureKey::CategoriesLimit),
            'pages' => $this->catalogLimit($target, FeatureKey::PagesLimit),
            'storage_bytes' => $this->catalogLimit($target, FeatureKey::StorageLimitBytes),
        ];

        $lost = $currentKey !== null ? $this->lostFeatures($currentKey, $target) : [];

        $notes = [];
        if ($target === PlanKey::Standard) {
            $notes[] = 'Tanıtım sayfaları public erişime kapatılır; içerik korunur.';
            $notes[] = 'Menuvilla ibaresi public menüde gösterilir.';
            $notes[] = 'Temanın varsayılan yazı tipi ve temel renkleri uygulanır.';
        }
        if ($newLimits['products'] !== null && $usage['products'] > $newLimits['products']) {
            $notes[] = 'Mevcut ürünler korunur; limit altına inmeden yeni ürün eklenemez.';
        }
        if ($newLimits['categories'] !== null && $usage['categories'] > $newLimits['categories']) {
            $notes[] = 'Mevcut kategoriler korunur; limit altına inmeden yeni kategori eklenemez.';
        }

        return [
            'target_plan' => $target->value,
            'target_plan_slug' => PlanCatalog::slugFor($target, $targetCycle),
            'effective_at' => $active?->ends_at?->toIso8601String(),
            'current_plan' => $currentKey?->value,
            'lost_features' => $lost,
            'new_limits' => $newLimits,
            'usage' => $usage,
            'over_quota' => [
                'products' => $newLimits['products'] !== null && $usage['products'] > $newLimits['products'],
                'categories' => $newLimits['categories'] !== null && $usage['categories'] > $newLimits['categories'],
                'pages' => $newLimits['pages'] !== null && $usage['pages'] > $newLimits['pages'],
                'storage_bytes' => $newLimits['storage_bytes'] !== null && $usage['storage_bytes'] > $newLimits['storage_bytes'],
            ],
            'public_notes' => $notes,
        ];
    }

    /**
     * @return list<string> feature keys present in current but absent in target.
     */
    public function lostFeatures(PlanKey $current, PlanKey $target): array
    {
        $lost = [];

        foreach (FeatureKey::cases() as $feature) {
            $before = PlanCatalog::featureValue($current, $feature);
            $after = PlanCatalog::featureValue($target, $feature);

            if ($this->isGranted($before) && ! $this->isGranted($after)) {
                $lost[] = $feature->value;
            }

            if (is_int($before) && is_int($after) && $after < $before) {
                $lost[] = $feature->value;
            }
        }

        return array_values(array_unique($lost));
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function audit(
        Tenant $tenant,
        string $event,
        string $actor,
        ?int $actorId = null,
        ?Subscription $subscription = null,
        ?string $fromPlan = null,
        ?string $toPlan = null,
        mixed $fromEndsAt = null,
        mixed $toEndsAt = null,
        ?int $priceKurus = null,
        string $source = 'simulated',
        ?string $reason = null,
        ?string $idempotencyKey = null,
        ?array $metadata = null,
    ): SubscriptionAudit {
        /** @var SubscriptionAudit $row */
        $row = SubscriptionAudit::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription?->getKey(),
            'event' => $event,
            'actor' => $actor,
            'actor_id' => $actorId,
            'from_plan_slug' => $fromPlan,
            'to_plan_slug' => $toPlan,
            'from_ends_at' => $fromEndsAt,
            'to_ends_at' => $toEndsAt,
            'price_kurus' => $priceKurus,
            'currency' => PlanCatalog::CURRENCY,
            'source' => $source,
            'reason' => $reason,
            'idempotency_key' => $idempotencyKey,
            'metadata' => $metadata,
        ]);

        return $row;
    }

    private function catalogLimit(PlanKey $key, FeatureKey $feature): ?int
    {
        $value = PlanCatalog::featureValue($key, $feature);

        if ($value === null) {
            return null;
        }

        return is_int($value) ? $value : 0;
    }

    /**
     * @param  int|bool|list<string>|null  $value
     */
    private function isGranted(int|bool|array|null $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return true;
        }

        if (is_array($value)) {
            return $value !== [];
        }

        return $value > 0;
    }
}
