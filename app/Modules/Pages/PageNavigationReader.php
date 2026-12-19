<?php

namespace App\Modules\Pages;

use App\Modules\Pages\Models\Page;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Tenancy\TenantContext;

/**
 * Published navigation entries shared by the public menu and public pages
 * (Phase 06).
 *
 * Only published pages flagged for navigation, ordered by sort_order then
 * id. URLs are relative page slugs — never absolute tenant hosts, so the
 * same reader serves every theme.
 */
final class PageNavigationReader
{
    /**
     * @return array<int, array{title: string, slug: string, url: string}>
     */
    public static function forCurrent(): array
    {
        $tenant = TenantContext::current();

        // Without the pages feature there is no public page navigation:
        // existing rows stay stored but are excluded everywhere (menu and
        // page renderers share this reader; the menu root itself at /
        // still renders, only its page links disappear).
        if ($tenant !== null && ! app(EntitlementService::class)->allows($tenant, FeatureKey::PagesEnabled)) {
            return [];
        }

        $pages = Page::query()
            ->where('is_published', true)
            ->where('show_in_navigation', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title', 'slug']);

        return $pages->map(fn (Page $page): array => [
            'title' => (string) $page->getAttribute('title'),
            'slug' => (string) $page->getAttribute('slug'),
            'url' => '/'.((string) $page->getAttribute('slug')),
        ])->all();
    }
}
