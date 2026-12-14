<?php

declare(strict_types=1);

namespace Tests\Feature\Showcase;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/* Public live demo (base-domain /demo, Phase 03 showcase).
 * Locked contract: GET /demo renders the REAL public.menu Blade with the
 * synthetic ThemeDemoMenu Avlu dataset. Read-only (no category/product/
 * tenant rows), no auth, no session mutation. ?theme= accepts registry
 * keys only; anything else falls back to minimal/canvas without a 500.
 * Locale follows app()->getLocale() (en default, tr via cookie); no URL
 * prefix. Raw HTML already contains product names (readable with JS off). */
class DemoRouteTest extends TestCase
{
    use MakesTenantRequests;

    private function demoUrl(string $query = ''): string
    {
        return $this->baseHost().'/demo'.$query;
    }

    public function test_demo_renders_200_in_english_by_default(): void
    {
        $response = $this->get($this->demoUrl());

        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertSee('lang="en"', false);
        $response->assertSee('data-theme="minimal"', false);
        $response->assertSee('data-variant="canvas"', false);
        $response->assertSee('Coffees');
        $response->assertSee('135.00 ₺');
    }

    public function test_demo_renders_200_in_turkish(): void
    {
        $response = $this->withCookie('menuvilla_locale', 'tr')->get($this->demoUrl());

        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertSee('lang="tr"', false);
        $response->assertSee('Kahveler');
        $response->assertSee('135,00 ₺');
    }

    public function test_demo_renders_all_ten_themes_with_matching_variant(): void
    {
        $this->assertCount(10, ThemeRegistry::themeKeys());

        foreach (ThemeRegistry::themeKeys() as $themeKey) {
            $response = $this->get($this->demoUrl('?theme='.$themeKey));

            $response->assertOk();
            $response->assertViewIs('public.menu');

            $html = (string) $response->getContent();
            $this->assertStringContainsString(
                'data-variant="'.ThemeRegistry::variantFor($themeKey).'"',
                $html,
                "Theme {$themeKey} must render its own variant."
            );
            $this->assertStringContainsString('data-theme="'.$themeKey.'"', $html);
        }
    }

    public function test_demo_falls_back_to_minimal_for_unknown_theme(): void
    {
        foreach (['no-such-theme', 'MINIMAL', '', '<b>minimal</b>'] as $bad) {
            $response = $this->get($this->demoUrl('?theme='.urlencode((string) $bad)));

            $response->assertOk();
            $response->assertViewIs('public.menu');

            $html = (string) $response->getContent();
            $this->assertStringContainsString('data-theme="minimal"', $html);
            $this->assertStringContainsString('data-variant="canvas"', $html);
        }
    }

    public function test_demo_creates_no_database_rows(): void
    {
        $this->get($this->demoUrl())->assertOk();
        $this->get($this->demoUrl('?theme=bistro'))->assertOk();
        $this->withCookie('menuvilla_locale', 'tr')->get($this->demoUrl('?theme=nope'))->assertOk();

        $this->assertSame(0, Category::query()->count(), 'Demo must not create categories.');
        $this->assertSame(0, Product::query()->count(), 'Demo must not create products.');
        $this->assertSame(0, Tenant::query()->count(), 'Demo must not create tenants.');
    }

    public function test_unknown_host_behavior_is_unchanged(): void
    {
        $this->get('http://no-such-tenant.'.config('app.base_domain').'/')->assertNotFound();
    }

    public function test_demo_html_is_readable_without_javascript(): void
    {
        $html = (string) $this->get($this->demoUrl())->getContent();

        foreach (['Flat White', 'Iced Latte', 'Classic Burger', 'San Sebastian', 'Tiramisu'] as $name) {
            $this->assertStringContainsString(e($name), $html, "Demo must render {$name} server-side.");
        }
    }

    public function test_landing_gallery_links_to_the_live_demo(): void
    {
        $response = $this->get($this->baseHost().'/');

        $response->assertOk();
        $response->assertSee((string) route('demo'), false);
        $response->assertSee('Try the live demo');
    }
}
