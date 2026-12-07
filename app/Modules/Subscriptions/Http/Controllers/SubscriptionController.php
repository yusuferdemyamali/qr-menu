<?php

namespace App\Modules\Subscriptions\Http\Controllers;

use App\Modules\Subscriptions\Contracts\SubscriptionActivator;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
    public function show(SubscriptionService $subscriptions): JsonResponse
    {
        $tenant = TenantContext::require();
        $mode = (string) config('subscription.activation_mode', 'disabled');

        $subscription = $subscriptions->activeFor($tenant);

        return response()->json([
            'activation_mode' => $mode,
            'simulated' => $mode === 'simulated',
            'active' => $subscription !== null,
            'subscription' => $subscription !== null ? self::payload($tenant, $subscriptions, $subscription) : null,
            'plans' => PlanCatalog::publicList(),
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
     * @return array{plan: string|null, plan_slug: string, cycle: string|null, starts_at: string|null, ends_at: string|null, remaining_days: int|null}
     */
    private static function payload(Tenant $tenant, SubscriptionService $subscriptions, Subscription $subscription): array
    {
        $slug = (string) $subscription->plan->slug;

        return [
            'plan' => PlanCatalog::planKeyFor($slug)?->value,
            'plan_slug' => $slug,
            'cycle' => PlanCatalog::cycleFor($slug)?->value,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            'remaining_days' => $subscriptions->remainingDays($tenant),
        ];
    }
}
