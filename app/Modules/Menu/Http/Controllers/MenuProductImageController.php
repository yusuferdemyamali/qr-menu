<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Modules\Menu\Models\Product;
use App\Modules\Subscriptions\Services\PublicSubscriptionGate;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantImageRendition;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Product image delivery (Phase 04).
 *
 * Both endpoints stream from the private disk with safe headers and no
 * client-controlled paths. The owner route serves any owned image
 * (including hidden ones); the public route serves only images of visible
 * products in visible categories of the current host tenant.
 *
 * Phase 08: the PUBLIC route is private,no-store (never a long-lived
 * public/immutable cache) so deactivation or hiding cannot be bypassed by
 * a retained copy. Previously downloaded/cached bytes cannot be revoked;
 * this only stops NEW public responses from being retained. The owner
 * route stays private + short-lived.
 */
class MenuProductImageController
{
    // NOTE: {product} is read from the route explicitly because the {slug}
    // domain placeholder occupies the first route parameter and non-class
    // controller arguments resolve positionally. Tenant-scoped explicit
    // binding (routes/tenant.php) turns foreign IDs into 404 before this.
    public function owner(Request $request): StreamedResponse
    {
        $product = $request->route('product');

        if (! $product instanceof Product) {
            abort(404);
        }

        $tenantId = (int) TenantContext::require()->getKey();

        $path = is_string($product->getAttribute('image_path'))
            ? (string) $product->getAttribute('image_path')
            : null;

        if ($path === null || ! TenantMediaStorage::isProductOwnedBy($path, $tenantId)) {
            abort(404);
        }

        return $this->stream($path, true);
    }

    public function public(Request $request, PublicSubscriptionGate $gate): StreamedResponse
    {
        $gate->ensureAvailable();

        $product = $request->route('product');

        if (! $product instanceof Product) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        // Binding already scopes the product to the current tenant; the
        // visibility gate stays explicit so hidden rows never leak.
        if (! (bool) $product->getAttribute('is_visible')) {
            abort(404);
        }

        $category = $product->category()->first();

        if ($category === null || ! (bool) $category->getAttribute('is_visible')) {
            abort(404);
        }

        $path = is_string($product->getAttribute('image_path'))
            ? (string) $product->getAttribute('image_path')
            : null;

        if ($path === null || ! TenantMediaStorage::isProductOwnedBy($path, $tenantId)) {
            abort(404);
        }

        return $this->stream($path, false, TenantImageRendition::requestedEdge($request, ['128', '256', '768']));
    }

    private function stream(string $path, bool $private, ?int $edge = null): StreamedResponse
    {
        try {
            $disk = TenantMediaStorage::disk();

            if (! $disk->exists($path)) {
                abort(404);
            }

            $size = $disk->size($path);
        } catch (Throwable) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        /** @var array<string, string> $map */
        $map = config('business.mime_extension_map', []);
        $mime = array_search($extension, $map, true);

        if (! is_string($mime)) {
            abort(404);
        }

        try {
            [$send, $size] = TenantImageRendition::open($disk, $path, $size, $mime, $edge);
        } catch (Throwable) {
            abort(404);
        }

        return response()->stream($send, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) $size,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $private
                ? 'private, max-age=3600'
                : 'private, no-store',
        ]);
    }
}
