<?php

namespace App\Modules\Themes;

use App\Modules\Business\BusinessProfileReader;
use App\Modules\Pages\PageNavigationReader;
use App\Modules\Pages\PageViewData;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;

/**
 * Single renderer entry for public pages.
 *
 * Same variable contract as the public menu: the normalized public $page
 * array, the $business profile array, the published $navigation entries
 * and the resolved $theme payload. $pageView is the code-owned shared
 * themes.page Blade path from the ThemeRegistry allowlist — never
 * user input. Themes render the same brand identity and navigation as
 * the menu; no separate React SPA replica is created.
 */
final class PageThemeRenderer
{
    /**
     * @param  array{theme_key: string, primary_color: string, font_key: string}|null  $previewResolved
     */
    public static function render(PageViewData $page, ?array $previewResolved = null): View
    {
        // Same entitled fallback as the menu: an ungranted stored theme
        // renders as the default theme (CMS pages included).
        $resolved = $previewResolved ?? ThemeSettings::currentEntitled();

        return view('public.page', [
            'page' => $page->toArray(),
            'business' => BusinessProfileReader::current()->toArray(),
            'navigation' => PageNavigationReader::forCurrent(),
            'theme' => ThemeSettings::themePayload($resolved),
            'pageView' => ThemeRegistry::pageViewFor($resolved['theme_key']),
            'show_branding' => ThemeSettings::brandingVisible(TenantContext::require()),
        ]);
    }
}
