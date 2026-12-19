<?php

namespace App\Modules\Pages\Http\Controllers;

use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Pages\PageBlockData;
use App\Modules\Pages\PageBlockPresenter;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Services\EntitlementService;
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
 * Page block image delivery (Phase 06).
 *
 * Both endpoints stream from the private disk with safe headers and no
 * client-controlled paths. The owner route serves any owned block image
 * (including drafts); the public route serves only images of published
 * pages of the current host tenant. Missing, corrupt or foreign
 * references answer 404 without leaking.
 *
 * WS-C / PERF-002: public page images now use the same private ETag
 * revalidation (`max-age=0, must-revalidate`) as other public media and
 * support bounded `?w=` renditions (gallery/image blocks are displayed at
 * a card/section size, not at upload resolution). Hidden/draft access
 * checks still run before any 304 shortcut.
 */
class PageBlockImageController
{
    // NOTE: {page} and {block} are read from the route explicitly because
    // the {slug} domain placeholder occupies the first route parameter and
    // non-class controller arguments resolve positionally. Tenant-scoped
    // explicit bindings (routes/tenant.php) turn foreign IDs into 404
    // before this; the nested page-block match is re-checked below.
    public function owner(Request $request): StreamedResponse|Response
    {
        $resolved = $this->resolve($request);

        if ($resolved === null) {
            abort(404);
        }

        [$path] = $resolved;

        return $this->stream($request, $path, true);
    }

    public function public(Request $request, PublicSubscriptionGate $gate): StreamedResponse|Response
    {
        $gate->ensureAvailable();

        $block = $request->route('block');

        if (! $block instanceof PageBlock) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        // Same CMS read gate as PageReader: a downgrade that closes the
        // page must also close its images (404), before any ETag handling.
        if (! app(EntitlementService::class)->allows($tenant, FeatureKey::PagesEnabled)) {
            abort(404);
        }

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

        return $this->stream(
            $request,
            $path,
            false,
            TenantImageRendition::requestedEdge($request, ['768']),
        );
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

        // The public page image is publication-gated: it can turn into a 404
        // at any moment (unpublish/delete). The visibility/publication check
        // has already run; the ETag revalidation (max-age=0) keeps the access
        // gate on every reuse while avoiding a body re-download.
        return MediaResponse::image(
            $request,
            MediaResponse::etag($path, $edge, $size),
            $mime,
            $private ? MediaResponse::OWNER_CACHE : MediaResponse::PUBLIC_CACHE,
            fn (): array => TenantImageRendition::open($disk, $path, $size, $mime, $edge),
        );
    }
}
