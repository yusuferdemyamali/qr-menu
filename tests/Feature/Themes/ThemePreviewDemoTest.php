<?php

declare(strict_types=1);

namespace Tests\Feature\Themes;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeDemoMenu;
use App\Modules\Themes\ThemeRegistry;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/* Demo-preview lane (TEST-ONLY).
 * Locked contract: the owner live preview (/yonetim/gorunum/onizleme)
 * reuses MenuThemeRenderer::preview. When the tenant's real menu is empty,
 * the preview swaps in the synthetic ThemeDemoMenu (same
 * BusinessMenuReader::toArray shape, real business header, 24 demo products
 * in 6 categories) and flags is_demo_preview so Blade shows the
 * informational marker. The demo is never persisted (no category/product
 * rows), never mixed with real rows, and never served on the public QR
 * menu — the public path always renders the untouched reader array with
 * the empty state instead. */
class ThemePreviewDemoTest extends TestCase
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

    /**
     * @return list<string>
     */
    private function demoNames(): array
    {
        return [
            'Flat White',
            'Iced Latte',
            'Americano',
            'Turkish Coffee',
            'Classic Burger',
            'Margherita Pizza',
            'Sezar Salata',
            'Club Sandwich',
            'San Sebastian',
            'Çikolatalı Brownie',
            'Tiramisu',
            'Cheesecake',
            'Sucuk Menemen',
            'Avocado Toast',
            'Butter Croissant',
            'Granola Bowl',
            'Lemonade',
            'Fresh Orange Juice',
            'Iced Tea',
            'Chocolate Milkshake',
            'Truffle Fries',
            'Hummus & Pita',
            'Onion Rings',
            'Garlic Bread',
        ];
    }

    private function demoNotice(): string
    {
        return 'Önizleme için örnek menü gösteriliyor.';
    }

    public function test_empty_tenant_preview_shows_demo_with_notice_and_real_business_name(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $businessName = (string) $made['tenant']->fresh()->name;

        $before = $this->snapshotContent($made['tenant']);

        $response = $this->actingAs($made['owner'])
            ->withCookie('menuvilla_locale', 'tr')
            ->get($this->appearancePreviewUrl('acme', [
                'theme_key' => 'minimal',
                'primary_color' => '#1F2937',
                'font_key' => 'theme',
            ]));

        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('is_demo_preview', true);
        $response->assertViewHas('menu', function (array $menu) use ($made): bool {
            $readerBusiness = $this->readerMenu($made['tenant'])['business'];
            $business = [
                'name' => (string) ($readerBusiness['name'] ?? ''),
                'description' => is_string($readerBusiness['description'] ?? null) ? $readerBusiness['description'] : null,
                'slug' => (string) ($readerBusiness['slug'] ?? ''),
                'logo_url' => is_string($readerBusiness['logo_url'] ?? null) ? $readerBusiness['logo_url'] : null,
                'cover_url' => is_string($readerBusiness['cover_url'] ?? null) ? $readerBusiness['cover_url'] : null,
            ];
            $expected = ThemeDemoMenu::forBusiness($business, 'tr');
            $this->assertEquals($expected, $menu, 'Empty preview $menu must be the synthetic demo menu.');
            $this->assertFalse((bool) ($menu['is_empty'] ?? true));

            return true;
        });

        $html = (string) $response->getContent();

        foreach ($this->demoNames() as $name) {
            $this->assertStringContainsString(e($name), $html, "Demo product {$name} must render in the empty preview.");
        }

        $this->assertStringContainsString($this->demoNotice(), $html, 'Empty preview must carry the demo notice marker.');
        $this->assertStringContainsString(e($businessName), $html, 'Demo preview keeps the real business header.');
        $this->assertStringContainsString('Tükendi', $html, 'Demo preview exercises the sold-out marker.');
        $this->assertStringContainsString('135,00 ₺', $html);
        $this->assertStringContainsString('Espresso, tam yağlı süt.', $html);
        $this->assertStringContainsString('Süt ve süt ürünleri', $html);
        $response->assertViewHas('menu', function (array $menu): bool {
            $product = $menu['categories'][0]['products'][0];

            return $product['calories'] === '110.00'
                && $product['allergens'] === ['Süt ve süt ürünleri'];
        });
        $this->assertStringNotContainsString('Menü henüz hazır değil', $html, 'Demo preview replaces the empty state.');

        $this->assertEquals($before, $this->snapshotContent($made['tenant']), 'Demo preview must never persist rows.');
    }

    public function test_tenant_with_real_products_shows_no_demo_strings_or_notice(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');

        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $this->makeProduct($made['tenant'], $category, [
            'name' => 'Gerçek Menemen',
            'price' => '50.00',
            'ingredients' => 'Domates ve yumurta.',
            'allergens' => ['eggs'],
            'calories' => '0.00',
        ]);

        $response = $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
            'theme_key' => 'premium',
            'primary_color' => '#C9A96E',
            'font_key' => 'inter',
        ]));

        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('is_demo_preview', false);

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Gerçek Menemen', $html);
        $this->assertStringContainsString('Domates ve yumurta.', $html);
        $response->assertViewHas('menu', function (array $menu): bool {
            $product = $menu['categories'][0]['products'][0];

            return $product['calories'] === '0.00' && $product['allergens'] === ['Yumurta'];
        });

        foreach ($this->demoNames() as $name) {
            $this->assertStringNotContainsString($name, $html, "Demo product {$name} must never leak into a real preview.");
        }

        $this->assertStringNotContainsString($this->demoNotice(), $html, 'Real preview must not carry the demo notice.');
    }

    public function test_public_menu_of_empty_tenant_shows_empty_state_without_demo(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');

        $response = $this->withCookie('menuvilla_locale', 'tr')->get($this->tenantHost('acme', '/'));
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('menu', function (array $menu): bool {
            $this->assertSame([], $menu['categories'] ?? null);
            $this->assertTrue((bool) ($menu['is_empty'] ?? false));

            return true;
        });
        $response->assertViewHas('is_demo_preview', false);

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Menü henüz hazır değil', $html);

        foreach ($this->demoNames() as $name) {
            $this->assertStringNotContainsString($name, $html, "Demo product {$name} must never reach the public menu.");
        }

        $this->assertStringNotContainsString($this->demoNotice(), $html, 'Public menu must not carry the demo notice.');
        $this->assertStringNotContainsString('Tükendi', $html);
        $this->assertStringNotContainsString('Espresso, tam yağlı süt.', $html);
    }

    public function test_preview_never_creates_category_or_product_rows(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $tenant = $made['tenant'];

        $countRows = function () use ($tenant): array {
            $tenant->makeCurrent();

            try {
                return [Category::query()->count(), Product::query()->count()];
            } finally {
                Tenant::forgetCurrent();
            }
        };

        $this->assertSame([0, 0], $countRows());

        foreach (['minimal', 'premium', 'bistro'] as $themeKey) {
            $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
                'theme_key' => $themeKey,
                'primary_color' => '#1F2937',
                'font_key' => 'theme',
            ]))->assertOk();
        }

        $this->assertSame([0, 0], $countRows(), 'Demo preview must not create categories or products.');
        $this->assertSame('minimal', $tenant->fresh()->theme_key, 'Demo previews must not change the saved theme.');
    }

    public function test_all_themes_render_demo_for_empty_tenant(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');

        $this->assertCount(10, ThemeRegistry::themeKeys());

        foreach (ThemeRegistry::themeKeys() as $themeKey) {
            $response = $this->actingAs($made['owner'])
                ->withCookie('menuvilla_locale', 'tr')
                ->get($this->appearancePreviewUrl('acme', [
                    'theme_key' => $themeKey,
                    'primary_color' => '#1F2937',
                    'font_key' => 'theme',
                ]));

            $response->assertOk();
            $response->assertViewIs('public.menu');
            $response->assertViewHas('is_demo_preview', true);

            $html = (string) $response->getContent();
            $this->assertStringContainsString('data-theme="'.$themeKey.'"', $html, "Theme {$themeKey} must render the demo.");

            foreach ($this->demoNames() as $name) {
                $this->assertStringContainsString(e($name), $html, "Theme {$themeKey} must show demo product {$name}.");
            }

            $this->assertStringContainsString($this->demoNotice(), $html, "Theme {$themeKey} must carry the demo notice.");
        }

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Category::query()->count() + Product::query()->count(), 'Themed demo previews must not persist rows.');
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_demo_menu_shape_matches_reader_with_negative_ids(): void
    {
        $business = [
            'name' => 'Acme Kafe',
            'description' => null,
            'slug' => 'acme',
            'logo_url' => null,
            'cover_url' => null,
        ];

        $demo = ThemeDemoMenu::forBusiness($business, 'tr');

        $this->assertSame(['business', 'categories', 'is_empty'], array_keys($demo));
        $this->assertSame($business, $demo['business'], 'Demo keeps the real business header untouched.');
        $this->assertFalse($demo['is_empty']);

        $this->assertSame(['Kahveler', 'Ana Yemekler', 'Tatlılar', 'Kahvaltı', 'Soğuk İçecekler', 'Atıştırmalıklar'], array_column($demo['categories'], 'name'));

        $products = [];
        foreach ($demo['categories'] as $category) {
            $this->assertLessThan(0, $category['id'], 'Demo category ids are synthetic.');
            $this->assertCount(4, $category['products']);

            foreach ($category['products'] as $product) {
                $this->assertLessThan(0, $product['id'], 'Demo product ids are synthetic.');
                $products[] = $product['name'];
            }
        }

        $this->assertSame($this->demoNames(), $products);

        $tiramisu = $demo['categories'][2]['products'][2];
        $this->assertSame('Tiramisu', $tiramisu['name']);
        $this->assertFalse($tiramisu['is_available']);
        $this->assertSame('185.00', $tiramisu['price']);
        $this->assertSame('185,00 ₺', $tiramisu['price_formatted']);

        $flatWhite = $demo['categories'][0]['products'][0];
        $this->assertSame('/demo-assets/kahve.webp', $flatWhite['image_url']);
        $this->assertSame('/demo-assets/filtre.webp', $demo['categories'][0]['products'][1]['image_url']);
        $this->assertNull($demo['categories'][0]['products'][2]['image_url']);
        $this->assertSame('/demo-assets/tabak.webp', $demo['categories'][1]['products'][2]['image_url']);
        $this->assertSame('/demo-assets/kruvasan.webp', $demo['categories'][2]['products'][1]['image_url']);
    }
}
