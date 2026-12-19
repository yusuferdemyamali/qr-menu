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
 *
 * Preview-only demo: when the tenant's real menu is empty, the owner
 * preview swaps in the synthetic ThemeDemoMenu (real business header,
 * demo categories/products) and flags is_demo_preview so Blade can show
 * an informational marker. The public path always passes false with the
 * untouched reader array — demo content never reaches visitors.
 */
final class MenuThemeRenderer
{
    /**
     * @param  array{theme_key: string, primary_color: string, font_key: string}|null  $previewResolved
     * @param  array{business: array<string, mixed>, categories: array<int, array<string, mixed>>, is_empty: bool}|null  $menuOverride
     */
    public static function render(?array $previewResolved = null, bool $isPreview = false, ?array $menuOverride = null, bool $isDemoPreview = false): View
    {
        // Public path: entitled resolution (a stored theme outside the
        // tenant's package renders as the default theme, never leaks).
        // Preview path: the per-field override renders read-only demo,
        // locked themes included — never persisted (the update path that
        // persists is gated separately).
        $resolved = $previewResolved ?? ThemeSettings::currentEntitled();

        return view('public.menu', [
            'menu' => $menuOverride ?? BusinessMenuReader::forCurrent()->toArray(),
            'theme' => ThemeSettings::themePayload($resolved, $isPreview),
            'navigation' => PageNavigationReader::forCurrent(),
            'is_demo_preview' => $isDemoPreview,
            'show_branding' => ThemeSettings::brandingVisible(TenantContext::require()),
        ]);
    }

    public static function preview(mixed $themeKey, mixed $primaryColor, mixed $fontKey): View
    {
        $tenant = TenantContext::require();

        $viewData = BusinessMenuReader::forCurrent();
        $menu = $viewData->toArray();
        $isDemoPreview = false;

        if ($menu['is_empty']) {
            // Precisely-typed business header straight from the reader —
            // the demo keeps it untouched, only categories/products swap.
            $menu = ThemeDemoMenu::forBusiness($viewData->business);
            $isDemoPreview = true;
        }

        return self::render(
            ThemeSettings::forPreview($tenant, $themeKey, $primaryColor, $fontKey),
            true,
            $menu,
            $isDemoPreview
        );
    }
}
