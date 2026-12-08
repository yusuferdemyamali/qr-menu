<?php

namespace App\Modules\Subscriptions\Http\Controllers;

use App\Modules\Subscriptions\Contracts\SubscriptionActivator;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Themes\ThemeSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;

/**
 * Owner subscription panel backend (Faz 10.1, JSON only — no screens yet).
 *
 * The tenant always comes from the server-side host context; any
 * client-sent tenant_id is never read. When SUBSCRIPTION_ACTIVATION_MODE
 * is "disabled" (the default) the activation endpoint answers 404 — the
 * mode gate lives here, not just in a hidden button.
 */
class SubscriptionController
{
    public function show(
        Request $request,
        SubscriptionService $subscriptions,
        QuotaService $quotas,
        EntitlementService $entitlements,
        LegacyAccess $legacy,
    ): JsonResponse|InertiaResponse {
        $tenant = TenantContext::require();
        $mode = (string) config('subscription.activation_mode', 'disabled');

        $subscription = $subscriptions->activeFor($tenant);

        // The embedded dashboard component and all JSON tests consume this
        // shape; the Inertia page below is additive and must not change it.
        if ($request->expectsJson()) {
            return response()->json([
                'activation_mode' => $mode,
                'simulated' => $mode === 'simulated',
                'active' => $subscription !== null,
                'subscription' => $subscription !== null ? self::payload($tenant, $subscriptions, $subscription) : null,
                'plans' => PlanCatalog::publicList(),
            ]);
        }

        $user = Auth::guard('web')->user();
        abort_if($user === null, 403);

        return Inertia::render('subscription/index', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'activation_mode' => $mode,
            'simulated' => $mode === 'simulated',
            'active' => $subscription !== null,
            'legacy' => $legacy->isLegacy($tenant),
            'subscription' => $subscription !== null
                ? self::overviewPayload($subscription, $subscriptions->remainingDays($tenant))
                : null,
            'last_subscription' => $subscription === null
                ? self::historyPayload($subscriptions->latestMain($tenant))
                : null,
            'plans' => PlanCatalog::publicList(),
            'quotas' => [
                'products' => self::quotaSlice($quotas, $tenant, ResourceKey::Products),
                'categories' => self::quotaSlice($quotas, $tenant, ResourceKey::Categories),
                'pages' => self::quotaSlice($quotas, $tenant, ResourceKey::Pages),
            ],
            'pagesEnabled' => $entitlements->allows($tenant, FeatureKey::PagesEnabled),
            'entitlements' => [
                'allowedThemes' => $entitlements->allowedThemes($tenant),
                'customFonts' => $entitlements->allows($tenant, FeatureKey::CustomFonts),
                'advancedColors' => $entitlements->allows($tenant, FeatureKey::AdvancedColors),
                'removeBranding' => $entitlements->allows($tenant, FeatureKey::RemoveBranding),
                'customThemeBuilder' => $entitlements->allows($tenant, FeatureKey::CustomThemeBuilder),
                'currentBranding' => ThemeSettings::brandingVisible($tenant, $entitlements),
            ],
            // StorageSlice shape ({usedBytes, limitBytes}) per
            // resources/js/types/subscription.ts — NOT the settings page's
            // legacy {usedBytes, limit, ...} shape.
            'storage' => [
                'usedBytes' => $quotas->usage($tenant, ResourceKey::StorageBytes),
                'limitBytes' => $quotas->limit($tenant, ResourceKey::StorageBytes),
            ],
        ]);
    }

    public function activate(Request $request, SubscriptionActivator $activator): JsonResponse
    {
        if ((string) config('subscription.activation_mode', 'disabled') !== 'simulated') {
            abort(404);
        }

        $validated = $request->validate(
            ['plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())]],
            [
                'plan.required' => 'Paket seçimi zorunludur.',
                'plan.in' => 'Geçersiz paket.',
            ]
        );

        $planSlug = $validated['plan'];

        if (! is_string($planSlug) || ! PlanCatalog::isValidSlug($planSlug)) {
            abort(422, 'Geçersiz paket.');
        }

        $tenant = TenantContext::require();

        try {
            $subscription = $activator->activate($tenant, $planSlug);
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['plan' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'subscription' => self::payload($tenant, app(SubscriptionService::class), $subscription),
        ], 201);
    }

    /**
     * Active-subscription payload for the overview page: the status payload
     * plus the ACCEPTED price for the subscription's own slug (integer
     * kuruş, never float). Sourced from the subscription's plan_slug, not
     * from any billing toggle — the compare section's toggle prices are
     * catalog display only and must never be confused with this figure.
     *
     * @return array{plan: string|null, plan_slug: string, cycle: string|null, starts_at: string|null, ends_at: string|null, remaining_days: int|null, price_kurus: int|null, price_tl: string|null}
     */
    private static function overviewPayload(Subscription $subscription, ?int $remainingDays): array
    {
        $base = self::payloadParts($subscription, $remainingDays);
        $key = PlanCatalog::planKeyFor($base['plan_slug']);
        $cycle = PlanCatalog::cycleFor($base['plan_slug']);

        return $base + [
            'price_kurus' => $key !== null && $cycle !== null ? PlanCatalog::priceKurus($key, $cycle) : null,
            'price_tl' => $key !== null && $cycle !== null ? PlanCatalog::priceTl($key, $cycle) : null,
        ];
    }

    /**
     * Expired/past subscription history (Faz 10.3 "süresi dolmuş" state):
     * package identity and period only — no remaining days, no price, no
     * renewal affordance (renewal lives in Faz 10.4).
     *
     * @return array{plan: string|null, plan_slug: string, cycle: string|null, starts_at: string|null, ends_at: string|null}|null
     */
    private static function historyPayload(?Subscription $subscription): ?array
    {
        if ($subscription === null) {
            return null;
        }

        $slug = (string) $subscription->plan->slug;
        $planKey = PlanCatalog::planKeyFor($slug);

        if ($planKey === null) {
            return null;
        }

        return [
            'plan' => $planKey->value,
            'plan_slug' => $slug,
            'cycle' => PlanCatalog::cycleFor($slug)?->value,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
        ];
    }

    /**
     * Single quota slice entry, mirroring MenuController/PageController:
     * one count query per resource, limit math in PHP.
     *
     * @return array{used: int, limit: int|null, remaining: int|null, unlimited: bool, canCreate: bool}
     */
    private static function quotaSlice(QuotaService $quotas, Tenant $tenant, ResourceKey $resource): array
    {
        $used = $quotas->usage($tenant, $resource);
        $limit = $quotas->limit($tenant, $resource);

        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => $limit === null ? null : max(0, $limit - $used),
            'unlimited' => $limit === null,
            'canCreate' => $limit === null || $used + 1 <= $limit,
        ];
    }

    /**
     * @return array{plan: string|null, plan_slug: string, cycle: string|null, starts_at: string|null, ends_at: string|null, remaining_days: int|null}
     */
    private static function payload(Tenant $tenant, SubscriptionService $subscriptions, Subscription $subscription): array
    {
        return self::payloadParts($subscription, $subscriptions->remainingDays($tenant));
    }

    /**
     * @return array{plan: string|null, plan_slug: string, cycle: string|null, starts_at: string|null, ends_at: string|null, remaining_days: int|null}
     */
    private static function payloadParts(Subscription $subscription, ?int $remainingDays): array
    {
        $slug = (string) $subscription->plan->slug;

        return [
            'plan' => PlanCatalog::planKeyFor($slug)?->value,
            'plan_slug' => $slug,
            'cycle' => PlanCatalog::cycleFor($slug)?->value,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            'remaining_days' => $remainingDays,
        ];
    }
}
