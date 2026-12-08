<?php

namespace App\Modules\Pages\Http\Controllers;

use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Pages\PageBlockData;
use App\Modules\Pages\PageBlockPresenter;
use App\Modules\Subscriptions\Services\PublicSubscriptionGate;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Page block image delivery (Phase 06).
 *
 * Both endpoints stream from the private disk with safe headers and no
 * client-controlled paths. The owner route serves any owned block image
 * (including drafts); the public route serves only images of published
 * pages of the current host tenant. Missing, corrupt or foreign
 * references answer 404 without leaking.
 */
class PageBlockImageController
{
    // NOTE: {page} and {block} are read from the route explicitly because
    // the {slug} domain placeholder occupies the first route parameter and
    // non-class controller arguments resolve positionally. Tenant-scoped
    // explicit bindings (routes/tenant.php) turn foreign IDs into 404
    // before this; the nested page-block match is re-checked below.
    public function owner(Request $request): StreamedResponse
    {
        $resolved = $this->resolve($request);

        if ($resolved === null) {
            abort(404);
        }

        [$path] = $resolved;

        return $this->stream($path, true);
    }

    public function public(Request $request, PublicSubscriptionGate $gate): StreamedResponse
    {
        $gate->ensureAvailable();

        $block = $request->route('block');

        if (! $block instanceof PageBlock) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        // Binding already scopes the block to the current tenant; the
        // publication gate stays explicit so drafts never leak.
        $page = Page::query()->whereKey($block->getAttribute('page_id'))->first();

        if (! $page instanceof Page || ! (bool) $page->getAttribute('is_published')) {
            abort(404);
        }

        $resolved = $this->resolve($request);

        if ($resolved === null) {
            abort(404);
        }

        [$path] = $resolved;

        return $this->stream($path, false);
    }

    /**
     * @return array{string}|null [path]
     */
    private function resolve(Request $request): ?array
    {
        $block = $request->route('block');
        $slot = $request->route('slot');

        if (! $block instanceof PageBlock || ! is_numeric($slot)) {
            return null;
        }

        $tenantId = (int) TenantContext::require()->getKey();

        $fresh = PageBlock::query()->whereKey($block->getKey())->first();

        if (! $fresh instanceof PageBlock) {
            return null;
        }

        // Nested page-block check for the owner route carrying {page}:
        // the block must belong to the page from the route.
        $page = $request->route('page');

        if ($page instanceof Page && (int) $fresh->getAttribute('page_id') !== (int) $page->getKey()) {
            return null;
        }

        $sanitized = PageBlockData::sanitizeForRead(
            $fresh->getAttribute('type'),
            $fresh->getAttribute('data')
        );

        if ($sanitized === null) {
            return null;
        }

        $paths = PageBlockPresenter::slotPaths((string) $fresh->getAttribute('type'), $sanitized);
        $path = $paths[(int) $slot] ?? null;

        if (! is_string($path) || ! TenantMediaStorage::isPageOwnedBy($path, $tenantId)) {
            return null;
        }

        return [$path];
    }

    private function stream(string $path, bool $private): StreamedResponse
    {
        try {
            $disk = TenantMediaStorage::disk();

            if (! $disk->exists($path)) {
                abort(404);
            }

            $stream = $disk->readStream($path);
            $size = $disk->size($path);
        } catch (Throwable) {
            abort(404);
        }

        if (! is_resource($stream)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        /** @var array<string, string> $map */
        $map = config('business.mime_extension_map', []);
        $mime = array_search($extension, $map, true);

        if (! is_string($mime)) {
            fclose($stream);

            abort(404);
        }

        // The public page image is publication-gated: it can turn into a 404
        // at any moment (unpublish/delete), so browsers must never retain a
        // stale copy. Owner media stays private + short-lived instead.
        return response()->stream(function () use ($stream): void {
            fpassthru($stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) $size,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $private
                ? 'private, max-age=3600'
                : 'no-store',
        ]);
    }
}
