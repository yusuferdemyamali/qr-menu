<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Modules\Menu\Models\Product;
use App\Modules\Subscriptions\Services\PublicSubscriptionGate;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\MediaResponse;
use App\Shared\Media\TenantImageRendition;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
 * WS-C / PERF-002: every request still re-checks tenant, product and
 * category visibility from fresh DB rows BEFORE any cache decision, so the
 * PUBLIC route uses `private, max-age=0, must-revalidate` + a strong ETag:
 * the browser must revalidate on every reuse (instant hiding/deactivation
 * preserved) and a repeat view costs a 304 with zero body bytes instead of
 * re-downloading the image. No long-lived public/immutable cache is used.
 * Previously downloaded bytes cannot be revoked; a browser copy therefore
 * lives only until its next revalidation. The owner route stays private +
 * short-lived (also ETag-revalidated).
 */
class MenuProductImageController
{
    // NOTE: {product} is read from the route explicitly because the {slug}
    // domain placeholder occupies the first route parameter and non-class
    // controller arguments resolve positionally. Tenant-scoped explicit
    // binding (routes/tenant.php) turns foreign IDs into 404 before this.
    public function owner(Request $request): StreamedResponse|Response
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

        return $this->stream($request, $path, true);
    }

    public function public(Request $request, PublicSubscriptionGate $gate): StreamedResponse|Response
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

        return $this->stream(
            $request,
            $path,
            false,
            TenantImageRendition::requestedEdge($request, ['128', '256', '768']),
        );
    }

    private function stream(Request $request, string $path, bool $private, ?int $edge = null): StreamedResponse|Response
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

        // ETag is conditional-checked BEFORE opening/rendering the bytes so
        // a revalidation hit never streams or decodes the image.
        return MediaResponse::image(
            $request,
            MediaResponse::etag($path, $edge, $size),
            $mime,
            $private ? MediaResponse::OWNER_CACHE : MediaResponse::PUBLIC_CACHE,
            fn (): array => TenantImageRendition::open($disk, $path, $size, $mime, $edge),
        );
    }
}
