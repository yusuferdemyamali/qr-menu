<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Models\User;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant login/logout: {slug}.BASE_DOMAIN/yonetim/giris(+/cikis).
 *
 * Authentication binds credentials to the server-side tenant context:
 * Auth::attempt with {email, password, tenant_id, role=tenant_owner}, so
 * owner A can never authenticate on tenant B's host and a platform admin
 * can never enter a tenant panel as an owner. Successful sessions are
 * pinned to the tenant host (marker) and always land on the fixed
 * /yonetim path — the intended URL is never honored across hosts.
 */
class TenantLoginController
{
    public function show(Request $request): InertiaResponse
    {
        $tenant = TenantContext::require();

        return Inertia::render('auth/login', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): Response
    {
        $tenant = TenantContext::require();

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => __('validation.auth.email_required'),
            'email.email' => __('validation.auth.email_invalid'),
            'password.required' => __('validation.auth.password_required'),
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $authenticated = Auth::guard('web')->attempt([
            'email' => $email,
            'password' => $validated['password'],
            'tenant_id' => $tenant->getKey(),
            'role' => User::ROLE_TENANT_OWNER,
        ], $request->boolean('remember'));

        if (! $authenticated) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put('tenant_id', $tenant->getKey());
        $request->session()->put('tenant_host', $request->getHost());

        return redirect()->to(TenantUrl::to($tenant, '/yonetim'));
    }

    public function destroy(Request $request): Response
    {
        $tenant = TenantContext::require();

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->to(TenantUrl::to($tenant, '/yonetim/giris'));
    }
}
