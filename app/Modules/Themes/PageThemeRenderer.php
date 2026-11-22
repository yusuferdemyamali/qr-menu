<?php

namespace App\Modules\Themes;

use App\Modules\Business\BusinessProfileReader;
use App\Modules\Pages\PageNavigationReader;
use App\Modules\Pages\PageViewData;
use Illuminate\Contracts\View\View;

/**
 * Single renderer entry for public pages (Phase 06).
 *
 * Same variable contract as the public menu: the normalized public $page
 * array, the $business profile array, the published $navigation entries
 * and the resolved $theme payload. $pageView is the code-owned
 * themes.{key}.page Blade path from the ThemeRegistry allowlist — never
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
        $resolved = $previewResolved ?? ThemeSettings::current();

        return view('public.page', [
            'page' => $page->toArray(),
            'business' => BusinessProfileReader::current()->toArray(),
            'navigation' => PageNavigationReader::forCurrent(),
            'theme' => ThemeSettings::themePayload($resolved),
            'pageView' => ThemeRegistry::pageViewFor($resolved['theme_key']),
        ]);
    }
}
