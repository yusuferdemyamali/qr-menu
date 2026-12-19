<?php

declare(strict_types=1);

namespace Tests\Feature\Themes;

use App\Modules\Themes\ThemeRegistry;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Theme render lane (TEST-ONLY, public rendering focus).
 * Locked contract: public GET {slug}.BASE_DOMAIN/ renders Blade
 * 'public.menu' with $menu UNCHANGED (BusinessMenuReader array) and $theme
 * {key,label,variant,primary_color,font_key,font_stack,view,is_preview,
 * is_custom_color}; view is the shared trusted 'themes.menu' for every key,
 * body keeps the legacy data-theme key plus data-variant/data-font and an
 * optional data-custom-color marker. Unknown stored values fall back to safe
 * defaults; public query strings never override the saved theme. Layout and
 * styling details are the designers' lane: this file asserts markers,
 * content, security and tenant behavior, never per-variant CSS trivia. */
class ThemeRenderTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        MakesTenantRequests::setUp as private setUpTenantRequests;
    }
    use MakesThemeFixtures;

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    /**
     * @return array<string, string>
     */
    private function themeVariants(): array
    {
        return [
            'minimal' => 'canvas',
            'cafe' => 'espresso',
            'premium' => 'noir',
            'riviera' => 'riviera',
            'botanica' => 'botanica',
            'street' => 'street',
            'sakura' => 'sakura',
            'patisserie' => 'patisserie',
            'azure' => 'azure',
            'bistro' => 'bistro',
        ];
    }

    public function test_appearance_index_contract_and_save_flow(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $response = $this->actingAs($made['owner'])->get($this->appearanceUrl('acme'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('themes/index')
            ->where('tenant.slug', 'acme')
            ->where('owner.email', $made['owner']->email)
            ->has('themes')
            ->has('fonts')
            ->has('colors')
            ->has('current')
            ->has('preview_url')
            ->has('status'));

        $props = $this->themeProps($response);
        $this->catalogThemeKeys($props);
        $this->catalogFontKeys($props);
        $colors = $this->catalogColors($props);

        $current = $this->catalogCurrent($props);

        $minimalEntry = null;

        foreach ($props['themes'] as $entry) {
            if ($entry['key'] === 'minimal') {
                $minimalEntry = $entry;
            }
        }
        $this->assertNotNull($minimalEntry, 'Themes catalog must describe the minimal default.');

        $this->assertSame('minimal', $current['theme_key'], 'Fresh business defaults to minimal.');
        $this->assertSame('canvas', $minimalEntry['variant'], 'Minimal maps to the Canvas variant.');
        $this->assertSame('/theme-previews/canvas.webp', $minimalEntry['preview_image']);
        $this->assertSame($minimalEntry['default_primary_color'], $current['primary_color'], 'Fresh business uses the minimal default color.');
        $this->assertSame('theme', $current['font_key'], 'Fresh business uses the theme font.');
        $this->assertContains($current['primary_color'], $colors, 'Resolved default color must be allowlisted.');
        $this->assertSame('/yonetim/gorunum/onizleme', $props['preview_url'] ?? null, 'Index must expose the preview URL.');

        // Save a new theme with its own default color (not custom).
        $save = $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'riviera',
            'primary_color' => '#A44933',
            'font_key' => 'theme',
        ]);
        $save->assertRedirect();
        $save->assertSessionHasNoErrors();
        $save->assertSessionHas('status', 'Appearance saved.');

        $fresh = $made['tenant']->fresh();
        $this->assertSame('riviera', $fresh->theme_key);
        $this->assertSame('#A44933', $fresh->theme_settings['primary_color'] ?? null);
        $this->assertSame('theme', $fresh->theme_settings['font_key'] ?? null);

        $again = $this->actingAs($made['owner'])->get($this->appearanceUrl('acme'))->assertOk();
        $saved = $this->catalogCurrent($this->themeProps($again));
        $this->assertSame('riviera', $saved['theme_key']);
        $this->assertSame('#A44933', $saved['primary_color']);
        $this->assertSame('theme', $saved['font_key']);

        // A legacy palette override stores canonically and flags custom.
        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'premium',
            'primary_color' => '#be123c',
            'font_key' => 'serif',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $custom = $made['tenant']->fresh();
        $this->assertSame('premium', $custom->theme_key);
        $this->assertSame('#BE123C', $custom->theme_settings['primary_color'] ?? null, 'Custom color must store canonical uppercase.');
        $this->assertSame('serif', $custom->theme_settings['font_key'] ?? null, 'Legacy font choice must persist exactly.');

        $menuResponse = $this->publicMenuResponse('acme')->assertOk();
        $menuResponse->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame('noir', $theme['variant']);
            $this->assertTrue($theme['is_custom_color'], 'Legacy override must flag custom.');

            return true;
        });
        $this->assertStringContainsString('data-custom-color', (string) $menuResponse->getContent());
    }

    public function test_each_theme_renders_locked_public_contract(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $strings = $this->seedRichMenu($made['tenant']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        $htmlByTheme = [];

        foreach ($this->themeVariants() as $themeKey => $variant) {
            $defaultColor = $this->themeDefaultColor($themeKey);

            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $defaultColor,
                'font_key' => 'theme',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $readerMenu = $this->readerMenu($made['tenant']);

            $response = $this->publicMenuResponse('acme');
            $response->assertOk();
            $response->assertViewIs('public.menu');
            $response->assertViewHas('menu', function (array $menu) use ($readerMenu): bool {
                $this->assertEquals($readerMenu, $menu, '$menu must stay the BusinessMenuReader array.');

                return true;
            });
            $response->assertViewHas('theme', function (array $theme) use ($themeKey, $variant): bool {
                $this->assertThemePayload($theme, $themeKey, $variant, false);
                $this->assertFalse($theme['is_custom_color'], 'Theme default must not flag custom.');

                return true;
            });

            $html = (string) $response->getContent();
            $businessName = (string) $made['tenant']->fresh()->name;
            // Legacy key stays on the body; variant rides alongside.
            $this->assertStringContainsString('data-theme="'.$themeKey.'"', $html);
            $this->assertStringContainsString('data-variant="'.$variant.'"', $html);
            $this->assertStringContainsString('data-font="theme"', $html);
            $this->assertStringContainsString($defaultColor, $html, "Theme {$themeKey} must apply its default color.");
            $this->assertMatchesRegularExpression(
                '#<h1[^>]*>.*'.preg_quote(e($businessName), '#').'.*</h1>#s',
                $html,
                "Theme {$themeKey} must render the business name in an h1."
            );
            $this->assertStringNotContainsString('noindex', $html, 'Public pages must stay indexable.');
            $this->assertStringContainsString('Skip to content', $html, "Theme {$themeKey} must offer a skip link.");

            $this->assertMatchesRegularExpression('#<h2[^>]*>.*Kahvaltı.*</h2>#s', $html);
            $this->assertStringContainsString('Menemen', $html);
            $this->assertStringContainsString('Sold out', $html);
            $this->assertStringContainsString('1.250,00 ₺', $html);
            $this->assertStringContainsString((string) $readerMenu['business']['logo_url'], $html);
            $this->assertStringContainsString((string) $readerMenu['business']['cover_url'], $html);
            $this->assertStringContainsString((string) $strings['imageUrl'], $html, "Theme {$themeKey} must serve the stored product image URL.");

            $htmlByTheme[$themeKey] = $html;
        }

        $this->assertCount(10, array_unique($htmlByTheme), 'Every variant must render distinct markup.');
    }

    public function test_all_themes_share_identical_menu_dto_and_content_rules(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $strings = $this->seedRichMenu($made['tenant']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        $menus = [];
        $htmls = [];

        foreach ($this->themeVariants() as $themeKey => $variant) {
            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $this->themeDefaultColor($themeKey),
                'font_key' => 'theme',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $response = $this->publicMenuResponse('acme')->assertOk();
            $response->assertViewHas('theme', function (array $theme) use ($themeKey, $variant): bool {
                $this->assertThemePayload($theme, $themeKey, $variant, false);

                return true;
            });
            $menus[$themeKey] = $response->viewData('menu');
            $htmls[$themeKey] = (string) $response->getContent();
        }

        $first = $menus['minimal'];

        foreach ($menus as $themeKey => $menu) {
            $this->assertEquals($first, $menu, "Theme {$themeKey} must share the identical menu DTO.");
        }

        foreach ($htmls as $themeKey => $html) {
            $this->assertStringContainsString('Menemen', $html, "Theme {$themeKey} must show visible products.");
            $this->assertStringContainsString('Görsel Ürün', $html, "Theme {$themeKey} must show the imaged product.");
            $this->assertStringContainsString((string) $strings['imageUrl'], $html, "Theme {$themeKey} must carry the identical stored image URL.");
            $this->assertStringContainsString($strings['longName'], $html, "Theme {$themeKey} must render long unbroken names.");
            $this->assertStringContainsString('Sold out', $html, "Theme {$themeKey} must mark unavailable products.");
            $this->assertStringContainsString('99,90 ₺', $html);
            $this->assertStringNotContainsString('Saklı Ürün', $html, "Theme {$themeKey} must hide invisible products.");
            $this->assertStringNotContainsString('Gizli Kat', $html, "Theme {$themeKey} must hide invisible categories.");
            $this->assertStringNotContainsString('Gizli Kat Ürünü', $html);
            $this->assertStringNotContainsString('Boş Kat', $html, "Theme {$themeKey} must drop empty categories.");
            $this->assertStringNotContainsString('src=""', $html, "Theme {$themeKey} must not emit broken image tags.");
            $this->assertStringNotContainsString($strings['evilName'], $html, "Theme {$themeKey} must escape user content.");
            $this->assertStringNotContainsString('<b>kalın</b>', $html);
            $this->assertStringContainsString(e($strings['evilName']), $html);
            $this->assertStringContainsString(e($strings['evilDesc']), $html);
        }
    }

    public function test_empty_menu_holds_in_every_theme(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        foreach ($this->themeVariants() as $themeKey => $variant) {
            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $this->themeDefaultColor($themeKey),
                'font_key' => 'theme',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $response = $this->publicMenuResponse('acme')->assertOk();
            $response->assertViewIs('public.menu');
            $response->assertViewHas('menu', function (array $menu): bool {
                $this->assertSame([], $menu['categories'] ?? null);
                $this->assertTrue((bool) ($menu['is_empty'] ?? false));

                return true;
            });

            $html = (string) $response->getContent();
            $this->assertStringNotContainsString('Tükendi', $html, "Empty menu in {$themeKey} must show no markers.");
        }
    }

    public function test_public_query_parameters_never_override_saved_theme(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'sakura',
            'primary_color' => '#A62C36',
            'font_key' => 'theme',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $response = $this->get($this->tenantHost('acme', '/?theme_key=minimal&primary_color=%23ffffff&font_key=sans'));
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame('sakura', $theme['key'], 'Public query must not override the saved theme.');
            $this->assertSame('sakura', $theme['variant']);
            $this->assertSame('themes.menu', $theme['view']);
            $this->assertSame('#A62C36', $theme['primary_color']);
            $this->assertSame('theme', $theme['font_key']);

            return true;
        });

        $arrayQuery = $this->get($this->tenantHost('acme', '/?theme_key%5B%5D=minimal&font_key%5B%5D=sans'));
        $arrayQuery->assertOk();
        $arrayQuery->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame('sakura', $theme['key'], 'Array query values must not override or break the menu.');

            return true;
        });
    }

    public function test_unknown_stored_theme_values_fall_back_to_safe_defaults(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);

        $made['tenant']->update([
            'theme_key' => 'hayalet-tema',
            'theme_settings' => ['primary_color' => '#GGGGGG', 'font_key' => ['dizi']],
        ]);

        $response = $this->publicMenuResponse('acme');
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('theme', function (array $theme): bool {
            $this->assertContains($theme['key'] ?? null, array_keys($this->themeVariants()));
            $this->assertSame('themes.menu', $theme['view']);
            $this->assertMatchesRegularExpression('/^#[0-9a-fA-F]{6}$/', (string) ($theme['primary_color'] ?? ''));
            $this->assertContains($theme['font_key'] ?? null, ThemeRegistry::fontKeys());
            $this->assertFalse($theme['is_preview'] ?? true);

            return true;
        });
        $response->assertViewHas('menu', function (array $menu): bool {
            $this->assertSame('Menemen', $menu['categories'][0]['products'][0]['name'] ?? null);

            return true;
        });
    }

    public function test_invalid_save_values_are_rejected_without_mutation(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);

        $before = $this->snapshotContent($made['tenant']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'gece',
            'primary_color' => $color,
            'font_key' => 'theme',
        ])->assertSessionHasErrors(['theme_key']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'canvas',
            'primary_color' => $color,
            'font_key' => 'theme',
        ])->assertSessionHasErrors(['theme_key'], 'Variants are not keys; no alias keys exist.');

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'minimal',
            'primary_color' => '#GGGGGG',
            'font_key' => 'theme',
        ])->assertSessionHasErrors(['primary_color']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'minimal',
            'primary_color' => $color,
            'font_key' => 'comic-sans',
        ])->assertSessionHasErrors(['font_key']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => ['minimal'],
            'primary_color' => [$color],
            'font_key' => [['theme']],
        ])->assertSessionHasErrors(['theme_key', 'primary_color', 'font_key']);

        $this->assertEquals($before, $this->snapshotContent($made['tenant']), 'Rejected saves must not mutate anything.');
    }

    public function test_saving_themes_preserves_pages_and_blocks(): void
    {
        $this->requireThemeBackend();
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->seedRichMenu($made['tenant']);
        $this->seedSimplePage($made['tenant'], $made['owner']);

        $this->assertTrue(Schema::hasTable('pages'), 'Pages table must exist.');
        $this->assertTrue(Schema::hasTable('page_blocks'), 'Page_blocks table must exist.');

        $before = $this->snapshotContent($made['tenant']);
        $this->assertNotEmpty($before['pages'] ?? [], 'Seeded page must be snapshotted.');
        $this->assertNotEmpty($before['blocks'] ?? [], 'Seeded blocks must be snapshotted.');

        foreach ($this->themeVariants() as $themeKey => $variant) {
            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $this->themeDefaultColor($themeKey),
                'font_key' => 'theme',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $after = $this->snapshotContent($made['tenant']);

            $this->assertEquals($before['categories'], $after['categories'], "Saving {$themeKey} must not touch categories.");
            $this->assertEquals($before['products'], $after['products'], "Saving {$themeKey} must not touch products.");
            $this->assertEquals($before['pages'], $after['pages'], "Saving {$themeKey} must not touch pages.");
            $this->assertEquals($before['blocks'], $after['blocks'], "Saving {$themeKey} must not touch page blocks.");

            $beforeProfile = $before['tenant'];
            $afterProfile = $after['tenant'];
            unset($beforeProfile['theme_key'], $beforeProfile['theme_settings']);
            unset($afterProfile['theme_key'], $afterProfile['theme_settings']);
            $this->assertEquals($beforeProfile, $afterProfile, "Saving {$themeKey} must not touch non-theme tenant fields.");
        }

        $this->assertSame('bistro', $made['tenant']->fresh()->theme_key);

        // The seeded page still renders under the final theme via the shared
        // page view with the same locked payload contract.
        $pageResponse = $this->get($this->tenantHost('acme', '/hakkimizda'))->assertOk();
        $pageResponse->assertViewIs('public.page');
        $pageResponse->assertViewHas('pageView', 'themes.page');
        $pageResponse->assertViewHas('theme', function (array $theme): bool {
            $this->assertThemePayload($theme, 'bistro', 'bistro', false);

            return true;
        });
        $this->assertStringContainsString('Hikayemiz', (string) $pageResponse->getContent());
    }

    private function themeDefaultColor(string $themeKey): string
    {
        return [
            'minimal' => '#4E5948',
            'cafe' => '#865A3C',
            'premium' => '#C9A96E',
            'riviera' => '#A44933',
            'botanica' => '#406B48',
            'street' => '#C62B24',
            'sakura' => '#A62C36',
            'patisserie' => '#94445F',
            'azure' => '#236B85',
            'bistro' => '#792D3F',
        ][$themeKey];
    }
}
