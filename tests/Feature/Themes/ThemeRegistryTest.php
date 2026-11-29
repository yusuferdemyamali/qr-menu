<?php

namespace Tests\Feature\Themes;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use App\Modules\Themes\ThemeSettings;
use PHPUnit\Framework\TestCase;

/* Registry lane (TEST-ONLY, pure unit — no DB).
 * Contract: exactly ten themes (minimal/cafe/premium legacy keys preserved
 * in place as Canvas/Espresso/Noir + seven new keys), four fonts (theme
 * default + legacy sans/serif/rounded), sixteen colors (six legacy preserved
 * + ten theme defaults flagged is_theme_default); shared trusted views
 * themes.menu / themes.page; explicit variant slugs; local font stacks;
 * per-field safe fallback for corrupt stored or preview values. */
class ThemeRegistryTest extends TestCase
{
    /**
     * @return array<int, string>
     */
    private function expectedThemeKeys(): array
    {
        return ['minimal', 'cafe', 'premium', 'riviera', 'botanica', 'street', 'sakura', 'patisserie', 'azure', 'bistro'];
    }

    private function tenantWith(mixed $themeKey, mixed $settings): Tenant
    {
        return new Tenant([
            'name' => 'Test',
            'slug' => 'test-123',
            'theme_key' => $themeKey,
            'theme_settings' => $settings,
            'is_active' => true,
        ]);
    }

    public function test_catalog_has_ten_themes_four_fonts_and_sixteen_colors(): void
    {
        $themes = ThemeRegistry::themes();
        $this->assertCount(10, $themes);
        $this->assertSame($this->expectedThemeKeys(), array_column($themes, 'key'));

        foreach ($themes as $theme) {
            $this->assertSame(
                ['key', 'label', 'description', 'default_primary_color', 'default_font_key', 'variant', 'preview_image'],
                array_keys($theme)
            );
            $this->assertNotSame('', trim($theme['label']));
            $this->assertNotSame('', trim($theme['description']));
            $this->assertTrue(ThemeRegistry::isColor($theme['default_primary_color']));
            $this->assertTrue(ThemeRegistry::isFont($theme['default_font_key']));
            $this->assertSame('/theme-previews/'.$theme['variant'].'.webp', $theme['preview_image']);
        }

        $this->assertCount(4, ThemeRegistry::fonts());
        $this->assertSame(['theme', 'sans', 'serif', 'rounded'], array_column(ThemeRegistry::fonts(), 'key'));

        $this->assertCount(16, ThemeRegistry::colors());
    }

    public function test_legacy_theme_keys_survive_in_place_with_new_variants(): void
    {
        // Referential integrity: stored keys are untouched; only the display
        // identity moved (label + variant). No alias keys exist.
        $this->assertSame(['minimal', 'cafe', 'premium', 'riviera', 'botanica', 'street', 'sakura', 'patisserie', 'azure', 'bistro'], ThemeRegistry::themeKeys());
        $this->assertSame('minimal', ThemeRegistry::defaultTheme());

        $this->assertSame('canvas', ThemeRegistry::variantFor('minimal'));
        $this->assertSame('espresso', ThemeRegistry::variantFor('cafe'));
        $this->assertSame('noir', ThemeRegistry::variantFor('premium'));

        foreach (['riviera', 'botanica', 'street', 'sakura', 'patisserie', 'azure', 'bistro'] as $key) {
            $this->assertSame($key, ThemeRegistry::variantFor($key), "Theme {$key} maps to its own variant.");
        }

        $this->assertSame('canvas', ThemeRegistry::variantFor('evil'), 'Unknown keys fall back to the default variant.');

        $byKey = [];
        foreach (ThemeRegistry::themes() as $theme) {
            $byKey[$theme['key']] = $theme;
        }

        $this->assertSame('Canvas', $byKey['minimal']['label']);
        $this->assertSame('Espresso', $byKey['cafe']['label']);
        $this->assertSame('Noir', $byKey['premium']['label']);

        $this->assertSame('#4E5948', $byKey['minimal']['default_primary_color']);
        $this->assertSame('#865A3C', $byKey['cafe']['default_primary_color']);
        $this->assertSame('#C9A96E', $byKey['premium']['default_primary_color']);

        // Every theme default resolves through the theme font.
        foreach ($this->expectedThemeKeys() as $key) {
            $this->assertSame('theme', $byKey[$key]['default_font_key'], "Theme {$key} defaults to the theme font.");
        }
    }

