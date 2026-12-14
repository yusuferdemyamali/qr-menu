<?php

namespace App\Modules\Showcase;

use App\Modules\Themes\ThemeDemoMenu;
use App\Modules\Themes\ThemeRegistry;
use App\Modules\Themes\ThemeSettings;
use Illuminate\Contracts\View\View;

/**
 * Public read-only live demo (base-domain /demo).
 *
 * Renders the REAL public.menu Blade with the synthetic ThemeDemoMenu
 * Avlu dataset (same source the landing captures use) — no database
 * writes, no auth, no session mutation, no tenant required.
 *
 * The ?theme= query key is allowlisted against ThemeRegistry keys only;
 * anything else falls back to the default theme (minimal/canvas) without
 * ever touching a tenant's stored theme setting (there is none here).
 * Locale follows app()->getLocale() (en/tr via POST /locale); no URL
 * prefix. Same cache behavior as the public menu (no new cache headers).
 */
final class DemoShowcase
{
    /**
     * @return array{name: string, description: string|null, slug: string, logo_url: string|null, cover_url: string|null}
     */
    public static function business(): array
    {
        return [
            'name' => 'Avlu Mutfak',
            'description' => 'Hayalî örnek menü — kafe mutfağı.',
            'slug' => 'avlu',
            'logo_url' => null,
            'cover_url' => '/landing/approved/coffee.webp',
        ];
    }

    public static function themeKeyFor(mixed $requested): string
    {
        return ThemeRegistry::isTheme($requested) ? (string) $requested : ThemeRegistry::defaultTheme();
    }

    /**
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function resolvedFor(mixed $requested): array
    {
        $key = self::themeKeyFor($requested);

        return [
            'theme_key' => $key,
            'primary_color' => ThemeRegistry::defaultPrimaryColor($key),
            'font_key' => ThemeRegistry::defaultFontKey($key),
        ];
    }

    public static function view(mixed $requestedTheme): View
    {
        return view('public.menu', [
            'menu' => ThemeDemoMenu::forBusiness(self::business()),
            'theme' => ThemeSettings::themePayload(self::resolvedFor($requestedTheme), false),
            'navigation' => [],
            'is_demo_preview' => false,
            'show_branding' => true,
        ]);
    }
}
