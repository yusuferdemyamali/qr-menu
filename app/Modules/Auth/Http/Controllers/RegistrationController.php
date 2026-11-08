<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Root-domain business registration: POST /kayit.
 *
 * Creates tenant + owner atomically (transaction). Race safety comes from
 * real DB unique constraints (slug, lower(email), one owner per tenant):
 * pre-checks only produce friendly errors, the constraint decides, and a
 * 23505 violation is mapped back to the exact field — never a partial
 * (orphan) record. No auto-login on root; the owner continues on the new
 * tenant host (cross-host redirect).
 */
class RegistrationController
{
    public function show(): InertiaResponse
    {
        return Inertia::render('auth/register', [
            'baseDomain' => TenantUrl::baseDomain(),
        ]);
    }

    public function store(Request $request): Response
    {
        foreach (['slug', 'email'] as $field) {
            $value = $request->input($field);

            if (is_string($value)) {
                $request->merge([$field => mb_strtolower(trim($value))]);
            }
        }

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]([a-z0-9-]{1,38}[a-z0-9])$/'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            // tenant_id, role, theme_key, theme_settings, is_active: never accepted.
        ], [
            'business_name.required' => 'İşletme adı zorunludur.',
            'slug.required' => 'Subdomain zorunludur.',
            'slug.regex' => 'Subdomain 3-40 karakter, küçük harf, rakam veya tire olmalı; başında/sonunda tire olamaz.',
            'name.required' => 'Adınız zorunludur.',
            'email.required' => 'E-posta zorunludur.',
            'email.email' => 'Geçerli bir e-posta adresi girin.',
            'password.required' => 'Şifre zorunludur.',
            'password.confirmed' => 'Şifre onayı eşleşmiyor.',
        ]);

        $slug = $validated['slug'];
        $email = $validated['email'];

        if (in_array($slug, config('tenancy.reserved_slugs', []), true)) {
            return back()->withErrors(['slug' => 'Bu adres sistem tarafından kullanılıyor; başka bir adres seçin.'])->withInput();
        }

        try {
            $tenant = DB::transaction(function () use ($validated, $slug, $email): Tenant {
                $tenant = new Tenant;
                $tenant->name = trim($validated['business_name']);
                $tenant->slug = $slug;
                $tenant->theme_key = 'minimal';
                $tenant->theme_settings = [];
                $tenant->is_active = true;
                $tenant->save();

                $owner = new User([
                    'name' => trim($validated['name']),
                    'email' => $email,
                    'password' => Hash::make($validated['password']),
                ]);
                $owner->tenant_id = $tenant->getKey();
                $owner->role = User::ROLE_TENANT_OWNER;
                $owner->save();

                return $tenant;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                $errors = [self::conflictField($e) => self::conflictMessage($e)];

                // JSON clients (API, race workers) get the standard 422
                // validation envelope; browsers get a redirect with errors.
                if ($request->expectsJson()) {
                    throw ValidationException::withMessages($errors);
                }

                return back()->withErrors($errors)->withInput();
            }

            throw $e;
        }

        $loginUrl = TenantUrl::to($tenant, '/yonetim/giris');

        // Cross-host: Inertia clients need a full visit, plain requests a 302.
        if ($request->header('X-Inertia')) {
            return Inertia::location($loginUrl);
        }

        return redirect()->away($loginUrl, 302);
    }

    /**
     * Map ONLY the Postgres unique-violation (SQLSTATE 23505) to the exact
     * field. Every other database error is rethrown, never masked.
     */
    private static function conflictField(QueryException $e): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'users') && str_contains($message, 'email')) {
            return 'email';
        }

        return 'slug';
    }

    private static function conflictMessage(QueryException $e): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'users') && str_contains($message, 'email')) {
            return 'Bu e-posta ile zaten bir hesap var.';
        }

        return 'Bu adres zaten alınmış; başka bir adres seçin.';
    }
}
