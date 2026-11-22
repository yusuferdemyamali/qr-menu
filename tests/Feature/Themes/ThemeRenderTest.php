<?php

declare(strict_types=1);

namespace Tests\Feature\Themes;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/* Phase 05 theme render lane (TEST-ONLY, public rendering focus).
 * Locked contract: public GET {slug}.BASE_DOMAIN/ renders Blade
 * 'public.menu' with $menu UNCHANGED (BusinessMenuReader array) and $theme
 * {key,label,primary_color,font_key,font_stack,view,is_preview};
 * view themes.{minimal,premium,cafe}.menu. Unknown stored values fall back
 * to safe defaults; public query strings never override the saved theme.
 * Minimal is list-weighted, premium is dark with a different card/grid
 * hierarchy, cafe is warm with large imagery: asserted via trusted view
 * names, data-theme markers, DOM semantics and pairwise-distinct HTML
 * (no overcoupled Tailwind class assertions). */
class ThemeRenderTest extends TestCase
{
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

    public function test_appearance_index_contract_and_save_flow(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');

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
        $this->assertSame($minimalEntry['default_primary_color'], $current['primary_color'], 'Fresh business uses the minimal default color.');
        $this->assertSame($minimalEntry['default_font_key'], $current['font_key'], 'Fresh business uses the minimal default font.');
        $this->assertContains($current['primary_color'], $colors, 'Resolved default color must be allowlisted.');
        $this->assertSame('/yonetim/gorunum/onizleme', $props['preview_url'] ?? null, 'Index must expose the preview URL.');

        $save = $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'premium',
            'primary_color' => $colors[0],
            'font_key' => 'serif',
        ]);
        $save->assertRedirect();
        $save->assertSessionHasNoErrors();
        $save->assertSessionHas('status', 'Görünüm kaydedildi.');

        $fresh = $made['tenant']->fresh();
        $this->assertSame('premium', $fresh->theme_key);
        $this->assertSame($colors[0], $fresh->theme_settings['primary_color'] ?? null);
        $this->assertSame('serif', $fresh->theme_settings['font_key'] ?? null);

        $again = $this->actingAs($made['owner'])->get($this->appearanceUrl('acme'))->assertOk();
        $saved = $this->catalogCurrent($this->themeProps($again));
        $this->assertSame('premium', $saved['theme_key']);
        $this->assertSame($colors[0], $saved['primary_color']);
        $this->assertSame('serif', $saved['font_key']);
    }

    public function test_each_theme_renders_locked_public_contract(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $strings = $this->seedRichMenu($made['tenant']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);

        $fonts = ['minimal' => 'sans', 'premium' => 'serif', 'cafe' => 'rounded'];
        $htmlByTheme = [];

        foreach (['minimal', 'premium', 'cafe'] as $themeKey) {
            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $color,
                'font_key' => $fonts[$themeKey],
            ])->assertRedirect()->assertSessionHasNoErrors();

            $readerMenu = $this->readerMenu($made['tenant']);

            $response = $this->publicMenuResponse('acme');
            $response->assertOk();
            $response->assertViewIs('public.menu');
            $response->assertViewHas('menu', function (array $menu) use ($readerMenu): bool {
                $this->assertEquals($readerMenu, $menu, '$menu must stay the BusinessMenuReader array.');

                return true;
            });
            $response->assertViewHas('theme', function (array $theme) use ($themeKey, $color, $fonts): bool {
                $this->assertSame(
                    ['key', 'label', 'primary_color', 'font_key', 'font_stack', 'view', 'is_preview'],
                    array_keys($theme),
                    '$theme must carry exactly the locked keys.'
                );
                $this->assertSame($themeKey, $theme['key']);
                $this->assertSame("themes.{$themeKey}.menu", $theme['view']);
                $this->assertSame($color, $theme['primary_color']);
                $this->assertSame($fonts[$themeKey], $theme['font_key']);
                $this->assertIsString($theme['label']);
                $this->assertNotSame('', trim($theme['label']));
                $this->assertIsString($theme['font_stack']);
                $this->assertNotSame('', trim($theme['font_stack']));
                $this->assertFalse($theme['is_preview']);

                return true;
            });

            $html = (string) $response->getContent();
            $businessName = (string) $made['tenant']->fresh()->name;
            $this->assertStringContainsString(
                'data-theme="'.$themeKey.'"',
                $html,
                "Theme {$themeKey} must stamp its data-theme marker."
            );
            $this->assertMatchesRegularExpression(
                '#<h1[^>]*>.*'.preg_quote(e($businessName), '#').'.*</h1>#s',
                $html,
                "Theme {$themeKey} must render the business name in an h1."
            );
            $this->assertStringNotContainsString('noindex', $html, 'Public pages must stay indexable.');

            $this->assertStringContainsString('--theme-primary: '.$color, $html, "Theme {$themeKey} must apply the saved color.");
            // Static trusted stacks keyed by body data-font (no dynamic
            // escaped stack inside <style>: &quot; would be invalid CSS).
            $fontStacks = ['sans' => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
                'serif' => 'Georgia, "Times New Roman", serif',
                'rounded' => 'ui-rounded, "SF Pro Rounded", "Segoe UI Rounded", system-ui, sans-serif',
            ];
            $font = $fonts[$themeKey];
            $this->assertStringContainsString('data-font="'.$font.'"', $html, "Theme {$themeKey} must select the saved font.");
            $this->assertStringContainsString(
                $fontStacks[$font],
                $html,
                "Theme {$themeKey} must ship the static stack for {$font}."
            );
            $this->assertStringContainsString('İçeriğe atla', $html, "Theme {$themeKey} must offer a skip link.");

            $layouts = ['minimal' => 'list', 'premium' => 'cards', 'cafe' => 'editorial'];
            $this->assertArrayHasKey($themeKey, $layouts);
            $this->assertStringContainsString('data-layout="'.$layouts[$themeKey].'"', $html);

            match (true) {
                $themeKey === 'minimal' => $this->assertTrue(
                    str_contains($html, 'divide-y'),
                    'Minimal must render a list-weighted layout.'
                ),
                $themeKey === 'premium' => $this->assertTrue(
                    str_contains($html, 'color-scheme: dark') && str_contains($html, 'sm:grid-cols-2'),
                    'Premium must render a dark card-grid layout.'
                ),
                $themeKey === 'cafe' => $this->assertTrue(
                    str_contains($html, '5 ürün') && str_contains($html, 'background-color: var(--theme-primary)'),
                    'Cafe must render a warm editorial layout with large imagery and a product count.'
                ),
            };
            $this->assertMatchesRegularExpression('#<h2[^>]*>.*Kahvaltı.*</h2>#s', $html);
            $this->assertStringContainsString('Menemen', $html);
            $this->assertStringContainsString('Tükendi', $html);
            $this->assertStringContainsString('1.250,00 ₺', $html);
            $this->assertStringContainsString((string) $readerMenu['business']['logo_url'], $html);
            $this->assertStringContainsString((string) $readerMenu['business']['cover_url'], $html);
            $this->assertStringContainsString((string) $strings['imageUrl'], $html, "Theme {$themeKey} must serve the stored product image URL.");

            $htmlByTheme[$themeKey] = $html;
        }

        $this->assertNotSame($htmlByTheme['minimal'], $htmlByTheme['premium']);
        $this->assertNotSame($htmlByTheme['minimal'], $htmlByTheme['cafe']);
        $this->assertNotSame($htmlByTheme['premium'], $htmlByTheme['cafe']);
    }

    public function test_all_themes_share_identical_menu_dto_and_content_rules(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $strings = $this->seedRichMenu($made['tenant']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);

        $menus = [];
        $htmls = [];

        foreach (['minimal', 'premium', 'cafe'] as $themeKey) {
            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $color,
                'font_key' => 'sans',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $response = $this->publicMenuResponse('acme')->assertOk();
            $menus[$themeKey] = $response->viewData('menu');
            $htmls[$themeKey] = (string) $response->getContent();
        }

        $this->assertEquals($menus['minimal'], $menus['premium']);
        $this->assertEquals($menus['minimal'], $menus['cafe']);

        foreach ($htmls as $themeKey => $html) {
            $this->assertStringContainsString('Menemen', $html, "Theme {$themeKey} must show visible products.");
            $this->assertStringContainsString('Görsel Ürün', $html, "Theme {$themeKey} must show the imaged product.");
            $this->assertStringContainsString((string) $strings['imageUrl'], $html, "Theme {$themeKey} must carry the identical stored image URL.");
            $this->assertStringContainsString($strings['longName'], $html, "Theme {$themeKey} must render long unbroken names.");
            $this->assertStringContainsString('Tükendi', $html, "Theme {$themeKey} must mark unavailable products.");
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

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);

        foreach (['minimal', 'premium', 'cafe'] as $themeKey) {
            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $color,
                'font_key' => 'sans',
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
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'premium',
            'primary_color' => $color,
            'font_key' => 'serif',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $response = $this->get($this->tenantHost('acme', '/?theme_key=minimal&primary_color=%23ffffff&font_key=sans'));
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('theme', function (array $theme) use ($color): bool {
            $this->assertSame('premium', $theme['key'], 'Public query must not override the saved theme.');
            $this->assertSame('themes.premium.menu', $theme['view']);
            $this->assertSame($color, $theme['primary_color']);
            $this->assertSame('serif', $theme['font_key']);

            return true;
        });

        $arrayQuery = $this->get($this->tenantHost('acme', '/?theme_key%5B%5D=minimal&font_key%5B%5D=sans'));
        $arrayQuery->assertOk();
        $arrayQuery->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame('premium', $theme['key'], 'Array query values must not override or break the menu.');

            return true;
        });
    }

    public function test_unknown_stored_theme_values_fall_back_to_safe_defaults(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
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
            $this->assertContains($theme['key'] ?? null, ['minimal', 'premium', 'cafe']);
            $this->assertSame('themes.'.$theme['key'].'.menu', $theme['view']);
            $this->assertMatchesRegularExpression('/^#[0-9a-fA-F]{6}$/', (string) ($theme['primary_color'] ?? ''));
            $this->assertContains($theme['font_key'] ?? null, ['sans', 'serif', 'rounded']);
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

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);

        $before = $this->snapshotContent($made['tenant']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'gece',
            'primary_color' => $color,
            'font_key' => 'sans',
        ])->assertSessionHasErrors(['theme_key']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'minimal',
            'primary_color' => '#GGGGGG',
            'font_key' => 'sans',
        ])->assertSessionHasErrors(['primary_color']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'minimal',
            'primary_color' => $color,
            'font_key' => 'comic-sans',
        ])->assertSessionHasErrors(['font_key']);

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => ['minimal'],
            'primary_color' => [$color],
            'font_key' => ['sans'],
        ])->assertSessionHasErrors(['theme_key', 'primary_color', 'font_key']);

        $this->assertEquals($before, $this->snapshotContent($made['tenant']), 'Rejected saves must not mutate anything.');
    }

    public function test_saving_themes_preserves_pages_and_blocks(): void
    {
        $this->requireThemeBackend();
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->seedRichMenu($made['tenant']);
        $this->seedSimplePage($made['tenant'], $made['owner']);

        $this->assertTrue(Schema::hasTable('pages'), 'Phase 06 pages table must exist.');
        $this->assertTrue(Schema::hasTable('page_blocks'), 'Phase 06 page_blocks table must exist.');

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);
        $before = $this->snapshotContent($made['tenant']);
        $this->assertNotEmpty($before['pages'] ?? [], 'Seeded page must be snapshotted.');
        $this->assertNotEmpty($before['blocks'] ?? [], 'Seeded blocks must be snapshotted.');

        foreach (['minimal', 'premium', 'cafe'] as $themeKey) {
            $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
                'theme_key' => $themeKey,
                'primary_color' => $color,
                'font_key' => 'sans',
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

        $this->assertSame('cafe', $made['tenant']->fresh()->theme_key);

        // The seeded page still renders under the final theme.
        $pageResponse = $this->get($this->tenantHost('acme', '/hakkimizda'))->assertOk();
        $pageResponse->assertViewIs('public.page');
        $this->assertStringContainsString('Hikayemiz', (string) $pageResponse->getContent());
    }
}
