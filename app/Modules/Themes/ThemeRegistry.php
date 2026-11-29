<?php

namespace App\Modules\Themes;

/**
 * Code-owned theme catalog.
 *
 * The ONLY accepted theme keys, font keys and primary colors. All themes
 * share the trusted Blade views 'themes.menu' (menu) and 'themes.page'
 * (pages) — the registry only maps keys to those explicit view names and to
 * a design 'variant' slug, never to user input.
 *
 * Referential integrity: the legacy keys minimal/cafe/premium are preserved
 * exactly (existing tenants store them in theme_key). Their display identity
 * moved in place to Canvas/Espresso/Noir via label + variant; no alias keys
 * exist and the catalog holds exactly ten entries.
 */
final class ThemeRegistry
{
    public const string THEME_MINIMAL = 'minimal';

    public const string THEME_CAFE = 'cafe';

    public const string THEME_PREMIUM = 'premium';

    public const string THEME_RIVIERA = 'riviera';

    public const string THEME_BOTANICA = 'botanica';

    public const string THEME_STREET = 'street';

    public const string THEME_SAKURA = 'sakura';

    public const string THEME_PATISSERIE = 'patisserie';

    public const string THEME_AZURE = 'azure';

    public const string THEME_BISTRO = 'bistro';

    public const string FONT_SANS = 'sans';

    public const string FONT_SERIF = 'serif';

    public const string FONT_ROUNDED = 'rounded';

    public const string FONT_THEME = 'theme';

    /**
     * @var array<string, array{key: string, label: string, description: string, default_primary_color: string, default_font_key: string, variant: string}>
     */
    private const array THEMES = [
        'minimal' => [
            'key' => 'minimal',
            'label' => 'Canvas',
            'description' => 'Doğal tonlarda sade ve hızlı liste görünümü.',
            'default_primary_color' => '#4E5948',
            'default_font_key' => 'theme',
            'variant' => 'canvas',
        ],
        'cafe' => [
            'key' => 'cafe',
            'label' => 'Espresso',
            'description' => 'Kahve tonlarında sıcak ve samimi kafe görünümü.',
            'default_primary_color' => '#865A3C',
            'default_font_key' => 'theme',
            'variant' => 'espresso',
        ],
        'premium' => [
            'key' => 'premium',
            'label' => 'Noir',
            'description' => 'Altın detaylı koyu ve şık akşam görünümü.',
            'default_primary_color' => '#C9A96E',
            'default_font_key' => 'theme',
            'variant' => 'noir',
        ],
        'riviera' => [
            'key' => 'riviera',
            'label' => 'Riviera',
            'description' => 'Akdeniz esintili ferah ve canlı yaz görünümü.',
            'default_primary_color' => '#A44933',
            'default_font_key' => 'theme',
            'variant' => 'riviera',
        ],
        'botanica' => [
            'key' => 'botanica',
            'label' => 'Botanica',
            'description' => 'Yeşil ağırlıklı doğal ve ferah görünüm.',
            'default_primary_color' => '#406B48',
            'default_font_key' => 'theme',
            'variant' => 'botanica',
        ],
        'street' => [
            'key' => 'street',
            'label' => 'Street',
            'description' => 'Cesur renkli enerjik sokak lezzetleri görünümü.',
            'default_primary_color' => '#C62B24',
            'default_font_key' => 'theme',
            'variant' => 'street',
        ],
        'sakura' => [
            'key' => 'sakura',
            'label' => 'Sakura',
            'description' => 'Zarif ve dengeli sade uzak doğu görünümü.',
            'default_primary_color' => '#A62C36',
            'default_font_key' => 'theme',
            'variant' => 'sakura',
        ],
        'patisserie' => [
            'key' => 'patisserie',
            'label' => 'Patisserie',
            'description' => 'Pastane vitrini gibi tatlı ve zarif görünüm.',
            'default_primary_color' => '#94445F',
            'default_font_key' => 'theme',
            'variant' => 'patisserie',
        ],
        'azure' => [
            'key' => 'azure',
            'label' => 'Azure',
            'description' => 'Deniz mavili serin ve modern sahil görünümü.',
            'default_primary_color' => '#236B85',
            'default_font_key' => 'theme',
            'variant' => 'azure',
        ],
        'bistro' => [
            'key' => 'bistro',
            'label' => 'Bistro',
            'description' => 'Klasik bistro sıcaklığında derli toplu görünüm.',
            'default_primary_color' => '#792D3F',
            'default_font_key' => 'theme',
            'variant' => 'bistro',
        ],
    ];

