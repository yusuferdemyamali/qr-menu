<?php

namespace App\Modules\PlatformAdmin\Http\Controllers;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\CancelScheduledChange;
use App\Modules\Subscriptions\Actions\RenewSubscription;
use App\Modules\Subscriptions\Actions\ReplaceSubscriptionImmediately;
use App\Modules\Subscriptions\Actions\ScheduleCancellation;
use App\Modules\Subscriptions\Events\SubscriptionChangedByAdmin;
use App\Modules\Subscriptions\Events\SubscriptionLegacyMigrated;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\SubscriptionCacheInvalidator;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform-admin subscription management (Faz 10.4 §17).
 *
 * Read + explicit mutations only: assign / change / extend / renew /
 * period-end cancel / pending cancel / legacy migrate. Every mutation
 * requires a reason, reuses the central lifecycle actions and the same
 * invariants, never touches is_active, and is audited with source=admin
 * (distinct from simulated customer purchases). No direct field editing.
 */
final class AdminSubscriptionController
{
    public function assign(Request $request): Response
    {
        $validated = $this->validateWithReason($request, [
            'tenant_id' => ['required', 'integer'],
            'plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $tenant = $this->findTenantOrFail((int) $validated['tenant_id']);

        try {
            $subscription = DB::transaction(function () use ($tenant, $validated): Subscription {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

                $service = app(SubscriptionService::class);

                if ($service->activeFor($locked) !== null) {
                    throw new LogicException(__('errors.subscription.already_active'));
                }

                $subscription = app(ActivateSubscription::class)->handle($locked, $validated['plan']);

                app(SubscriptionLifecycleService::class)->audit(
                    $locked, 'assigned_by_admin', 'admin', $this->adminId(),
                    $subscription, null, $validated['plan'], null, $subscription->ends_at, null, 'admin', $validated['reason'],
                );

                return $subscription;
            });
        } catch (LogicException $e) {
            return $this->fail($request, $tenant, $e->getMessage());
        }

        event(new SubscriptionChangedByAdmin($tenant, $subscription, 'admin', $this->adminId(), 'admin'));
        app(SubscriptionCacheInvalidator::class)->invalidate($tenant);

        return $this->ok($request, $tenant, __('notifications.subscription_assigned'));
    }

    public function change(Request $request): Response
    {
        $validated = $this->validateWithReason($request, [
            'tenant_id' => ['required', 'integer'],
            'plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'confirm_pending' => ['sometimes', 'boolean'],
        ]);

        $tenant = $this->findTenantOrFail((int) $validated['tenant_id']);
        $confirm = array_key_exists('confirm_pending', $validated) && (bool) $validated['confirm_pending'];

        try {
            // Pre-checks for UX messages; the action re-checks atomically
            // under the tenant lock, so races fail closed there.
            $service = app(SubscriptionService::class);
            $active = $service->activeFor($tenant);

            if ($active === null) {
                throw new LogicException(__('errors.subscription.no_active_assign_first'));
            }

            $currentSlug = (string) $active->plan->slug;

            if ($currentSlug === $validated['plan']) {
                throw new LogicException(__('errors.subscription.same_plan'));
            }

            $subscription = app(ReplaceSubscriptionImmediately::class)->handle(
                $tenant, $validated['plan'], 'admin', $this->adminId(), 'admin', $validated['reason'],
                $confirm, $confirm,
            );
        } catch (LogicException $e) {
            return $this->fail($request, $tenant, $e->getMessage());
        }

        event(new SubscriptionChangedByAdmin($tenant, $subscription, 'admin', $this->adminId(), 'admin'));

        return $this->ok($request, $tenant, __('notifications.subscription_changed'));
    }

    public function extend(Request $request): Response
    {
        $validated = $this->validateWithReason($request, [
            'tenant_id' => ['required', 'integer'],
            'ends_at' => ['required', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'confirm_pending' => ['sometimes', 'boolean'],
        ]);

        $tenant = $this->findTenantOrFail((int) $validated['tenant_id']);
        $confirmPending = array_key_exists('confirm_pending', $validated) && (bool) $validated['confirm_pending'];

        try {
            $subscription = DB::transaction(function () use ($tenant, $validated, $confirmPending): Subscription {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
                $service = app(SubscriptionService::class);
                $active = $service->activeFor($locked);

                if ($active === null || $active->ends_at === null) {
                    throw new LogicException(__('errors.subscription.no_active_to_extend'));
                }

                $target = Carbon::parse($validated['ends_at']);

                if ($target->lte($active->ends_at)) {
                    throw new LogicException(__('errors.subscription.ends_after_current'));
                }

                if ($target->gt(Carbon::now()->addYears(2))) {
                    throw new LogicException(__('errors.subscription.ends_max_two_years'));
                }

                // Owner renew ile aynı kural: bekleyen değişiklik sessizce
                // kaydırılmaz; açık onayla yeni bitişe taşınır.
                $lifecycle = app(SubscriptionLifecycleService::class);
                $pending = $lifecycle->pendingChange($locked);

                if ($pending !== null && ! $confirmPending) {
                    throw new LogicException(__('errors.subscription.pending_confirm_extend'));
                }

                $from = $active->ends_at;
                $active->update(['ends_at' => $target]);

                if ($pending !== null) {
                    $pending->update(['effective_at' => $target]);
                    $lifecycle->audit(
                        $locked, 'pending_change_moved_by_admin', 'admin', $this->adminId(),
                        $active, (string) $pending->getAttribute('target_plan_slug'), (string) $pending->getAttribute('target_plan_slug'),
                        $from, $target, null, 'admin', $validated['reason'],
                    );
                }

                app(SubscriptionLifecycleService::class)->audit(
                    $locked, 'extended_by_admin', 'admin', $this->adminId(),
                    $active, (string) $active->plan->slug, null, $from, $target, null, 'admin', $validated['reason'],
                );

                $active->refresh();

                return $active;
            });
        } catch (LogicException $e) {
            return $this->fail($request, $tenant, $e->getMessage());
        }

        event(new SubscriptionChangedByAdmin($tenant, $subscription, 'admin', $this->adminId(), 'admin'));
        app(SubscriptionCacheInvalidator::class)->invalidate($tenant);

        return $this->ok($request, $tenant, __('notifications.subscription_extended'));
    }

    public function renew(Request $request, RenewSubscription $renew): Response
    {
        $validated = $this->validateWithReason($request, [
            'tenant_id' => ['required', 'integer'],
            'cycle' => ['sometimes', 'nullable', 'string', Rule::in(['monthly', 'yearly'])],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'confirm_pending' => ['sometimes', 'boolean'],
        ]);

        $tenant = $this->findTenantOrFail((int) $validated['tenant_id']);
        $cycle = array_key_exists('cycle', $validated) && is_string($validated['cycle']) ? $validated['cycle'] : null;
        $confirmPending = array_key_exists('confirm_pending', $validated) && (bool) $validated['confirm_pending'];

        try {
            $subscription = $renew->handle(
                $tenant, $cycle, 'admin', $this->adminId(), 'admin', $validated['reason'],
                null, $confirmPending,
            );
        } catch (LogicException $e) {
            return $this->fail($request, $tenant, $e->getMessage());
        }

        event(new SubscriptionChangedByAdmin($tenant, $subscription, 'admin', $this->adminId(), 'admin'));

        return $this->ok($request, $tenant, __('notifications.subscription_renewed'));
    }

    public function scheduleCancel(Request $request, ScheduleCancellation $cancel): Response
    {
        $validated = $this->validateWithReason($request, [
            'tenant_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $tenant = $this->findTenantOrFail((int) $validated['tenant_id']);

        try {
            $subscription = $cancel->handle($tenant, 'admin', $this->adminId(), 'admin', $validated['reason']);
        } catch (LogicException $e) {
            return $this->fail($request, $tenant, $e->getMessage());
        }

        event(new SubscriptionChangedByAdmin($tenant, $subscription, 'admin', $this->adminId(), 'admin'));

        return $this->ok($request, $tenant, __('notifications.subscription_cancel_scheduled'));
    }

    public function cancelPending(Request $request, CancelScheduledChange $action): Response
    {
        $validated = $this->validateWithReason($request, [
            'tenant_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $tenant = $this->findTenantOrFail((int) $validated['tenant_id']);

        try {
            $action->handle($tenant, 'admin', $this->adminId(), 'admin', $validated['reason']);
        } catch (LogicException $e) {
            return $this->fail($request, $tenant, $e->getMessage());
        }

        event(new SubscriptionChangedByAdmin($tenant, null, 'admin', $this->adminId(), 'admin'));

        return $this->ok($request, $tenant, __('notifications.subscription_pending_cancelled'));
    }

    public function migrateLegacy(
        Request $request,
        LegacyAccess $legacy,
        ActivateSubscription $activate,
        SubscriptionLifecycleService $lifecycle,
    ): Response {
        $validated = $this->validateWithReason($request, [
            'tenant_id' => ['required', 'integer'],
            'plan' => ['required', 'string', Rule::in(PlanCatalog::slugs())],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $tenant = $this->findTenantOrFail((int) $validated['tenant_id']);

        if (! $legacy->isLegacy($tenant)) {
            return $this->fail($request, $tenant, __('notifications.subscription_not_legacy'));
        }

        try {
            $subscription = $activate->handle($tenant, $validated['plan']);
            $lifecycle->audit(
                $tenant, 'legacy_migrated', 'admin', $this->adminId(),
                $subscription, null, $validated['plan'], null, $subscription->ends_at, null, 'admin', $validated['reason'],
            );
        } catch (LogicException $e) {
            return $this->fail($request, $tenant, $e->getMessage());
        }

        event(new SubscriptionLegacyMigrated($tenant, $subscription, 'admin', $this->adminId(), 'admin'));

        return $this->ok($request, $tenant, __('notifications.subscription_legacy_migrated'));
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validateWithReason(Request $request, array $rules): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate($rules, [
            'tenant_id.required' => __('validation.admin.tenant_required'),
            'plan.in' => __('validation.admin.plan_invalid'),
            'reason.required' => __('validation.admin.reason_required'),
            'reason.min' => __('validation.admin.reason_min'),
            'ends_at.after' => __('validation.admin.ends_after'),
        ]);

        return $validated;
    }

    private function findTenantOrFail(int $id): Tenant
    {
        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->whereKey($id)->first();

        if ($tenant === null) {
            abort(404);
        }

        return $tenant;
    }

    private function adminId(): ?int
    {
        $user = Auth::guard('web')->user();
        $id = $user !== null ? $user->getKey() : null;

        return is_numeric($id) ? (int) $id : null;
    }

    private function ok(Request $request, Tenant $tenant, string $message): Response
    {
        if ($request->header('X-Inertia')) {
            return redirect()->to(TenantUrl::root('/admin/isletmeler/'.$tenant->getKey()), 303)->with('status', $message);
        }

        return response()->json(['message' => $message], 200);
    }

    private function fail(Request $request, Tenant $tenant, string $message): Response
    {
        if ($request->header('X-Inertia')) {
            return redirect()->to(TenantUrl::root('/admin/isletmeler/'.$tenant->getKey()), 303)->withErrors(['subscription' => $message]);
        }

        return response()->json(['message' => $message], 422);
    }
}
