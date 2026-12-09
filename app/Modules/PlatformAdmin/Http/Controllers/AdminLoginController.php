<?php

namespace App\Modules\PlatformAdmin\Http\Controllers;

use App\Models\User;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Root platform-admin login/logout (BASE_DOMAIN/admin* only).
 *
 * Authentication binds to the server-side role contract: only a
 * platform_admin with NULL tenant_id can authenticate here. Tenant
 * owners can never enter through this form, and a platform admin can
 * never enter a tenant panel as an owner. Successful sessions carry
 * no tenant host markers and always land on the fixed /admin path.
 */
class AdminLoginController
{
    public function show(Request $request): InertiaResponse
    {
        return Inertia::render('admin/login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): Response
    {
        // Email is normalized (lowercase/trim); the password is NEVER
        // mutated — the CLI hashes the exact secret, so leading/trailing
        // spaces are significant credentials, not whitespace to clean.
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        /** @var array{email: string, password: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => __('validation.auth.email_required'),
            'email.email' => __('validation.auth.email_invalid'),
            'password.required' => __('validation.auth.password_required'),
        ]);

        $authenticated = Auth::guard('web')->attempt([
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);

        if (! $authenticated) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();
        $request->session()->forget(['tenant_id', 'tenant_host']);

        return redirect()->to(TenantUrl::root('/admin'));
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->to(TenantUrl::root('/admin/giris'));
    }
}
