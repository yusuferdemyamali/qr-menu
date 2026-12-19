<?php

namespace App\Modules\PlatformAdmin\Http\Controllers;

use App\Modules\Subscriptions\Models\SubscriptionAudit;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Laravelcm\Subscriptions\Models\Plan;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform-admin business list/detail/status (root domain only).
 *
 * Read-only except for the explicit is_active toggle: no content CRUD,
 * no impersonation, no owner-panel access. Every action runs behind
 * RequiresPlatformAdmin, so no business data reaches an unauthorized
 * caller — unknown numeric IDs 404 only for authenticated admins.
 */
class AdminBusinessController
{
    public function index(
        Request $request,
        SubscriptionService $subscriptions,
        LegacyAccess $legacy,
    ): InertiaResponse {
        $user = Auth::guard('web')->user();

        $tenants = Tenant::query()->orderBy('id')->get();

        $summaries = $this->subscriptionSummaries($tenants, $subscriptions, $legacy);

        $planFilter = (string) $request->query('plan', '');
        $statusFilter = (string) $request->query('status', '');
        $cycleFilter = (string) $request->query('cycle', '');
        $legacyFilter = (string) $request->query('legacy', '');

        $businesses = $tenants
            ->map(fn (Tenant $tenant): array => [
                'id' => $tenant->getKey(),
                'name' => $tenant->getAttribute('name'),
                'slug' => $tenant->getAttribute('slug'),
                'created_at' => $tenant->created_at instanceof \DateTimeInterface ? $tenant->created_at->toISOString() : null,
                'is_active' => (bool) $tenant->getAttribute('is_active'),
                'subscription' => $summaries[$tenant->getKey()] ?? [
                    'plan' => null, 'plan_slug' => null, 'cycle' => null,
                    'status' => 'no_subscription', 'ends_at' => null,
                    'legacy' => false, 'pending' => null,
                ],
            ]);

        if ($planFilter !== '') {
            $businesses = $businesses->filter(
                fn (array $b): bool => $planFilter === 'none' ? $b['subscription']['plan'] === null : $b['subscription']['plan'] === $planFilter
            );
        }

        if ($statusFilter !== '') {
            $businesses = $businesses->filter(
                fn (array $b): bool => $b['subscription']['status'] === $statusFilter
            );
        }

        if ($cycleFilter !== '') {
            $businesses = $businesses->filter(
                fn (array $b): bool => $b['subscription']['cycle'] === $cycleFilter
            );
        }

        if ($legacyFilter !== '') {
            $businesses = $businesses->filter(
                fn (array $b): bool => $legacyFilter === '1' ? (bool) $b['subscription']['legacy'] : ! (bool) $b['subscription']['legacy']
            );
        }

        $businessList = $businesses->values()->all();

        return Inertia::render('admin/businesses/index', [
            'admin' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'businesses' => $businessList,
            'filters' => [
                'plan' => $planFilter,
                'status' => $statusFilter,
                'cycle' => $cycleFilter,
                'legacy' => $legacyFilter,
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function show(
        Request $request,
        SubscriptionService $subscriptions,
        LegacyAccess $legacy,
    ): InertiaResponse {
        $user = Auth::guard('web')->user();
        $tenant = $this->findTenantOrFail($request);

        $active = $subscriptions->activeFor($tenant);
        $latest = $subscriptions->latestMain($tenant);
        $pending = SubscriptionScheduledChange::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
            ->latest('id')
            ->first();

        $auditRows = SubscriptionAudit::query()
            ->where('tenant_id', $tenant->getKey())
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $history = [];

        foreach ($auditRows as $auditRow) {
            $createdAt = $auditRow->getAttribute('created_at');
            $history[] = [
                'event' => (string) $auditRow->getAttribute('event'),
                'actor' => (string) $auditRow->getAttribute('actor'),
                'from_plan' => $auditRow->getAttribute('from_plan_slug'),
                'to_plan' => $auditRow->getAttribute('to_plan_slug'),
                'created_at' => $createdAt instanceof Carbon ? $createdAt->toISOString() : null,
                'reason' => $auditRow->getAttribute('reason'),
            ];
        }

        $createdAttr = $tenant->getAttribute('created_at');
        $activeStarts = $active?->getAttribute('starts_at');
        $activeEnds = $active?->getAttribute('ends_at');
        $activeCanceled = $active?->getAttribute('canceled_at');
        $pendingEffective = $pending?->getAttribute('effective_at');

        return Inertia::render('admin/businesses/show', [
            'admin' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'business' => [
                'id' => $tenant->getKey(),
                'name' => $tenant->getAttribute('name'),
                'slug' => $tenant->getAttribute('slug'),
                'description' => $tenant->getAttribute('description'),
                'created_at' => $createdAttr instanceof Carbon ? $createdAttr->toISOString() : null,
                'is_active' => (bool) $tenant->getAttribute('is_active'),
                'public_url' => TenantUrl::to($tenant, '/'),
            ],
            'subscription' => [
                'status' => $subscriptions->status($tenant, $legacy),
                'legacy' => $legacy->isLegacy($tenant),
                'plan_slug' => $active !== null ? (string) $active->plan->slug : null,
                'plan' => $active !== null ? PlanCatalog::planKeyFor((string) $active->plan->slug)?->value : null,
                'cycle' => $active !== null ? PlanCatalog::cycleFor((string) $active->plan->slug)?->value : null,
                'starts_at' => ($activeStarts instanceof Carbon ? $activeStarts->toISOString() : ($activeStarts instanceof \DateTimeInterface ? $activeStarts->format(\DateTimeInterface::ATOM) : null)),
                'ends_at' => ($activeEnds instanceof Carbon ? $activeEnds->toISOString() : ($activeEnds instanceof \DateTimeInterface ? $activeEnds->format(\DateTimeInterface::ATOM) : null)),
                'canceled_at' => ($activeCanceled instanceof Carbon ? $activeCanceled->toISOString() : ($activeCanceled instanceof \DateTimeInterface ? $activeCanceled->format(\DateTimeInterface::ATOM) : null)),
                'last_plan_slug' => $latest !== null ? (string) $latest->plan->slug : null,
                'pending' => $pending !== null ? [
                    'kind' => (string) $pending->getAttribute('kind'),
                    'target_plan_slug' => (string) $pending->getAttribute('target_plan_slug'),
                    'effective_at' => ($pendingEffective instanceof Carbon ? $pendingEffective->toISOString() : ($pendingEffective instanceof \DateTimeInterface ? $pendingEffective->format(\DateTimeInterface::ATOM) : null)),
                ] : null,
            ],
            'subscription_history' => $history,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function updateStatus(Request $request): Response
    {
        // NOTE: {tenant} is read from the route explicitly because the
        // {slug} domain placeholder pattern is not used here; the route
        // uses whereNumber so non-numeric IDs 404 before this runs.
        // Unknown numeric IDs 404 only for authenticated admins (the
        // RequiresPlatformAdmin middleware already ran).
        $routeId = $request->route('tenant');

        if (! is_numeric($routeId)) {
            abort(404);
        }

        $tenantId = (int) $routeId;

        // Strict allowlist: ONLY an explicit boolean is_active is accepted.
        // Anything else (name/slug/role/tenant_id/...) is rejected with 422
        // and never applied. is_active itself must be present and boolean.
        /** @var array<string, mixed> $input */
        $input = $request->all();
        $extra = array_diff(array_keys($input), ['is_active']);

        if ($extra !== []) {
            $this->reject($request, __('validation.admin.only_change'));
        }

        $validator = Validator::make($input, [
            'is_active' => ['required', 'boolean'],
        ], [
            'is_active.required' => __('validation.admin.status_required'),
            'is_active.boolean' => __('validation.admin.status_boolean'),
        ]);

        if ($validator->fails()) {
            $this->reject($request, (string) $validator->errors()->first('is_active'));
        }

        /** @var array{is_active: bool} $validated */
        $validated = $validator->validated();

        $tenant = DB::transaction(function () use ($tenantId, $validated): Tenant {
            /** @var Tenant|null $fresh */
            $fresh = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();

            if ($fresh === null) {
                abort(404);
            }

            // ONLY is_active is ever written (timestamps update normally);
            // every other attribute stays untouched by construction.
            $fresh->setAttribute('is_active', (bool) $validated['is_active']);
            $fresh->save();

            return $fresh;
        });

        $message = $tenant->getAttribute('is_active')
            ? __('notifications.business_activated')
            : __('notifications.business_deactivated');

        // Fixed same-root detail target with 303 (never trust Referer).
        return redirect()->to(TenantUrl::root('/admin/isletmeler/'.$tenant->getKey()), 303)
            ->with('status', $message);
    }

    private function findTenantOrFail(Request $request): Tenant
    {
        $routeId = $request->route('tenant');

        if (! is_numeric($routeId)) {
            abort(404);
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->whereKey((int) $routeId)->first();

        if ($tenant === null) {
            abort(404);
        }

        return $tenant;
    }

    /**
     * Batched subscription summaries (no N+1): one latest-main query +
     * one pending query for the whole list.
     *
     * @param  Collection<int, Tenant>  $tenants
     * @return array<int, array{plan: string|null, plan_slug: string|null, cycle: string|null, status: string, ends_at: string|null, legacy: bool, pending: array<string, string|null>|null}>
     */
    private function subscriptionSummaries(
        Collection $tenants,
        SubscriptionService $subscriptions,
        LegacyAccess $legacy,
    ): array {
        $ids = $tenants->map(fn (Tenant $t): int => (int) $t->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $subscriberType = (new Tenant)->getMorphClass();
        $table = (string) config('laravel-subscriptions.tables.subscriptions', 'subscriptions');

        $rows = DB::table($table)
            ->where('subscriber_type', $subscriberType)
            ->whereIn('subscriber_id', $ids)
            ->where('slug', SubscriptionService::MAIN_SLUG)
            ->orderByDesc('id')
            ->get();

        $latestByTenant = [];

        foreach ($rows as $row) {
            $tid = (int) $row->subscriber_id;

            if (! isset($latestByTenant[$tid])) {
                $latestByTenant[$tid] = $row;
            }
        }

        $plans = Plan::query()
            ->whereIn('id', collect($latestByTenant)->map(fn (object $r): mixed => $r->plan_id)->unique()->values()->all())
            ->get(['id', 'slug'])
            ->keyBy('id');

        $pendings = SubscriptionScheduledChange::query()
            ->whereIn('tenant_id', $ids)
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
            ->orderByDesc('id')
            ->get()
            ->keyBy('tenant_id');

        $now = now();
        $out = [];

        foreach ($tenants as $tenant) {
            /** @var Tenant $tenant */
            $tid = (int) $tenant->getKey();
            $row = $latestByTenant[$tid] ?? null;
            $planSlug = $row !== null && isset($plans[$row->plan_id]) ? (string) $plans[$row->plan_id]->slug : null;

            $endsRaw = $row !== null ? $row->ends_at : null;
            $canceledRaw = $row !== null ? $row->canceled_at : null;
            $startsRaw = $row !== null ? $row->starts_at : null;

            $valid = $row !== null
                && ($startsRaw === null || $now->gte($startsRaw))
                && ($endsRaw === null || $now->lt($endsRaw));

            // Package active() also gates trials; ends check mirrors it.
            // A tenant never returns to legacy once it has history (Faz 10.4
            // §18): legacy needs no active row AND no history row. Batch
            // facts only — no per-tenant queries here.
            $active = $valid && $planSlug !== null;
            $hasHistory = $row !== null;
            $status = 'no_subscription';
            $isLegacy = $legacy->isLegacyBatch($tenant, $active, $hasHistory);

            if ($active) {
                $status = $canceledRaw !== null ? 'cancellation_scheduled' : 'active';
            } elseif (! $isLegacy) {
                $status = $hasHistory ? 'expired' : 'no_subscription';
            } else {
                $status = 'legacy';
            }

            $pendingRow = $pendings[$tid] ?? null;
            $pendingKind = $pendingRow !== null ? (string) $pendingRow->getAttribute('kind') : null;
            $pendingTarget = $pendingRow !== null ? (string) $pendingRow->getAttribute('target_plan_slug') : null;
            $pendingEffective = $pendingRow !== null ? $pendingRow->getAttribute('effective_at') : null;

            $endsRaw = $row !== null ? $row->ends_at : null;
            $canceledRaw = $row !== null ? $row->canceled_at : null;

            $out[$tid] = [
                'plan' => $planSlug !== null && $active ? PlanCatalog::planKeyFor($planSlug)?->value : null,
                'plan_slug' => $active ? $planSlug : null,
                'cycle' => $active ? PlanCatalog::cycleFor((string) $planSlug)?->value : null,
                'status' => $status,
                'ends_at' => $active && ! empty($endsRaw) ? Carbon::parse((string) $endsRaw)->toISOString() : null,
                'legacy' => $isLegacy,
                'pending' => $pendingRow !== null ? [
                    'kind' => $pendingKind,
                    'target_plan_slug' => $pendingTarget,
                    'effective_at' => ($pendingEffective instanceof Carbon ? $pendingEffective->toISOString() : ($pendingEffective instanceof \DateTimeInterface ? $pendingEffective->format(\DateTimeInterface::ATOM) : null)),
                ] : null,
            ];
        }

        return $out;
    }

    /**
     * @throws ValidationException
     */
    private function reject(Request $request, string $message): never
    {
        // Inertia form submissions get field errors back on the page;
        // plain (non-Inertia, non-JSON) callers get a bare 422 so the
        // attempt is unambiguously rejected without leaking content.
        if ($request->header('X-Inertia')) {
            throw ValidationException::withMessages(['is_active' => $message]);
        }

        abort(422, $message);
    }
}
