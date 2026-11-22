<?php

namespace App\Modules\Themes;

/**
 * Code-owned theme catalog (Phase 05).
 *
 * The ONLY accepted theme keys, font keys and primary colors. Blade
 * templates under resources/views/themes/** are the designer's lane; this
 * registry only maps keys to trusted view names — never to user input.
 */
final class ThemeRegistry
{
    public const string THEME_MINIMAL = 'minimal';

    public const string THEME_PREMIUM = 'premium';

    public const string THEME_CAFE = 'cafe';

    public const string FONT_SANS = 'sans';

    public const string FONT_SERIF = 'serif';

    public const string FONT_ROUNDED = 'rounded';

    /**
     * @var array<string, array{key: string, label: string, description: string, default_primary_color: string, default_font_key: string, view: string}>
     */
    private const array THEMES = [
        'minimal' => [
            'key' => 'minimal',
            'label' => 'Sade',
            'description' => 'Açık renkli, liste ağırlıklı sade görünüm.',
            'default_primary_color' => '#1F2937',
            'default_font_key' => 'sans',
            'view' => 'themes.minimal.menu',
        ],
        'premium' => [
            'key' => 'premium',
            'label' => 'Şık',
            'description' => 'Koyu renkli, güçlü görsel hiyerarşi.',
            'default_primary_color' => '#1D4ED8',
            'default_font_key' => 'serif',
            'view' => 'themes.premium.menu',
        ],
        'cafe' => [
            'key' => 'cafe',
            'label' => 'Cafe',
            'description' => 'Sıcak renkler ve büyük görseller.',
            'default_primary_color' => '#92400E',
            'default_font_key' => 'rounded',
            'view' => 'themes.cafe.menu',
        ],
    ];

    /**
     * @var array<string, array{key: string, label: string, stack: string}>
     */
    private const array FONTS = [
        'sans' => [
            'key' => 'sans',
            'label' => 'Modern (Sans)',
            'stack' => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        ],
        'serif' => [
            'key' => 'serif',
            'label' => 'Klasik (Serif)',
            'stack' => 'Georgia, "Times New Roman", serif',
        ],
        'rounded' => [
            'key' => 'rounded',
            'label' => 'Yumuşak (Yuvarlak)',
            'stack' => 'ui-rounded, "SF Pro Rounded", "Segoe UI Rounded", system-ui, sans-serif',
        ],
    ];

    /**
     * The ONLY allowed primary colors (canonical uppercase HEX).
     *
     * @var array<string, string>
     */
    private const array COLORS = [
        '#1F2937' => 'Füme',
        '#92400E' => 'Kehribar',
        '#047857' => 'Zümrüt',
        '#1D4ED8' => 'Çelik Mavi',
        '#BE123C' => 'Vişne',
        '#57534E' => 'Taş',
    ];

    public static function defaultTheme(): string
    {
        return self::THEME_MINIMAL;
    }

    public static function isTheme(mixed $value): bool
    {
        return is_string($value) && isset(self::THEMES[$value]);
    }

    public static function isFont(mixed $value): bool
    {
        return is_string($value) && isset(self::FONTS[$value]);
    }

    public static function isColor(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1
            && isset(self::COLORS[strtoupper($value)]);
    }

    /**
     * Canonical (uppercase) form of an allowed color, or null.
     */
    public static function normalizeColor(mixed $value): ?string
    {
        if (! self::isColor($value)) {
            return null;
        }

        /** @var string $value */
        return strtoupper($value);
    }

    public static function defaultPrimaryColor(string $themeKey): string
    {
        return self::THEMES[$themeKey]['default_primary_color'] ?? self::THEMES[self::THEME_MINIMAL]['default_primary_color'];
    }

    public static function defaultFontKey(string $themeKey): string
    {
        return self::THEMES[$themeKey]['default_font_key'] ?? self::THEMES[self::THEME_MINIMAL]['default_font_key'];
    }

    public static function viewFor(string $themeKey): string
    {
        return self::THEMES[$themeKey]['view'] ?? self::THEMES[self::THEME_MINIMAL]['view'];
    }

    /**
     * Code-owned public page view for a theme key (Phase 06). Same
     * allowlist as the menu view: only backend-mapped Blade paths.
     */
    public static function pageViewFor(string $themeKey): string
    {
        $key = self::isTheme($themeKey) ? $themeKey : self::THEME_MINIMAL;

        return 'themes.'.$key.'.page';
    }

    public static function labelFor(string $themeKey): string
    {
        return self::THEMES[$themeKey]['label'] ?? self::THEMES[self::THEME_MINIMAL]['label'];
    }

    public static function fontStackFor(string $fontKey): string
    {
        return self::FONTS[$fontKey]['stack'] ?? self::FONTS[self::FONT_SANS]['stack'];
    }

    /**
     * @return array<int, string>
     */
    public static function themeKeys(): array
    {
        return array_keys(self::THEMES);
    }

    /**
     * @return array<int, string>
     */
    public static function fontKeys(): array
    {
        return array_keys(self::FONTS);
    }

    /**
     * @return array<int, array{key: string, label: string, description: string, default_primary_color: string, default_font_key: string}>
     */
    public static function themes(): array
    {
        return array_values(array_map(
            fn (array $theme): array => [
                'key' => $theme['key'],
                'label' => $theme['label'],
                'description' => $theme['description'],
                'default_primary_color' => $theme['default_primary_color'],
                'default_font_key' => $theme['default_font_key'],
            ],
            self::THEMES
        ));
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public static function fonts(): array
    {
        return array_values(array_map(
            fn (array $font): array => ['key' => $font['key'], 'label' => $font['label']],
            self::FONTS
        ));
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function colors(): array
    {
        $out = [];

        foreach (self::COLORS as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label];
        }

        return $out;
    }
}
