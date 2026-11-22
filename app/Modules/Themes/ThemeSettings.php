<?php

namespace App\Modules\Themes;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;

/**
 * Server-side theme resolution (Phase 05).
 *
 * Stored or preview values outside the ThemeRegistry allowlist fall back
 * per field to the saved value, then to the theme default. Resolution is
 * pure (no persistence, no redirects) so both the public menu and the
 * owner preview share it safely.
 */
final class ThemeSettings
{
    /**
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function resolve(Tenant $tenant): array
    {
        $rawKey = $tenant->getAttribute('theme_key');
        $themeKey = ThemeRegistry::isTheme($rawKey) ? $rawKey : ThemeRegistry::defaultTheme();

        $settings = $tenant->getAttribute('theme_settings');
        $settings = is_array($settings) ? $settings : [];

        $rawColor = $settings['primary_color'] ?? null;
        $primaryColor = ThemeRegistry::normalizeColor($rawColor) ?? ThemeRegistry::defaultPrimaryColor($themeKey);

        $rawFont = $settings['font_key'] ?? null;
        $fontKey = ThemeRegistry::isFont($rawFont) ? $rawFont : ThemeRegistry::defaultFontKey($themeKey);

        return [
            'theme_key' => $themeKey,
            'primary_color' => $primaryColor,
            'font_key' => $fontKey,
        ];
    }

    /**
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function current(): array
    {
        return self::resolve(TenantContext::require());
    }

    /**
     * Preview resolution: each query field is used only when it is a plain
     * string inside the allowlist. Anything else (missing, array, hostile
     * markup, off-catalog value) falls back per field — to the saved value
     * when the theme itself was not overridden, otherwise to the resolved
     * theme's default. Never throws, never redirects.
     *
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function forPreview(Tenant $tenant, mixed $themeKey, mixed $primaryColor, mixed $fontKey): array
    {
        $saved = self::resolve($tenant);

        $key = ThemeRegistry::isTheme($themeKey) ? $themeKey : $saved['theme_key'];
        $keyOverridden = $key !== $saved['theme_key'];

        $color = ThemeRegistry::normalizeColor($primaryColor);
        if ($color === null) {
            $color = $keyOverridden ? ThemeRegistry::defaultPrimaryColor($key) : $saved['primary_color'];
        }

        $font = ThemeRegistry::isFont($fontKey) ? $fontKey : null;
        if ($font === null) {
            $font = $keyOverridden ? ThemeRegistry::defaultFontKey($key) : $saved['font_key'];
        }

        return [
            'theme_key' => $key,
            'primary_color' => $color,
            'font_key' => $font,
        ];
    }

    /**
     * @param  array{theme_key: string, primary_color: string, font_key: string}  $resolved
     * @return array{key: string, label: string, primary_color: string, font_key: string, font_stack: string, view: string, is_preview: bool}
     */
    public static function themePayload(array $resolved, bool $isPreview = false): array
    {
        return [
            'key' => $resolved['theme_key'],
            'label' => ThemeRegistry::labelFor($resolved['theme_key']),
            'primary_color' => $resolved['primary_color'],
            'font_key' => $resolved['font_key'],
            'font_stack' => ThemeRegistry::fontStackFor($resolved['font_key']),
            'view' => ThemeRegistry::viewFor($resolved['theme_key']),
            'is_preview' => $isPreview,
        ];
    }
}
