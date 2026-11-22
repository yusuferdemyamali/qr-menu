<?php

namespace App\Modules\QrCode\Http\Controllers;

use App\Modules\QrCode\QrCodeGenerator;
use App\Modules\QrCode\QrCodeTarget;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Owner QR code panel (Phase 07).
 *
 * Every action resolves the target from the CURRENT tenant in the
 * server-side context (fail-closed): there is no tenant/user input for the
 * HTTP layer to honor. All routes live behind RequiresTenantOwner.
 */
class QrCodeController
{
    public function index(): InertiaResponse
    {
        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();

        return Inertia::render('qr-code/index', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'qrCode' => [
                'public_url' => QrCodeTarget::url($tenant),
                'preview_url' => '/yonetim/qr-kod/onizleme',
                'png_url' => '/yonetim/qr-kod/indir/png',
                'svg_url' => '/yonetim/qr-kod/indir/svg',
            ],
        ]);
    }

    public function preview(): Response
    {
        $tenant = TenantContext::require();
        $png = QrCodeGenerator::png(QrCodeTarget::url($tenant));

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => (string) strlen($png),
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function download(Request $request): Response
    {
        // NOTE: {slug} domain placeholder occupies the first route
        // parameter, so {format} is read from the route explicitly (never
        // positionally). The where() constraint already limits values to
        // png|svg; anything else 404s before this, the check below is
        // defense in depth.
        $format = $request->route('format');

        if ($format !== 'png' && $format !== 'svg') {
            abort(404);
        }

        $tenant = TenantContext::require();
        $target = QrCodeTarget::url($tenant);

        $bytes = $format === 'png'
            ? QrCodeGenerator::png($target)
            : QrCodeGenerator::svg($target);

        // Slug charset is server-validated [a-z0-9-]; normalized again here
        // so the header can never carry control characters.
        $safeSlug = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) $tenant->slug));
        $filename = 'qr-'.$safeSlug.'.'.$format;

        $headers = [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
            'Content-Length' => (string) strlen($bytes),
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($format === 'svg') {
            // Code-generated static SVG (no scripts/links); a restrictive
            // CSP is defense in depth for clients that open it directly.
            $headers['Content-Security-Policy'] = "default-src 'none'";
        }

        return response($bytes, 200, $headers);
    }
}
