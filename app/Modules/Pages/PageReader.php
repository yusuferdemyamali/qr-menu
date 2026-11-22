<?php

namespace App\Modules\Pages;

use App\Modules\Pages\Models\Page;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaStorage;

/**
 * Single read point for public pages (Phase 06).
 *
 * Resolves the current tenant from the trusted host context. Draft pages
 * return null (the controller turns this into a 404 — drafts are never
 * public, not even for the signed-in owner). Blocks are deterministically
 * ordered (sort_order, id); corrupt block data is skipped and missing
 * images are omitted. No caching by deliberate choice (revisited in
 * Phase 09, like the menu reader).
 */
final class PageReader
{
    public static function publicBySlug(string $slug): ?PageViewData
    {
        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        $page = Page::query()
            ->where('slug', $slug)
            ->where('is_published', true)
            ->with(['blocks' => function ($query): void {
                $query->orderBy('sort_order')->orderBy('id');
            }])
            ->first();

        if (! $page instanceof Page) {
            return null;
        }

        $pageId = (int) $page->getKey();

        // One directory listing + membership instead of N exists() calls.
        $existing = TenantMediaStorage::existingPagePaths($tenantId);

        /** @var array<int, array{id: int, type: string, data: array<string, mixed>, sort_order: int, image_urls: array<int, string>}> $blocks */
        $blocks = [];

        foreach ($page->blocks as $block) {
            $row = PageBlockPresenter::forPublic($block, $tenantId, $pageId, $existing);

            if ($row !== null) {
                $blocks[] = $row;
            }
        }

        return new PageViewData(
            id: $pageId,
            title: (string) $page->getAttribute('title'),
            slug: (string) $page->getAttribute('slug'),
            blocks: $blocks,
        );
    }
}