    /**
     * @var array<string, array{key: string, label: string, stack: string}>
     */
    private const array FONTS = [
        'theme' => [
            'key' => 'theme',
            'label' => 'Temanın yazı tipi',
            'stack' => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        ],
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
     * The six legacy entries are preserved exactly; the ten theme-specified
     * defaults are appended in catalog order.
     *
     * @var array<string, array{label: string, is_theme_default: bool}>
     */
    private const array COLORS = [
        '#1F2937' => ['label' => 'Füme', 'is_theme_default' => false],
        '#92400E' => ['label' => 'Kehribar', 'is_theme_default' => false],
        '#047857' => ['label' => 'Zümrüt', 'is_theme_default' => false],
        '#1D4ED8' => ['label' => 'Çelik Mavi', 'is_theme_default' => false],
        '#BE123C' => ['label' => 'Vişne', 'is_theme_default' => false],
        '#57534E' => ['label' => 'Taş', 'is_theme_default' => false],
        '#4E5948' => ['label' => 'Kanvas Yeşili', 'is_theme_default' => true],
        '#865A3C' => ['label' => 'Espresso', 'is_theme_default' => true],
        '#C9A96E' => ['label' => 'Antik Altın', 'is_theme_default' => true],
        '#A44933' => ['label' => 'Kiremit', 'is_theme_default' => true],
        '#406B48' => ['label' => 'Defne', 'is_theme_default' => true],
        '#C62B24' => ['label' => 'Afiş Kırmızısı', 'is_theme_default' => true],
        '#A62C36' => ['label' => 'Kiraz', 'is_theme_default' => true],
        '#94445F' => ['label' => 'Gül Kurusu', 'is_theme_default' => true],
        '#236B85' => ['label' => 'Petrol Mavisi', 'is_theme_default' => true],
        '#792D3F' => ['label' => 'Bordo', 'is_theme_default' => true],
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

    /**
     * Whether the value is one of the ten theme-specified default colors
     * (as opposed to a legacy palette entry).
     */
    public static function isThemeDefaultColor(mixed $value): bool
    {
        return is_string($value)
            && isset(self::COLORS[strtoupper($value)])
            && self::COLORS[strtoupper($value)]['is_theme_default'];
    }

    public static function defaultPrimaryColor(string $themeKey): string
    {
        return self::THEMES[$themeKey]['default_primary_color'] ?? self::THEMES[self::THEME_MINIMAL]['default_primary_color'];
    }

    public static function defaultFontKey(string $themeKey): string
    {
        return self::THEMES[$themeKey]['default_font_key'] ?? self::THEMES[self::THEME_MINIMAL]['default_font_key'];
    }

    /**
     * Explicit backend design-variant slug for a theme key. Legacy keys keep
     * their stored value: minimal → canvas, cafe → espresso, premium → noir.
     * Unknown keys fall back to the default theme's variant.
     */
    public static function variantFor(string $themeKey): string
    {
        return self::THEMES[$themeKey]['variant'] ?? self::THEMES[self::THEME_MINIMAL]['variant'];
    }

    /**
     * Shared trusted menu view for every theme key. Never user input.
     */
    public static function viewFor(string $themeKey): string
    {
        return 'themes.menu';
    }

    /**
     * Code-owned public page view: a single backend-mapped Blade path for
     * every theme key — never user input.
     */
    public static function pageViewFor(string $themeKey): string
    {
        return 'themes.page';
    }

    public static function labelFor(string $themeKey): string
    {
        return self::THEMES[$themeKey]['label'] ?? self::THEMES[self::THEME_MINIMAL]['label'];
    }

    public static function fontStackFor(string $fontKey): string
    {
        return self::FONTS[$fontKey]['stack'] ?? self::FONTS[self::FONT_THEME]['stack'];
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
     * @return array<int, array{key: string, label: string, description: string, default_primary_color: string, default_font_key: string, variant: string, preview_image: string}>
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
                'variant' => $theme['variant'],
                'preview_image' => '/theme-previews/'.$theme['variant'].'.webp',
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
     * @return array<int, array{value: string, label: string, is_theme_default: bool}>
     */
    public static function colors(): array
    {
        $out = [];

        foreach (self::COLORS as $value => $color) {
            $out[] = ['value' => $value, 'label' => $color['label'], 'is_theme_default' => $color['is_theme_default']];
        }

        return $out;
    }
}
