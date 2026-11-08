<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Minimal owner shell (Phase 02): no feature cards for future modules,
 * no fake previews — only the business identity the panel belongs to.
 */
class DashboardController
{
    public function show(): InertiaResponse
    {
        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();

        return Inertia::render('dashboard', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }
}
