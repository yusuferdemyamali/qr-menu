<?php

namespace App\Modules\Subscriptions\Http\Controllers;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\CancelScheduledChange;
use App\Modules\Subscriptions\Actions\ChangeBillingCycle;
use App\Modules\Subscriptions\Actions\RenewSubscription;
use App\Modules\Subscriptions\Actions\RevokeCancellation;
use App\Modules\Subscriptions\Actions\ScheduleCancellation;
use App\Modules\Subscriptions\Actions\ScheduleDowngrade;
use App\Modules\Subscriptions\Actions\UpgradeSubscription;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Events\SubscriptionActivated;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Themes\ThemeSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        SubscriptionLifecycleService $lifecycle,
    ): JsonResponse|InertiaResponse {
        $tenant = TenantContext::require();
        $mode = (string) config('subscription.activation_mode', 'disabled');

        $subscription = $subscriptions->activeFor($tenant);

        // The embedded dashboard component and all JSON tests consume this
        // shape; the Inertia page below is additive and must not change it.
        // Lifecycle state is additive top-level keys only (Faz 10.4).
        if ($request->expectsJson()) {
            return response()->json([
                'activation_mode' => $mode,
                'simulated' => $mode === 'simulated',
                'active' => $subscription !== null,
                'subscription' => $subscription !== null ? self::payload($tenant, $subscriptions, $subscription) : null,
                'plans' => PlanCatalog::publicList(),
                'status' => $subscriptions->status($tenant, $legacy),
                'cancellation_scheduled' => $subscriptions->isCancellationScheduled($tenant),
                'pending_change' => self::pendingPayload($lifecycle->pendingChange($tenant)),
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
            'status' => $subscriptions->status($tenant, $legacy),
            'cancellation_scheduled' => $subscriptions->isCancellationScheduled($tenant),
            'pending_change' => self::pendingPayload($lifecycle->pendingChange($tenant)),
        ]);
    }

    /**
     * Server-computed upgrade/downgrade preview (Faz 10.4 §6-7). No mutation.
     */
    public function preview(
        Request $request,
        SubscriptionService $subscriptions,
        SubscriptionLifecycleService $lifecycle,
    ): JsonResponse {
        $validated = $request->validate(
            [
                'type' => ['required', 'string', Rule::in(['upgrade', 'downgrade', 'cycle'])],
                'plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())],
            ],
            [
                'type.required' => __('validation.subscription.preview_type_required'),
                'type.in' => __('validation.subscription.preview_type_in'),
                'plan.required' => __('validation.subscription.plan_required'),
                'plan.in' => __('validation.subscription.plan_invalid'),
            ]
        );

        $tenant = TenantContext::require();
        $planSlug = $validated['plan'];

        $key = PlanCatalog::planKeyFor($planSlug);
        $cycle = PlanCatalog::cycleFor($planSlug);

        if ($key === null || $cycle === null) {
            abort(422, __('errors.subscription.invalid_plan'));
        }

        $active = $subscriptions->activeFor($tenant);

        if ($validated['type'] === 'upgrade') {
            if ($active === null) {
                return response()->json(['message' => __('errors.subscription.no_active_subscription')], 422);
            }

            $currentSlug = (string) $active->plan->slug;

            return response()->json([
                'type' => 'upgrade',
                'current_plan_slug' => $currentSlug,
                'target_plan_slug' => $planSlug,
                'price_kurus' => PlanCatalog::priceKurus($key, $cycle),
                'price_tl' => PlanCatalog::priceTl($key, $cycle),
                'immediate' => true,
                'remaining_not_carried' => true,
                'no_real_charge' => true,
                'current_ends_at' => $active->ends_at?->toIso8601String(),
            ]);
        }

        return response()->json([
            'type' => $validated['type'],
            'preview' => $lifecycle->previewDowngrade($tenant, $key, $cycle),
            'no_real_charge' => true,
        ]);
    }

    public function upgrade(Request $request, UpgradeSubscription $action): JsonResponse
    {
        $validated = $request->validate(
            ['plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())]],
            [
                'plan.required' => __('validation.subscription.plan_required'),
                'plan.in' => __('validation.subscription.plan_invalid'),
            ]
        );

        $tenant = TenantContext::require();

        try {
            $subscription = $action->handle($tenant, $validated['plan'], 'owner', self::ownerId(), 'simulated');
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['plan' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'subscription' => self::payload($tenant, app(SubscriptionService::class), $subscription),
        ], 201);
    }

    public function scheduleDowngrade(Request $request, ScheduleDowngrade $action): JsonResponse
    {
        $validated = $request->validate(
            [
                'plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())],
                'confirm_replace' => ['sometimes', 'boolean'],
                'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ],
            [
                'plan.required' => __('validation.subscription.plan_required'),
                'plan.in' => __('validation.subscription.plan_invalid'),
            ]
        );

        $tenant = TenantContext::require();

        try {
            $row = $action->handle(
                $tenant,
                $validated['plan'],
                'owner',
                self::ownerId(),
                'simulated',
                $validated['reason'] ?? null,
                (bool) ($validated['confirm_replace'] ?? false),
            );
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['plan' => [$e->getMessage()]]], 422);
        }

        return response()->json(['pending_change' => self::pendingPayload($row)], 201);
    }

    public function changeCycle(Request $request, ChangeBillingCycle $action): JsonResponse
    {
        $validated = $request->validate(
            [
                'plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())],
                'confirm_replace' => ['sometimes', 'boolean'],
                'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ],
            [
                'plan.required' => __('validation.subscription.plan_required'),
                'plan.in' => __('validation.subscription.plan_invalid'),
            ]
        );

        $tenant = TenantContext::require();

        try {
            $row = $action->handle(
                $tenant,
                $validated['plan'],
                'owner',
                self::ownerId(),
                'simulated',
                $validated['reason'] ?? null,
                (bool) ($validated['confirm_replace'] ?? false),
            );
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['plan' => [$e->getMessage()]]], 422);
        }

        return response()->json(['pending_change' => self::pendingPayload($row)], 201);
    }

    public function renew(Request $request, RenewSubscription $action): JsonResponse
    {
        $validated = $request->validate(
            [
                'cycle' => ['sometimes', 'nullable', 'string', Rule::in(['monthly', 'yearly'])],
                'confirm_pending' => ['sometimes', 'boolean'],
                'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:64'],
            ]
        );

        $tenant = TenantContext::require();
        $headerKey = $request->header('X-Idempotency-Key');
        $bodyKey = array_key_exists('idempotency_key', $validated) && is_string($validated['idempotency_key']) ? $validated['idempotency_key'] : null;
        $key = is_string($headerKey) && $headerKey !== '' ? $headerKey : $bodyKey;
        $cycleInput = array_key_exists('cycle', $validated) && is_string($validated['cycle']) ? $validated['cycle'] : null;
        $confirmPending = array_key_exists('confirm_pending', $validated) ? (bool) $validated['confirm_pending'] : false;

        try {
            $subscription = $action->handle(
                $tenant,
                $cycleInput,
                'owner',
                self::ownerId(),
                'simulated',
                null,
                $key,
                $confirmPending,
            );
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['cycle' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'subscription' => self::payload($tenant, app(SubscriptionService::class), $subscription),
        ], 200);
    }

    public function scheduleCancel(Request $request, ScheduleCancellation $action): JsonResponse
    {
        $validated = $request->validate(
            [
                'confirm_drop_pending' => ['sometimes', 'boolean'],
                'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ]
        );

        $tenant = TenantContext::require();

        try {
            $subscription = $action->handle(
                $tenant,
                'owner',
                self::ownerId(),
                'simulated',
                $validated['reason'] ?? null,
                (bool) ($validated['confirm_drop_pending'] ?? false),
            );
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['cancel' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'subscription' => self::payload($tenant, app(SubscriptionService::class), $subscription),
        ], 200);
    }

    public function revokeCancel(Request $request, RevokeCancellation $action): JsonResponse
    {
        $tenant = TenantContext::require();

        try {
            $subscription = $action->handle($tenant, 'owner', self::ownerId(), 'simulated');
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['cancel' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'subscription' => self::payload($tenant, app(SubscriptionService::class), $subscription),
        ], 200);
    }

    public function cancelPending(Request $request, CancelScheduledChange $action): JsonResponse
    {
        $tenant = TenantContext::require();

        try {
            $row = $action->handle($tenant, 'owner', self::ownerId(), 'simulated');
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['pending' => [$e->getMessage()]]], 422);
        }

        return response()->json(['pending_change' => self::pendingPayload($row)], 200);
    }

    public function activate(Request $request): JsonResponse
    {
        if ((string) config('subscription.activation_mode', 'disabled') !== 'simulated') {
            abort(404);
        }

        $validated = $request->validate(
            ['plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())]],
            [
                'plan.required' => __('validation.subscription.plan_required'),
                'plan.in' => __('validation.subscription.plan_invalid'),
            ]
        );

        $planSlug = $validated['plan'];

        if (! is_string($planSlug) || ! PlanCatalog::isValidSlug($planSlug)) {
            abort(422, __('errors.subscription.invalid_plan'));
        }

        $tenant = TenantContext::require();

        try {
            // Single outer transaction (the action nests via savepoint):
            // no crash window with a subscription row but no audit trail.
            $subscription = DB::transaction(function () use ($tenant, $planSlug): Subscription {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

                $created = app(ActivateSubscription::class)->handle($locked, $planSlug);

                $key = PlanCatalog::planKeyFor($planSlug);
                $cycle = PlanCatalog::cycleFor($planSlug);

                app(SubscriptionLifecycleService::class)->audit(
                    $locked, 'activated', 'owner', self::ownerId(),
                    $created, null, $planSlug, null, $created->ends_at,
                    $key !== null && $cycle !== null ? PlanCatalog::priceKurus($key, $cycle) : null,
                    'simulated', null,
                );

                return $created;
            });
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['plan' => [$e->getMessage()]]], 422);
        }

        // Post-commit dispatch: the activation itself already committed above.
        app(SubscriptionCacheInvalidator::class)->invalidate($tenant);
        event(new SubscriptionActivated($tenant, $subscription, 'owner', self::ownerId(), 'simulated'));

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
     * @return array{kind: string, target_plan_slug: string, effective_at: string|null, status: string, price_kurus: int}|null
     */
    private static function pendingPayload(mixed $row): ?array
    {
        if (! $row instanceof SubscriptionScheduledChange) {
            return null;
        }

        $effectiveAt = $row->getAttribute('effective_at');
        $priceKurus = $row->getAttribute('price_kurus');

        return [
            'kind' => (string) $row->getAttribute('kind'),
            'target_plan_slug' => (string) $row->getAttribute('target_plan_slug'),
            'effective_at' => ($effectiveAt instanceof Carbon ? $effectiveAt->toIso8601String() : ($effectiveAt instanceof \DateTimeInterface ? $effectiveAt->format(\DateTimeInterface::ATOM) : null)),
            'status' => (string) $row->getAttribute('status'),
            'price_kurus' => is_numeric($priceKurus) ? (int) $priceKurus : 0,
        ];
    }

    private static function ownerId(): ?int
    {
        $id = Auth::guard('web')->id();

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @return array{plan: string|null, plan_slug: string, cycle: string|null, starts_at: string|null, ends_at: string|null, remaining_days: int|null}
     */
    private static function payload(Tenant $tenant, SubscriptionService $subscriptions, Subscription $subscription): array
    {
        return self::payloadParts($subscription, $subscriptions->remainingDays($tenant));
    }

    /**
     * @return array{plan: string|null, plan_slug: string, cycle: string|null, starts_at: string|null, ends_at: string|null, remaining_days: int|null, canceled_at: string|null}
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
            'canceled_at' => $subscription->canceled_at?->toIso8601String(),
        ];
    }
}
