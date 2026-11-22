<?php

namespace Tests\Feature\Themes;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use App\Modules\Themes\ThemeSettings;
use PHPUnit\Framework\TestCase;

/* Phase 05 registry lane (TEST-ONLY, pure unit — no DB).
 * Contract: exactly minimal/premium/cafe themes, sans/serif/rounded
 * fonts, six HEX colors; trusted view map; system font stacks; per-field
 * safe fallback for corrupt stored or preview values. */
class ThemeRegistryTest extends TestCase
{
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

    public function test_catalog_has_three_themes_fonts_and_six_colors(): void
    {
        $themes = ThemeRegistry::themes();
        $this->assertCount(3, $themes);
        $this->assertSame(['minimal', 'premium', 'cafe'], array_column($themes, 'key'));

        foreach ($themes as $theme) {
            $this->assertArrayHasKey('label', $theme);
            $this->assertArrayHasKey('description', $theme);
            $this->assertTrue(ThemeRegistry::isColor($theme['default_primary_color']));
            $this->assertTrue(ThemeRegistry::isFont($theme['default_font_key']));
        }

        $this->assertCount(3, ThemeRegistry::fonts());
        $this->assertSame(['sans', 'serif', 'rounded'], array_column(ThemeRegistry::fonts(), 'key'));

        $this->assertCount(6, ThemeRegistry::colors());
    }

    public function test_allowlist_rejects_off_catalog_values(): void
    {
        $this->assertFalse(ThemeRegistry::isTheme('dark'));
        $this->assertFalse(ThemeRegistry::isTheme('MINIMAL'));
        $this->assertFalse(ThemeRegistry::isTheme(null));
        $this->assertFalse(ThemeRegistry::isTheme(['minimal']));

        $this->assertFalse(ThemeRegistry::isFont('comic'));
        $this->assertFalse(ThemeRegistry::isFont(null));

        // Valid HEX shape but off the six-color catalog.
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

    public function test_view_map_points_at_trusted_theme_views(): void
    {
        $this->assertSame('themes.minimal.menu', ThemeRegistry::viewFor('minimal'));
        $this->assertSame('themes.premium.menu', ThemeRegistry::viewFor('premium'));
        $this->assertSame('themes.cafe.menu', ThemeRegistry::viewFor('cafe'));
        // Unknown keys never surface user input as a view name.
        $this->assertSame('themes.minimal.menu', ThemeRegistry::viewFor('evil'));
    }

    public function test_font_stacks_are_local_system_stacks(): void
    {
        foreach (['sans', 'serif', 'rounded'] as $font) {
            $stack = ThemeRegistry::fontStackFor($font);
            $this->assertStringNotContainsString('http', $stack);
            $this->assertStringNotContainsString('url(', $stack);
        }

        $this->assertSame(ThemeRegistry::fontStackFor('sans'), ThemeRegistry::fontStackFor('evil'));
    }

    public function test_stored_settings_resolve_with_safe_defaults(): void
    {
        $resolved = ThemeSettings::resolve($this->tenantWith('minimal', []));
        $this->assertSame('minimal', $resolved['theme_key']);
        $this->assertSame(ThemeRegistry::defaultPrimaryColor('minimal'), $resolved['primary_color']);
        $this->assertSame(ThemeRegistry::defaultFontKey('minimal'), $resolved['font_key']);

        $resolved = ThemeSettings::resolve($this->tenantWith('cafe', [
            'primary_color' => '#047857',
            'font_key' => 'serif',
        ]));
        $this->assertSame(['theme_key' => 'cafe', 'primary_color' => '#047857', 'font_key' => 'serif'], $resolved);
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
        $preview = ThemeSettings::forPreview($tenant, 'cafe', '#BE123C', 'sans');
        $this->assertSame(['theme_key' => 'cafe', 'primary_color' => '#BE123C', 'font_key' => 'sans'], $preview);

        // Bad theme key keeps the saved theme; other valid fields apply.
        $preview = ThemeSettings::forPreview($tenant, 'evil', '#BE123C', 'sans');
        $this->assertSame('minimal', $preview['theme_key']);
        $this->assertSame('#BE123C', $preview['primary_color']);

        // Hostile/array values fall back to the saved values (theme kept).
        $preview = ThemeSettings::forPreview($tenant, null, '<img src=x>', ['sans']);
        $this->assertSame('minimal', $preview['theme_key']);
        $this->assertSame('#047857', $preview['primary_color']);
        $this->assertSame('serif', $preview['font_key']);

        // Overridden theme with bad color/font uses the NEW theme defaults.
        $preview = ThemeSettings::forPreview($tenant, 'premium', 'nope', null);
        $this->assertSame('premium', $preview['theme_key']);
        $this->assertSame(ThemeRegistry::defaultPrimaryColor('premium'), $preview['primary_color']);
        $this->assertSame(ThemeRegistry::defaultFontKey('premium'), $preview['font_key']);
    }

    public function test_theme_payload_shape(): void
    {
        $payload = ThemeSettings::themePayload([
            'theme_key' => 'cafe',
            'primary_color' => '#92400E',
            'font_key' => 'rounded',
        ]);

        $this->assertSame('cafe', $payload['key']);
        $this->assertSame('#92400E', $payload['primary_color']);
        $this->assertSame('rounded', $payload['font_key']);
        $this->assertSame(ThemeRegistry::fontStackFor('rounded'), $payload['font_stack']);
        $this->assertSame('themes.cafe.menu', $payload['view']);
        $this->assertFalse($payload['is_preview']);

        $preview = ThemeSettings::themePayload([
            'theme_key' => 'cafe',
            'primary_color' => '#92400E',
            'font_key' => 'rounded',
        ], true);
        $this->assertTrue($preview['is_preview']);
    }
}