    public function test_colors_preserve_legacy_six_and_flag_theme_defaults(): void
    {
        $colors = ThemeRegistry::colors();

        foreach ($colors as $entry) {
            $this->assertSame(['value', 'label', 'is_theme_default'], array_keys($entry));
            $this->assertNotSame('', trim($entry['label']));
        }

        $legacy = array_slice($colors, 0, 6);
        $this->assertSame(['#1F2937', '#92400E', '#047857', '#1D4ED8', '#BE123C', '#57534E'], array_column($legacy, 'value'));
        foreach ($legacy as $entry) {
            $this->assertFalse($entry['is_theme_default'], "Legacy color {$entry['value']} must not be flagged.");
        }

        $expectedDefaults = ['#4E5948', '#865A3C', '#C9A96E', '#A44933', '#406B48', '#C62B24', '#A62C36', '#94445F', '#236B85', '#792D3F'];
        $flagged = array_column(array_filter($colors, fn (array $c): bool => $c['is_theme_default']), 'value');
        $this->assertSame($expectedDefaults, $flagged);

        foreach ($expectedDefaults as $color) {
            $this->assertTrue(ThemeRegistry::isColor($color));
            $this->assertTrue(ThemeRegistry::isColor(strtolower($color)));
            $this->assertTrue(ThemeRegistry::isThemeDefaultColor($color));
            $this->assertSame($color, ThemeRegistry::normalizeColor(strtolower($color)));
        }

        $this->assertFalse(ThemeRegistry::isThemeDefaultColor('#1F2937'));
        $this->assertFalse(ThemeRegistry::isThemeDefaultColor('#FF0000'));
        $this->assertFalse(ThemeRegistry::isThemeDefaultColor(null));
    }

    public function test_allowlist_rejects_off_catalog_values(): void
    {
        $this->assertFalse(ThemeRegistry::isTheme('dark'));
        $this->assertFalse(ThemeRegistry::isTheme('canvas'), 'Variants are not keys; no alias keys exist.');
        $this->assertFalse(ThemeRegistry::isTheme('MINIMAL'));
        $this->assertFalse(ThemeRegistry::isTheme(null));
        $this->assertFalse(ThemeRegistry::isTheme(['minimal']));

        $this->assertFalse(ThemeRegistry::isFont('comic'));
        $this->assertFalse(ThemeRegistry::isFont(null));
        $this->assertTrue(ThemeRegistry::isFont('theme'));

        // Valid HEX shape but off the sixteen-color catalog.
        $this->assertFalse(ThemeRegistry::isColor('#FF0000'));
        // Malformed values.
        $this->assertFalse(ThemeRegistry::isColor('red'));
        $this->assertFalse(ThemeRegistry::isColor('#FFF'));
        $this->assertFalse(ThemeRegistry::isColor('#GGGGGG'));
        $this->assertFalse(ThemeRegistry::isColor('javascript:alert(1)'));
        $this->assertFalse(ThemeRegistry::isColor(null));
        $this->assertFalse(ThemeRegistry::isColor(['#1F2937']));

        // Catalog color in lowercase is accepted and normalized.
        $this->assertTrue(ThemeRegistry::isColor('#92400e'));
        $this->assertSame('#92400E', ThemeRegistry::normalizeColor('#92400e'));
    }

    public function test_shared_views_cover_every_theme_and_unknown_keys(): void
    {
        foreach ($this->expectedThemeKeys() as $key) {
            $this->assertSame('themes.menu', ThemeRegistry::viewFor($key));
            $this->assertSame('themes.page', ThemeRegistry::pageViewFor($key));
        }

        // Unknown keys never surface user input as a view name.
        $this->assertSame('themes.menu', ThemeRegistry::viewFor('evil'));
        $this->assertSame('themes.page', ThemeRegistry::pageViewFor('evil'));
    }

    public function test_font_stacks_are_local_system_stacks(): void
    {
        foreach (['theme', 'sans', 'serif', 'rounded'] as $font) {
            $stack = ThemeRegistry::fontStackFor($font);
            $this->assertNotSame('', trim($stack));
            $this->assertStringNotContainsString('http', $stack);
            $this->assertStringNotContainsString('url(', $stack);
        }

        $this->assertSame(ThemeRegistry::fontStackFor('theme'), ThemeRegistry::fontStackFor('evil'));
    }

    public function test_stored_settings_resolve_with_safe_defaults(): void
    {
        $resolved = ThemeSettings::resolve($this->tenantWith('minimal', []));
        $this->assertSame('minimal', $resolved['theme_key']);
        $this->assertSame(ThemeRegistry::defaultPrimaryColor('minimal'), $resolved['primary_color']);
        $this->assertSame('theme', $resolved['font_key']);

        // Legacy stored fonts and colors resolve exactly.
        $resolved = ThemeSettings::resolve($this->tenantWith('cafe', [
            'primary_color' => '#047857',
            'font_key' => 'serif',
        ]));
        $this->assertSame(['theme_key' => 'cafe', 'primary_color' => '#047857', 'font_key' => 'serif'], $resolved);

        $resolved = ThemeSettings::resolve($this->tenantWith('riviera', [
            'primary_color' => '#a44933',
            'font_key' => 'theme',
        ]));
        $this->assertSame(['theme_key' => 'riviera', 'primary_color' => '#A44933', 'font_key' => 'theme'], $resolved);
    }

