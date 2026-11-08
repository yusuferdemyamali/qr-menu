<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Root-domain business lookup: POST /giris.
 *
 * Takes a slug and sends the visitor to that tenant's login screen.
 * Unknown or inactive slugs get a friendly validation error (slugs are
 * public subdomains, not secrets).
 */
class FindBusinessController
{
    public function show(): InertiaResponse
    {
        return Inertia::render('auth/find-business', [
            'baseDomain' => TenantUrl::baseDomain(),
        ]);
    }

    public function store(Request $request): Response
    {
        $slug = $request->input('slug');

        if (is_string($slug)) {
            $request->merge(['slug' => mb_strtolower(trim($slug))]);
        }

        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]([a-z0-9-]{1,38}[a-z0-9])$/'],
        ], [
            'slug.required' => 'İşletme adresi zorunludur.',
            'slug.regex' => 'Geçerli bir işletme adresi girin.',
        ]);

        $slug = $validated['slug'];

        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null || ! $tenant->is_active) {
            return back()->withErrors([
                'slug' => 'Bu adrese kayıtlı aktif bir işletme bulunamadı.',
            ])->withInput();
        }

        $loginUrl = TenantUrl::to($tenant, '/yonetim/giris');

        if ($request->header('X-Inertia')) {
            return Inertia::location($loginUrl);
        }

        return redirect()->away($loginUrl, 302);
    }
}
