<?php

namespace App\Modules\PlatformAdmin\Http\Controllers;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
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
    public function index(Request $request): InertiaResponse
    {
        $user = Auth::guard('web')->user();

        $businesses = Tenant::query()
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'created_at', 'is_active'])
            ->map(fn (Tenant $tenant): array => [
                'id' => $tenant->getKey(),
                'name' => $tenant->getAttribute('name'),
                'slug' => $tenant->getAttribute('slug'),
                'created_at' => $tenant->getAttribute('created_at')?->toISOString(),
                'is_active' => (bool) $tenant->getAttribute('is_active'),
            ])->all();

        return Inertia::render('admin/businesses/index', [
            'admin' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'businesses' => $businesses,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function show(Request $request): InertiaResponse
    {
        $user = Auth::guard('web')->user();
        $tenant = $this->findTenantOrFail($request);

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
                'created_at' => $tenant->getAttribute('created_at')?->toISOString(),
                'is_active' => (bool) $tenant->getAttribute('is_active'),
                'public_url' => TenantUrl::to($tenant, '/'),
            ],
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
            $this->reject($request, 'Yalnızca işletme durumu değiştirilebilir.');
        }

        $validator = Validator::make($input, [
            'is_active' => ['required', 'boolean'],
        ], [
            'is_active.required' => 'İşletme durumu zorunludur.',
            'is_active.boolean' => 'İşletme durumu geçersiz.',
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
            ? 'İşletme aktifleştirildi.'
            : 'İşletme pasife alındı.';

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
