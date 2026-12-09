<?php

declare(strict_types=1);

namespace Tests\Feature\Menu;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/* Phase 04 public menu lane (TEST-ONLY, SSR focus).
 * Contract: GET {slug}.BASE_DOMAIN/ renders Blade 'public.menu' with $menu
 * ARRAY business{name,description,slug,logo_url,cover_url},
 * categories[{id,name,products[{id,name,description,price,price_formatted,
 * image_url,is_available}]}], is_empty. Visible categories + visible products
 * only, ordered by sort_order,id; no empty categories; 'Tükendi' for
 * unavailable; Turkish price `1.250,00 ₺`; no demo entries when empty;
 * escaped user content; semantic meta/title; no React/Inertia; no caching
 * (mutations reflect immediately); query count constant as the menu grows. */
class PublicMenuTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    private function requireMenuBackend(): void
    {
        $this->assertTrue(class_exists(Category::class), 'Category model '.Category::class.' is missing.');
        $this->assertTrue(class_exists(Product::class), 'Product model '.Product::class.' is missing.');
        $this->assertTrue(
            Schema::hasTable('categories') && Schema::hasTable('products'),
            'categories/products tables are not migrated.'
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCategory(Tenant $tenant, array $overrides = []): Category
    {
        $tenant->makeCurrent();

        try {
            /** @var Category $category */
            $category = Category::query()->create(array_merge([
                'name' => 'Kategori',
                'sort_order' => 0,
                'is_visible' => true,
            ], $overrides));

            return $category;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeProduct(Tenant $tenant, Category $category, array $overrides = []): Product
    {
        $tenant->makeCurrent();

        try {
            /** @var Product $product */
            $product = Product::query()->create(array_merge([
                'category_id' => $category->getKey(),
                'name' => 'Ürün',
                'description' => null,
                'price' => '10.00',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ], $overrides));

            return $product;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    // ------------------------------------------------------------------
    // Blade view + $menu array contract.
    // ------------------------------------------------------------------

    public function test_public_menu_renders_blade_with_menu_array_shape(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $product = $this->makeProduct($made['tenant'], $category, [
            'name' => 'Menemen',
            'description' => 'Lezzetli',
            'price' => '1250.00',
        ]);

        $response = $this->get($this->tenantHost('acme', '/'));
        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('menu', function (array $menu) use ($made, $category, $product): bool {
            /** @var array<string, mixed> $business */
            $business = $menu['business'] ?? [];
            $this->assertSame($made['tenant']->name, $business['name'] ?? null);
            $this->assertSame('acme', $business['slug'] ?? null);
            $this->assertArrayHasKey('description', $business);
            $this->assertArrayHasKey('logo_url', $business);
            $this->assertArrayHasKey('cover_url', $business);

            /** @var array<int, array<string, mixed>> $categories */
            $categories = $menu['categories'] ?? [];
            $this->assertCount(1, $categories);
            $this->assertSame($category->getKey(), $categories[0]['id'] ?? null);
            $this->assertSame('Kahvaltı', $categories[0]['name'] ?? null);

            /** @var array<int, array<string, mixed>> $products */
            $products = $categories[0]['products'] ?? [];
            $this->assertCount(1, $products);
            $this->assertSame($product->getKey(), $products[0]['id'] ?? null);
            $this->assertSame('Menemen', $products[0]['name'] ?? null);
            $this->assertSame('Lezzetli', $products[0]['description'] ?? null);
            $this->assertSame('1250.00', (string) ($products[0]['price'] ?? ''));
            $this->assertSame('1.250,00 ₺', $products[0]['price_formatted'] ?? null);
            $this->assertArrayHasKey('image_url', $products[0]);
            $this->assertTrue((bool) ($products[0]['is_available'] ?? false));

            $this->assertFalse((bool) ($menu['is_empty'] ?? true));

            return true;
        });
    }

    public function test_public_menu_is_real_ssr_html_without_react_or_inertia(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Ssr Kategori']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Ssr Ürün', 'price' => '25.50']);

        $response = $this->get($this->tenantHost('acme', '/'));
        $response->assertOk();
        $response->assertHeaderMissing('X-Inertia');

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Ssr Kategori', $html, 'SSR HTML must contain content without JS.');
        $this->assertStringContainsString('Ssr Ürün', $html);
        $this->assertStringContainsString('25,50 ₺', $html);
        $this->assertStringNotContainsString('data-page', $html, 'Public menu must not be an Inertia app.');
        $this->assertStringNotContainsString('__APP__', $html);
    }

    public function test_public_menu_has_semantic_meta_and_title(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $made['tenant']->update(['name' => 'Acme Kahvaltı Salonu', 'description' => 'Güzel kahvaltı']);
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);

        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();

        $this->assertStringContainsString('<title>', $html);
        $this->assertStringContainsString('Acme Kahvaltı Salonu', $html);
        $this->assertStringContainsString('<meta name="description"', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>.*Acme Kahvaltı Salonu.*</h1>#s', $html);
        $this->assertMatchesRegularExpression('#<h2[^>]*>.*Kahvaltı.*</h2>#s', $html);
    }

    // ------------------------------------------------------------------
    // Visibility rules.
    // ------------------------------------------------------------------

    public function test_hidden_categories_products_and_empty_categories_stay_hidden(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');

        $visible = $this->makeCategory($made['tenant'], ['name' => 'Görünür Kat', 'sort_order' => 0]);
        $hiddenCat = $this->makeCategory($made['tenant'], ['name' => 'Gizli Kat', 'is_visible' => false, 'sort_order' => 1]);
        $emptyCat = $this->makeCategory($made['tenant'], ['name' => 'Boş Kat', 'sort_order' => 2]);

        $this->makeProduct($made['tenant'], $visible, ['name' => 'Açık Ürün']);
        $this->makeProduct($made['tenant'], $visible, ['name' => 'Saklı Ürün', 'is_visible' => false]);
        $this->makeProduct($made['tenant'], $hiddenCat, ['name' => 'Gizli Kat Ürünü']);

        $response = $this->get($this->tenantHost('acme', '/'));
        $response->assertOk();
        $response->assertViewHas('menu', function (array $menu): bool {
            /** @var array<int, array<string, mixed>> $categories */
            $categories = $menu['categories'] ?? [];
            $this->assertCount(1, $categories);
            $this->assertSame('Görünür Kat', $categories[0]['name'] ?? null);

            /** @var array<int, array<string, mixed>> $products */
            $products = $categories[0]['products'] ?? [];
            $this->assertCount(1, $products);
            $this->assertSame('Açık Ürün', $products[0]['name'] ?? null);

            return true;
        });

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Açık Ürün', $html);
        $this->assertStringNotContainsString('Saklı Ürün', $html);
        $this->assertStringNotContainsString('Gizli Kat', $html);
        $this->assertStringNotContainsString('Boş Kat', $html);
    }

    public function test_unavailable_product_shows_tukendi_marker(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Ana Yemek']);
        $this->makeProduct($made['tenant'], $category, [
            'name' => 'Tükenen Dürüm',
            'price' => '99.90',
            'is_available' => false,
        ]);

        $response = $this->get($this->tenantHost('acme', '/'));
        $response->assertOk();
        $response->assertViewHas('menu', function (array $menu): bool {
            /** @var array<int, array<string, mixed>> $categories */
            $categories = $menu['categories'] ?? [];
            /** @var array<int, array<string, mixed>> $products */
            $products = $categories[0]['products'] ?? [];
            $this->assertCount(1, $products);
            $this->assertFalse((bool) $products[0]['is_available']);

            return true;
        });

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Tükenen Dürüm', $html);
        $this->assertStringContainsString('Sold out', $html);
        $this->assertStringContainsString('99,90 ₺', $html);
    }

    public function test_other_tenant_products_never_appear_in_public_menu(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $catA = $this->makeCategory($madeA['tenant'], ['name' => 'A Kat']);
        $catB = $this->makeCategory($madeB['tenant'], ['name' => 'B Kat']);
        $this->makeProduct($madeA['tenant'], $catA, ['name' => 'A Özel Ürün']);
        $this->makeProduct($madeB['tenant'], $catB, ['name' => 'B Özel Ürün']);

        $htmlA = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('A Özel Ürün', $htmlA);
        $this->assertStringNotContainsString('B Özel Ürün', $htmlA);
        $this->assertStringNotContainsString('B Kat', $htmlA);

        $htmlB = (string) $this->get($this->tenantHost('bcafe', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('B Özel Ürün', $htmlB);
        $this->assertStringNotContainsString('A Özel Ürün', $htmlB);
    }

    // ------------------------------------------------------------------
    // Empty state, escaping, ordering, freshness.
    // ------------------------------------------------------------------

    public function test_empty_menu_has_no_demo_entries(): void
    {
        $this->requireMenuBackend();
        $this->makeBusiness('acme');

        $response = $this->get($this->tenantHost('acme', '/'));
        $response->assertOk();
        $response->assertViewHas('menu', function (array $menu): bool {
            $this->assertSame([], $menu['categories'] ?? null);
            $this->assertTrue((bool) ($menu['is_empty'] ?? false));

            return true;
        });

        $html = (string) $response->getContent();
        $this->assertStringNotContainsString('Tükendi', $html);
    }

    public function test_user_content_is_escaped_in_public_html(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $evilCat = '<script>alert("kat")</script>';
        $evilName = '<img src=x onerror=alert("urun")>';
        $evilDesc = 'Açıklama <b>kalın</b> & "tırnak"';

        $category = $this->makeCategory($made['tenant'], ['name' => $evilCat]);
        $this->makeProduct($made['tenant'], $category, ['name' => $evilName, 'description' => $evilDesc]);

        // Raw HTML must never contain the injected markup verbatim.
        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $this->assertStringNotContainsString($evilCat, $html);
        $this->assertStringNotContainsString($evilName, $html);
        $this->assertStringNotContainsString('<b>kalın</b>', $html);

        // ... but the escaped text is still readable.
        $this->assertStringContainsString(e($evilCat), $html);
        $this->assertStringContainsString(e($evilName), $html);
        $this->assertStringContainsString(e($evilDesc), $html);

        // And the $menu payload keeps the raw values for the trusted Blade escape.
        $this->get($this->tenantHost('acme', '/'))->assertViewHas('menu', function (array $menu) use ($evilCat, $evilName): bool {
            /** @var array<int, array<string, mixed>> $categories */
            $categories = $menu['categories'] ?? [];
            $this->assertSame($evilCat, $categories[0]['name'] ?? null);

            /** @var array<int, array<string, mixed>> $products */
            $products = $categories[0]['products'] ?? [];
            $this->assertSame($evilName, $products[0]['name'] ?? null);

            return true;
        });
    }

    public function test_public_menu_follows_persisted_sort_order(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');

        $second = $this->makeCategory($made['tenant'], ['name' => 'İkinci', 'sort_order' => 1]);
        $first = $this->makeCategory($made['tenant'], ['name' => 'Birinci', 'sort_order' => 0]);

        $this->makeProduct($made['tenant'], $first, ['name' => 'F-B', 'sort_order' => 1]);
        $this->makeProduct($made['tenant'], $first, ['name' => 'F-A', 'sort_order' => 0]);
        $this->makeProduct($made['tenant'], $second, ['name' => 'S-A', 'sort_order' => 0]);

        // Reorder through the management endpoint, then confirm the public
        // menu follows the persisted order.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/menu/kategoriler/siralama'), [
                'ids' => [$second->getKey(), $first->getKey()],
            ])
            ->assertRedirect($this->tenantHost('acme', '/yonetim/menu'));

        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();

        $posSecond = strpos($html, 'İkinci');
        $posFirst = strpos($html, 'Birinci');
        $this->assertNotFalse($posSecond);
        $this->assertNotFalse($posFirst);
        $this->assertLessThan($posFirst, $posSecond, 'Reordered categories must render in the new order.');

        $posFa = strpos($html, 'F-A');
        $posFb = strpos($html, 'F-B');
        $this->assertNotFalse($posFa);
        $this->assertNotFalse($posFb);
        $this->assertLessThan($posFb, $posFa, 'Products must render ordered by sort_order then id.');
    }

    public function test_public_menu_reflects_mutations_without_stale_cache(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Güncel']);
        $product = $this->makeProduct($made['tenant'], $category, ['name' => 'Taze Ürün', 'price' => '30.00']);

        // Non-empty categories render; the product is immediately visible.
        $this->get($this->tenantHost('acme', '/'))->assertOk()->assertSee('Taze Ürün', false);

        $made['tenant']->makeCurrent();

        try {
            $product->update(['is_visible' => false]);
        } finally {
            Tenant::forgetCurrent();
        }

        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Taze Ürün', $html, 'Hiding a product must reflect immediately (no stale cache).');
    }

    public function test_public_menu_query_count_stays_constant_as_menu_grows(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');

        $countRelevantQueries = function (callable $request): int {
            $queries = [];

            DB::listen(function (QueryExecuted $query) use (&$queries): void {
                $sql = strtolower($query->sql);

                if (! str_starts_with(ltrim($sql), 'select')) {
                    return;
                }

                if (str_contains($sql, 'categories') || str_contains($sql, 'products') || str_contains($sql, 'tenants')) {
                    $queries[] = $sql;
                }
            });

            $request();

            return count($queries);
        };

        $small = $this->makeCategory($made['tenant'], ['name' => 'Küçük']);
        $this->makeProduct($made['tenant'], $small, ['name' => 'Tek Ürün']);

        $smallCount = $countRelevantQueries(function (): void {
            $this->get($this->tenantHost('acme', '/'))->assertOk();
        });
        $this->assertGreaterThan(0, $smallCount, 'Listener must observe the menu queries.');

        for ($c = 0; $c < 5; $c++) {
            $category = $this->makeCategory($made['tenant'], ['name' => 'Kat '.$c, 'sort_order' => $c + 1]);

            for ($p = 0; $p < 4; $p++) {
                $this->makeProduct($made['tenant'], $category, ['name' => "Ürün {$c}-{$p}", 'sort_order' => $p]);
            }
        }

        $largeCount = $countRelevantQueries(function (): void {
            $this->get($this->tenantHost('acme', '/'))->assertOk();
        });

        $this->assertSame(
            $smallCount,
            $largeCount,
            "Relevant-table query count must stay constant as the menu grows (reader eager loading). Small={$smallCount} large={$largeCount}."
        );
    }
}
