<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use InvalidArgumentException;

/**
 * Read-only entitlement checks (Faz 10.1: no enforcement, only reading;
 * Faz 10.2: QuotaService counts against these limits).
 *
 * The catalog is the single source: an active subscription resolves to its
 * package, and limits/flags come from PlanCatalog — never from client input.
 * No active (or an expired) subscription means no entitlement: allows() is
 * false, limit() is 0 (never null — null means unlimited and is only
 * returned for an entitled unlimited key), allowedThemes() is [].
 * Unknown keys are denied, never granted.
 *
 * Legacy exception: a grandfathered tenant (LegacyAccess: no active
 * subscription, created at/before the cutoff) reads as fully entitled —
 * allows() true, limit() null, all themes. Signatures are frozen for
 * Faz 10.2 consumers; the legacy branch lives inside these methods.
 */
final class EntitlementService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly LegacyAccess $legacy,
    ) {}

    public function allows(Tenant $tenant, FeatureKey|string $key): bool
    {
        $feature = $key instanceof FeatureKey ? $key : FeatureKey::tryFrom($key);

        if ($feature === null) {
            return false;
        }

        if ($this->legacy->isLegacy($tenant)) {
            return true;
        }

        $plan = $this->subscriptions->planKey($tenant);

        if ($plan === null) {
            return false;
        }

        $value = PlanCatalog::featureValue($plan, $feature);

        if ($feature === FeatureKey::AllowedThemes) {
            return is_array($value) && $value !== [];
        }

        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return true;
        }

        return is_int($value) && $value > 0;
    }

    /**
     * Limit for a limit key: null = unlimited (entitled), 0 = none.
     *
     * @throws InvalidArgumentException for non-limit keys
     */
    public function limit(Tenant $tenant, FeatureKey $key): ?int
    {
        if (! in_array($key, FeatureKey::limits(), true)) {
            throw new InvalidArgumentException("Feature [{$key->value}] is not a limit.");
        }

        if ($this->legacy->isLegacy($tenant)) {
            return null;
        }

        $plan = $this->subscriptions->planKey($tenant);

        if ($plan === null) {
            return 0;
        }

        $value = PlanCatalog::featureValue($plan, $key);

        if ($value === null) {
            return null;
        }

        return is_int($value) ? $value : 0;
    }

    /**
     * @return list<string>
     */
    public function allowedThemes(Tenant $tenant): array
    {
        if ($this->legacy->isLegacy($tenant)) {
            return ThemeRegistry::themeKeys();
        }

        $plan = $this->subscriptions->planKey($tenant);

        if ($plan === null) {
            return [];
        }

        $value = PlanCatalog::featureValue($plan, FeatureKey::AllowedThemes);

        return is_array($value) ? $value : [];
    }
}