    public function test_corrupt_stored_theme_and_settings_fall_back_safely(): void
    {
        $resolved = ThemeSettings::resolve($this->tenantWith('hacker-theme', [
            'primary_color' => '<script>alert(1)</script>',
            'font_key' => ['sans'],
            'evil' => 'x',
        ]));

        $this->assertSame(ThemeRegistry::defaultTheme(), $resolved['theme_key']);
        $this->assertTrue(ThemeRegistry::isColor($resolved['primary_color']));
        $this->assertTrue(ThemeRegistry::isFont($resolved['font_key']));

        // Non-array theme_settings (corrupt row) also falls back.
        $resolved = ThemeSettings::resolve($this->tenantWith('premium', 'not-an-array'));
        $this->assertSame('premium', $resolved['theme_key']);
        $this->assertSame(ThemeRegistry::defaultPrimaryColor('premium'), $resolved['primary_color']);
        $this->assertSame(ThemeRegistry::defaultFontKey('premium'), $resolved['font_key']);
    }

    public function test_preview_falls_back_per_field_to_saved_then_default(): void
    {
        $tenant = $this->tenantWith('minimal', ['primary_color' => '#047857', 'font_key' => 'serif']);

        // Fully valid override wins everywhere.
        $preview = ThemeSettings::forPreview($tenant, 'riviera', '#BE123C', 'sans');
        $this->assertSame(['theme_key' => 'riviera', 'primary_color' => '#BE123C', 'font_key' => 'sans'], $preview);

        // Bad theme key keeps the saved theme; other valid fields apply.
        $preview = ThemeSettings::forPreview($tenant, 'evil', '#BE123C', 'theme');
        $this->assertSame('minimal', $preview['theme_key']);
        $this->assertSame('#BE123C', $preview['primary_color']);
        $this->assertSame('theme', $preview['font_key']);

        // Hostile/array values fall back to the saved values (theme kept).
        $preview = ThemeSettings::forPreview($tenant, null, '<img src=x>', ['sans']);
        $this->assertSame('minimal', $preview['theme_key']);
        $this->assertSame('#047857', $preview['primary_color']);
        $this->assertSame('serif', $preview['font_key']);

        // Overridden theme with bad color/font uses the NEW theme defaults.
        $preview = ThemeSettings::forPreview($tenant, 'bistro', 'nope', null);
        $this->assertSame('bistro', $preview['theme_key']);
        $this->assertSame(ThemeRegistry::defaultPrimaryColor('bistro'), $preview['primary_color']);
        $this->assertSame('theme', $preview['font_key']);
    }

    public function test_theme_payload_shape(): void
    {
        $payload = ThemeSettings::themePayload([
            'theme_key' => 'cafe',
            'primary_color' => '#92400E',
            'font_key' => 'rounded',
        ]);

        $this->assertSame(
            ['key', 'label', 'variant', 'primary_color', 'font_key', 'font_stack', 'view', 'is_preview', 'is_custom_color'],
            array_keys($payload)
        );
        $this->assertSame('cafe', $payload['key']);
        $this->assertSame('espresso', $payload['variant']);
        $this->assertSame('#92400E', $payload['primary_color']);
        $this->assertSame('rounded', $payload['font_key']);
        $this->assertSame(ThemeRegistry::fontStackFor('rounded'), $payload['font_stack']);
        $this->assertSame('themes.menu', $payload['view']);
        $this->assertFalse($payload['is_preview']);
        // #92400E is a legacy override, not the Espresso default.
        $this->assertTrue($payload['is_custom_color']);

        $defaultPayload = ThemeSettings::themePayload([
            'theme_key' => 'riviera',
            'primary_color' => '#A44933',
            'font_key' => 'theme',
        ]);
        $this->assertSame('riviera', $defaultPayload['variant']);
        $this->assertFalse($defaultPayload['is_custom_color']);

        $preview = ThemeSettings::themePayload([
            'theme_key' => 'minimal',
            'primary_color' => '#4E5948',
            'font_key' => 'theme',
        ], true);
        $this->assertTrue($preview['is_preview']);
        $this->assertSame('canvas', $preview['variant']);
        $this->assertFalse($preview['is_custom_color']);
    }
}
