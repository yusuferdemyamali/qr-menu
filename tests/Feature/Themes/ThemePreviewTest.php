<?php

declare(strict_types=1);

namespace Tests\Feature\Themes;

use App\Modules\Themes\ThemeRegistry;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Preview lane (TEST-ONLY).
 * Locked contract: GET /yonetim/gorunum/onizleme (owner only) renders the
 * SAME renderer entry (MenuThemeRenderer::preview → public.menu Blade with
 * the BusinessMenuReader array) with a $theme override from flat
 * theme_key/primary_color/font_key query params. The backend returns
 * response($view, 200, $headers), so the View stays the response original:
 * strict assertViewIs/assertViewHas assertions apply AND DOM/data-marker
 * parity is asserted via the rendered HTML. Invalid or array params fall
 * back per field silently with no persistence and no 500. Headers are
 * exactly Cache-Control private/no-store, X-Robots-Tag noindex,
 * X-Frame-Options SAMEORIGIN. Unknown/foreign IDs in the query are ignored
 * safely and never leak another tenant's content. */
class ThemePreviewTest extends TestCase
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

    /**
     * Every visible reader row must surface in the preview HTML with the
     * exact stored URLs; hidden rows and raw hostile markup must not.
     *
     * @param  array{business: array<string, mixed>, categories: array<int, array<string, mixed>>, is_empty: bool}  $readerMenu
     * @param  array<string, mixed>  $strings
     */
    private function assertPreviewContent(string $html, array $readerMenu, array $strings, string $expectedThemeKey, string $expectedVariant): void
    {
        $this->assertStringContainsString('data-theme="'.$expectedThemeKey.'"', $html);
        $this->assertStringContainsString('data-variant="'.$expectedVariant.'"', $html);
        $this->assertStringContainsString('noindex, nofollow', $html, 'Preview must stay out of indexes.');

        foreach ($readerMenu['categories'] as $category) {
            // Blade escapes output: benign names match raw, hostile markup
            // matches only in its escaped form (raw absence asserted below).
            $this->assertStringContainsString(e((string) $category['name']), $html);

            foreach ($category['products'] as $product) {
                $this->assertStringContainsString(e((string) $product['name']), $html);
                $this->assertStringContainsString((string) $product['price_formatted'], $html);

                if (is_string($product['image_url']) && $product['image_url'] !== '') {
                    $this->assertStringContainsString($product['image_url'], $html);
                }
            }
        }

        $this->assertStringContainsString('Sold out', $html);
        $this->assertStringContainsString((string) $strings['imageUrl'], $html);
        $this->assertStringContainsString(e((string) $strings['evilName']), $html);
        $this->assertStringContainsString(e((string) $strings['evilDesc']), $html);
        $this->assertStringNotContainsString((string) $strings['evilName'], $html);
        $this->assertStringNotContainsString('<b>kalın</b>', $html);
        $this->assertStringNotContainsString('Saklı Ürün', $html);
        $this->assertStringNotContainsString('Gizli Kat', $html);
        $this->assertStringNotContainsString('Boş Kat', $html);
        $this->assertStringNotContainsString('src=""', $html);
    }

    public function test_preview_uses_real_renderer_with_override_and_no_persistence(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $strings = $this->seedRichMenu($made['tenant']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);
        $before = $this->snapshotContent($made['tenant']);
        $readerMenu = $this->readerMenu($made['tenant']);

        $response = $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
            'theme_key' => 'noir',
            'primary_color' => $color,
            'font_key' => 'serif',
        ]));
        // 'noir' is a variant, not a key: falls back to the saved theme.
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame('minimal', $theme['key']);
            $this->assertSame('canvas', $theme['variant']);

            return true;
        });

        $response = $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
            'theme_key' => 'premium',
            'primary_color' => $color,
            'font_key' => 'serif',
        ]));
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('menu', function (array $menu) use ($readerMenu): bool {
            $this->assertEquals($readerMenu, $menu, 'Preview $menu must be the BusinessMenuReader array.');

            return true;
        });
        $response->assertViewHas('theme', function (array $theme) use ($color): bool {
            $this->assertThemePayload($theme, 'premium', 'noir', true);
            $this->assertSame($color, $theme['primary_color']);
            $this->assertSame('serif', $theme['font_key']);
            $this->assertIsString($theme['font_stack']);
            $this->assertNotSame('', trim($theme['font_stack']));

            return true;
        });
        $response->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        // Symfony normalizes directive order, so both directives are
        // asserted individually rather than as an ordered string.
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl, 'Preview must not be shared-cached.');
        $this->assertStringContainsString('no-store', $cacheControl, 'Preview must not be stored.');
        $response->assertHeader('X-Robots-Tag', 'noindex');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $html = (string) $response->getContent();
        $this->assertPreviewContent($html, $readerMenu, $strings, 'premium', 'noir');
        $this->assertStringContainsString((string) $readerMenu['business']['logo_url'], $html);
        $this->assertStringContainsString((string) $readerMenu['business']['cover_url'], $html);

        $this->assertEquals($before, $this->snapshotContent($made['tenant']), 'Preview must never persist.');
    }

    public function test_preview_parity_across_all_themes_without_saving(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $strings = $this->seedRichMenu($made['tenant']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        ['props' => $props] = $this->appearanceCatalog($made['tenant'], $made['owner']);
        $colors = $this->catalogColors($props);
        $readerMenu = $this->readerMenu($made['tenant']);

        $i = 0;

        foreach ($this->themeVariants() as $themeKey => $variant) {
            $response = $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
                'theme_key' => $themeKey,
                'primary_color' => $colors[$i % count($colors)],
                'font_key' => 'theme',
            ]))->assertOk();

            $response->assertViewIs('public.menu');
            $response->assertViewHas('menu', function (array $menu) use ($readerMenu): bool {
                $this->assertEquals($readerMenu, $menu);

                return true;
            });
            $response->assertViewHas('theme', function (array $theme) use ($themeKey, $variant, $colors, $i): bool {
                $this->assertThemePayload($theme, $themeKey, $variant, true);
                $this->assertSame($colors[$i % count($colors)], $theme['primary_color']);
                $this->assertSame('theme', $theme['font_key']);

                return true;
            });

            $this->assertPreviewContent((string) $response->getContent(), $readerMenu, $strings, $themeKey, $variant);
            $i++;
        }

        $this->assertSame('minimal', $made['tenant']->fresh()->theme_key, 'Previews must not change the saved theme.');
    }

    /**
     * Regression: every cross-theme font must render on a theme that does
     * not import it (street only bundles Barlow Condensed + Inter). Missing
     * Vite entries used to 500 here instead of loading the font stylesheet.
     */
    public function test_preview_renders_every_cross_theme_font_on_street(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->seedRichMenu($made['tenant']);

        $generic = ['theme', 'sans', 'serif', 'rounded'];
        $familyKeys = array_values(array_diff(ThemeRegistry::fontKeys(), $generic));
        $this->assertNotEmpty($familyKeys, 'Collection font families must exist.');

        foreach ($familyKeys as $fontKey) {
            $response = $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
                'theme_key' => 'street',
                'primary_color' => '#C62B24',
                'font_key' => $fontKey,
            ]))->assertOk();

            $html = (string) $response->getContent();
            $this->assertStringContainsString('data-font="'.$fontKey.'"', $html, "Font {$fontKey} must stamp its marker.");
            $response->assertViewHas('theme', function (array $theme) use ($fontKey): bool {
                $this->assertSame('theme-fonts/'.$fontKey.'.css', $theme['font_css']);

                return true;
            });
        }
    }

    public function test_preview_invalid_and_array_params_fall_back_without_persisting(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $strings = $this->seedRichMenu($made['tenant']);

        $this->appearanceCatalog($made['tenant'], $made['owner']);
        $before = $this->snapshotContent($made['tenant']);
        $readerMenu = $this->readerMenu($made['tenant']);

        // All three fields hostile on a fresh tenant: every field falls back
        // to the saved resolved triple, never 500s, never persists.
        $saved = $this->catalogCurrent($this->themeProps(
            $this->actingAs($made['owner'])->get($this->appearanceUrl('acme'))->assertOk()
        ));

        $invalid = $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
            'theme_key' => 'gece-yarisi',
            'primary_color' => '#GGGGGG',
            'font_key' => 'comic-sans',
        ]));
        $invalid->assertOk();
        $invalid->assertViewIs('public.menu');
        $invalid->assertViewHas('theme', function (array $theme) use ($saved): bool {
            $this->assertSame($saved['theme_key'], $theme['key'], 'Invalid theme falls back to the saved theme.');
            $this->assertSame('themes.menu', $theme['view']);
            $this->assertSame($saved['primary_color'], $theme['primary_color'], 'Invalid color falls back to the saved color.');
            $this->assertSame($saved['font_key'], $theme['font_key'], 'Invalid font falls back to the saved font.');
            $this->assertTrue($theme['is_preview']);

            return true;
        });
        $this->assertPreviewContent((string) $invalid->getContent(), $readerMenu, $strings, $saved['theme_key'], 'canvas');

        $arrayed = $this->actingAs($made['owner'])->get(
            $this->tenantHost('acme', '/yonetim/gorunum/onizleme?theme_key%5B%5D=premium&primary_color%5B%5D=%231F2937&font_key%5B%5D=serif')
        );
        $arrayed->assertOk();
        $arrayed->assertViewIs('public.menu');
        $arrayed->assertViewHas('theme', function (array $theme) use ($saved): bool {
            $this->assertSame($saved['theme_key'], $theme['key'], 'Array params fall back to the saved theme.');
            $this->assertSame($saved['primary_color'], $theme['primary_color']);
            $this->assertSame($saved['font_key'], $theme['font_key']);
            $this->assertTrue($theme['is_preview']);

            return true;
        });
        $this->assertPreviewContent((string) $arrayed->getContent(), $readerMenu, $strings, $saved['theme_key'], 'canvas');

        $this->assertEquals($before, $this->snapshotContent($made['tenant']), 'Invalid previews must not persist.');
    }

    public function test_preview_ignores_foreign_ids_without_leaking(): void
    {
        $this->requireThemeBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $catA = $this->makeCategory($madeA['tenant'], ['name' => 'A Kat']);
        $this->makeProduct($madeA['tenant'], $catA, ['name' => 'A Özel Ürün']);

        $catB = $this->makeCategory($madeB['tenant'], ['name' => 'B Kat']);
        $prodB = $this->makeProduct($madeB['tenant'], $catB, ['name' => 'B Özel Ürün']);

        ['color' => $color] = $this->appearanceCatalog($madeA['tenant'], $madeA['owner']);

        $response = $this->actingAs($madeA['owner'])->get($this->appearancePreviewUrl('acme', [
            'theme_key' => 'azure',
            'primary_color' => $color,
            'font_key' => 'theme',
            'category_id' => $catB->getKey(),
            'product_id' => $prodB->getKey(),
        ]));
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('theme', function (array $theme) use ($color): bool {
            $this->assertThemePayload($theme, 'azure', 'azure', true);
            $this->assertSame($color, $theme['primary_color']);
            $this->assertSame('theme', $theme['font_key']);

            return true;
        });
        $response->assertViewHas('menu', function (array $menu): bool {
            $this->assertSame('A Kat', $menu['categories'][0]['name'] ?? null);
            $this->assertSame('A Özel Ürün', $menu['categories'][0]['products'][0]['name'] ?? null);

            return true;
        });

        $html = (string) $response->getContent();
        $this->assertStringContainsString('data-theme="azure"', $html);
        $this->assertStringContainsString('data-variant="azure"', $html);
        $this->assertStringContainsString('A Özel Ürün', $html);
        $this->assertStringNotContainsString('B Özel Ürün', $html, 'Preview must never leak another tenant.');
        $this->assertStringNotContainsString('B Kat', $html);
    }

    public function test_guest_cannot_preview(): void
    {
        $this->requireThemeBackend();
        $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->get($this->appearancePreviewUrl('acme', ['theme_key' => 'premium']))
            ->assertRedirect($this->loginUrl('acme'));
    }
}
