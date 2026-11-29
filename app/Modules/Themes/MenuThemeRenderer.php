<?php

namespace App\Modules\Themes;

use App\Modules\Menu\BusinessMenuReader;
use App\Modules\Pages\PageNavigationReader;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;

/**
 * Single renderer entry for the public menu AND the owner preview:
 * same normalized reader, same shared trusted Blade view. Only the
 * $theme payload differs (saved settings vs. per-field preview override).
 *
 * The published page $navigation entries ride along (same reader the
 * public pages use) without changing the menu DTO or theme payload keys.
 */
final class MenuThemeRenderer
{
    /**
     * @param  array{theme_key: string, primary_color: string, font_key: string}|null  $previewResolved
     */
    public static function render(?array $previewResolved = null, bool $isPreview = false): View
    {
        $resolved = $previewResolved ?? ThemeSettings::current();

        return view('public.menu', [
            'menu' => BusinessMenuReader::forCurrent()->toArray(),
            'theme' => ThemeSettings::themePayload($resolved, $isPreview),
            'navigation' => PageNavigationReader::forCurrent(),
        ]);
    }

    public static function preview(mixed $themeKey, mixed $primaryColor, mixed $fontKey): View
    {
        $tenant = TenantContext::require();

        return self::render(
            ThemeSettings::forPreview($tenant, $themeKey, $primaryColor, $fontKey),
            true
        );
    }
}
