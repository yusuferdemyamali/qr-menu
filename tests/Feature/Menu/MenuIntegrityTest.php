<?php

declare(strict_types=1);

namespace Tests\Feature\Menu;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 04 integrity lane (TEST-ONLY, validation + persistence focus).
 * Contract: categories{id,tenant_id,name,sort_order,is_visible},
 * products{id,tenant_id,category_id,name,description,price NUMERIC(12,2) >= 0,
 * image_path,sort_order,is_visible,is_available}; composite tenant/category FK
 * with RESTRICT on category delete; no name uniqueness. Management routes
 * POST/PATCH/DELETE /yonetim/menu/kategoriler[/{category}] and
 * /urunler[/{product}], reorder PATCH .../kategoriler/siralama {ids:[all own
 * categories exactly once]} and PATCH .../urunler/siralama
 * {category_id,ids:[all products in the category exactly once]}; mutations 303
 * to /yonetim/menu with session status; nonempty-category delete answered on
 * error key `category`. Price: plain digits with optional dot OR comma decimal
 * (<= 2 places, max 9999999999.99), no scientific/thousands/negative. Images:
 * 2 MB, 4096 px, JPG/PNG/WebP MIME + extension. */
class MenuIntegrityTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
        Storage::fake('public');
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

    private function menuUrl(string $slug, string $suffix = ''): string
    {
        return $this->tenantHost($slug, '/yonetim/menu'.$suffix);
    }

    // ------------------------------------------------------------------
    // Category CRUD + validation.
    // ------------------------------------------------------------------

    public function test_category_crud_round_trip_with_303_and_status(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])->get($this->menuUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('menu/index')
                ->has('tenant')
                ->has('owner')
                ->has('categories')
                ->has('products'));

        // Create.
        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/kategoriler'), [
                'name' => 'Tatlılar',
                'sort_order' => 3,
                'is_visible' => true,
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $made['tenant']->makeCurrent();

        try {
            /** @var Category $category */
            $category = Category::query()->where('name', 'Tatlılar')->firstOrFail();
            $this->assertSame(3, (int) $category->sort_order);
            $this->assertTrue((bool) $category->is_visible);
        } finally {
            Tenant::forgetCurrent();
        }

        // Scoped JSON row.
        $this->actingAs($made['owner'])
            ->get($this->menuUrl('acme', '/kategoriler/'.$category->getKey()))
            ->assertOk()
            ->assertJsonPath('id', $category->getKey())
            ->assertJsonPath('name', 'Tatlılar');

        // Update requires the full field set.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/kategoriler/'.$category->getKey()), [
                'sort_order' => 0,
                'is_visible' => false,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');

        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/kategoriler/'.$category->getKey()), [
                'name' => 'Sütlü Tatlılar',
                'sort_order' => 1,
                'is_visible' => false,
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $fresh = $category->fresh();
        $this->assertSame('Sütlü Tatlılar', $fresh->name);
        $this->assertSame(1, (int) $fresh->sort_order);
        $this->assertFalse((bool) $fresh->is_visible);

        // Delete an empty category.
        $this->actingAs($made['owner'])
            ->delete($this->menuUrl('acme', '/kategoriler/'.$category->getKey()))
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $made['tenant']->makeCurrent();

        try {
            $this->assertNull(Category::query()->find($category->getKey()));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function invalidCategories(): array
    {
        return [
            'missing name' => ['name', null, 'name'],
            'blank name' => ['name', '   ', 'name'],
            'name over 120' => ['name', str_repeat('a', 121), 'name'],
            'negative sort_order' => ['sort_order', -1, 'sort_order'],
            'non-boolean is_visible' => ['is_visible', 'belki', 'is_visible'],
        ];
    }

    #[DataProvider('invalidCategories')]
    public function test_invalid_category_payloads_rejected_without_mutation(string $field, mixed $value, string $errorKey): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $payload = ['name' => 'Geçerli', 'sort_order' => 0, 'is_visible' => true];

        if ($value === null) {
            unset($payload[$field]);
        } else {
            $payload[$field] = $value;
        }

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/kategoriler'), $payload, ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors($errorKey);

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Category::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_category_with_products_cannot_be_deleted_and_products_survive(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Dolu Kat']);
        $product = $this->makeProduct($made['tenant'], $category, ['name' => 'Korunan Ürün']);

        $this->actingAs($made['owner'])
            ->delete($this->menuUrl('acme', '/kategoriler/'.$category->getKey()), [], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category');

        $this->assertTrue($category->fresh()->exists);
        $kept = $product->fresh();
        $this->assertTrue($kept->exists);
        $this->assertSame($category->getKey(), $kept->category_id);

        // Raw SQL delete is blocked by the RESTRICT composite FK too.
        try {
            DB::transaction(function () use ($category): void {
                DB::table('categories')->where('id', $category->getKey())->delete();
            });
            $this->fail('Deleting a category with products must violate the RESTRICT foreign key.');
        } catch (QueryException $e) {
            // PostgreSQL RESTRICT surfaces as 23001 (restrict_violation).
            $this->assertContains($e->getCode(), ['23503', '23001', '23000']);
        }

        $this->assertTrue($category->fresh()->exists);
        $this->assertTrue($product->fresh()->exists);
    }

    // ------------------------------------------------------------------
    // Product CRUD + validation.
    // ------------------------------------------------------------------

    public function test_product_crud_round_trip_with_303_and_status(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'İçecek']);

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Türk Kahvesi',
                'description' => 'Köpüklü',
                'price' => '60.00',
                'sort_order' => 2,
                'is_visible' => true,
                'is_available' => true,
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $made['tenant']->makeCurrent();

        try {
            /** @var Product $product */
            $product = Product::query()->where('name', 'Türk Kahvesi')->firstOrFail();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame('60.00', number_format((float) $product->price, 2, '.', ''));
        $this->assertSame($category->getKey(), $product->category_id);

        $this->actingAs($made['owner'])
            ->get($this->menuUrl('acme', '/urunler/'.$product->getKey()))
            ->assertOk()
            ->assertJsonPath('id', $product->getKey())
            ->assertJsonPath('name', 'Türk Kahvesi');

        // Full required fields on update: missing price is rejected.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/urunler/'.$product->getKey()), [
                'category_id' => $category->getKey(),
                'name' => 'Türk Kahvesi',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('price');

        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/urunler/'.$product->getKey()), [
                'category_id' => $category->getKey(),
                'name' => 'Menengiç',
                'description' => null,
                'price' => '55,50',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => false,
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $fresh = $product->fresh();
        $this->assertSame('Menengiç', $fresh->name);
        $this->assertSame('55.50', number_format((float) $fresh->price, 2, '.', ''));
        $this->assertFalse((bool) $fresh->is_available);

        $this->actingAs($made['owner'])
            ->delete($this->menuUrl('acme', '/urunler/'.$product->getKey()))
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $made['tenant']->makeCurrent();

        try {
            $this->assertNull(Product::query()->find($product->getKey()));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function invalidProducts(): array
    {
        return [
            'missing category' => ['category_id', null, 'category_id'],
            'unknown category' => ['category_id', 987654321, 'category_id'],
            'missing name' => ['name', null, 'name'],
            'name over 160' => ['name', str_repeat('b', 161), 'name'],
            'description over 2000' => ['description', str_repeat('c', 2001), 'description'],
            'missing price' => ['price', null, 'price'],
            'negative sort_order' => ['sort_order', -1, 'sort_order'],
            'non-boolean is_visible' => ['is_visible', 'evet', 'is_visible'],
            'non-boolean is_available' => ['is_available', 'hayır', 'is_available'],
            'non-boolean remove_image' => ['remove_image', 'sil', 'remove_image'],
        ];
    }

    #[DataProvider('invalidProducts')]
    public function test_invalid_product_payloads_rejected_without_mutation(string $field, mixed $value, string $errorKey): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant']);

        $payload = [
            'category_id' => $category->getKey(),
            'name' => 'Geçerli Ürün',
            'price' => '9.99',
            'sort_order' => 0,
            'is_visible' => true,
            'is_available' => true,
        ];

        if ($value === null) {
            unset($payload[$field]);
        } else {
            $payload[$field] = $value;
        }

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/urunler'), $payload, ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors($errorKey);

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->where('name', 'Geçerli Ürün')->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    // ------------------------------------------------------------------
    // Price rules: hostile formats rejected, Turkish comma normalized.
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPrices(): array
    {
        return [
            'negative' => ['-5'],
            'negative comma' => ['-5,00'],
            'scientific' => ['1e3'],
            'scientific upper' => ['1E3'],
            'thousands dot + comma' => ['1.250,00'],
            'thousands comma + dot' => ['1,250.00'],
            'space thousands' => ['1 250'],
            'currency suffix' => ['12 TL'],
            'currency symbol' => ['₺12'],
            'letters' => ['oniki'],
            'empty string' => [''],
            'overprecision dot' => ['12.345'],
            'overprecision comma' => ['12,345'],
            'trailing dot' => ['12.'],
            'leading dot' => ['.5'],
            'double separator' => ['12..50'],
            'over max' => ['10000000000'],
            'over max comma' => ['10000000000,00'],
            'over max cents' => ['9999999999.999'],
        ];
    }

    #[DataProvider('invalidPrices')]
    public function test_invalid_prices_rejected_without_mutation(mixed $price): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant']);

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Fiyat Kurbanı',
                'price' => $price,
                'sort_order' => 0,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('price');

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->where('name', 'Fiyat Kurbanı')->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validPrices(): array
    {
        return [
            'zero' => ['0', '0.00'],
            'zero cents dot' => ['0.00', '0.00'],
            'zero cents comma' => ['0,00', '0.00'],
            'integer' => ['12', '12.00'],
            'one decimal dot' => ['12.5', '12.50'],
            'two decimals dot' => ['12.50', '12.50'],
            'one decimal comma' => ['12,5', '12.50'],
            'two decimals comma' => ['12,50', '12.50'],
            'max value' => ['9999999999.99', '9999999999.99'],
            'max value comma' => ['9999999999,99', '9999999999.99'],
        ];
    }

    #[DataProvider('validPrices')]
    public function test_valid_prices_accepted_and_normalized(string $input, string $stored): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant']);

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Fiyat '.$input,
                'price' => $input,
                'sort_order' => 0,
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'));

        $made['tenant']->makeCurrent();

        try {
            /** @var Product $product */
            $product = Product::query()->where('name', 'Fiyat '.$input)->firstOrFail();
            $this->assertSame($stored, number_format((float) $product->price, 2, '.', ''));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_turkish_comma_price_renders_turkish_format_publicly(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Tatlı']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Baklava', 'price' => '1250.50']);

        $this->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertViewHas('menu', fn (array $menu): bool => $this->assertFormattedPrice($menu, '1.250,50 ₺'));
    }

    /**
     * @param  array<string, mixed>  $menu
     */
    private function assertFormattedPrice(array $menu, string $expected): bool
    {
        /** @var array<int, array<string, mixed>> $categories */
        $categories = $menu['categories'] ?? [];
        /** @var array<int, array<string, mixed>> $products */
        $products = $categories[0]['products'] ?? [];
        $this->assertSame($expected, $products[0]['price_formatted'] ?? null);

        return true;
    }

    // ------------------------------------------------------------------
    // Raw PostgreSQL constraints (savepoint-safe, app state must survive).
    // ------------------------------------------------------------------

    public function test_database_rejects_negative_price_and_foreign_category_link(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $catA = $this->makeCategory($madeA['tenant']);
        $catB = $this->makeCategory($madeB['tenant']);
        $before = DB::table('products')->where('tenant_id', $madeA['tenant']->getKey())->count();

        $now = now()->toDateTimeString();

        try {
            DB::transaction(function () use ($madeA, $catA, $now): void {
                DB::table('products')->insert([
                    'tenant_id' => $madeA['tenant']->getKey(),
                    'category_id' => $catA->getKey(),
                    'name' => 'Negatif Hile',
                    'description' => null,
                    'price' => '-1.00',
                    'image_path' => null,
                    'sort_order' => 0,
                    'is_visible' => true,
                    'is_available' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $this->fail('Negative price must violate the database CHECK constraint.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }

        try {
            DB::transaction(function () use ($madeA, $catB, $now): void {
                DB::table('products')->insert([
                    'tenant_id' => $madeA['tenant']->getKey(),
                    'category_id' => $catB->getKey(),
                    'name' => 'Çapraz Hile',
                    'description' => null,
                    'price' => '5.00',
                    'image_path' => null,
                    'sort_order' => 0,
                    'is_visible' => true,
                    'is_available' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $this->fail('Cross-tenant category link must violate the composite foreign key.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }

        // Savepoints rolled back: the application state is untouched.
        $this->assertSame($before, DB::table('products')->where('tenant_id', $madeA['tenant']->getKey())->count());
        $this->assertDatabaseMissing('products', ['name' => 'Negatif Hile']);
        $this->assertDatabaseMissing('products', ['name' => 'Çapraz Hile']);
    }

    // ------------------------------------------------------------------
    // Reorder permutations: exact, complete, atomic.
    // ------------------------------------------------------------------

    public function test_category_reorder_permutations(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $c1 = $this->makeCategory($made['tenant'], ['name' => 'C1', 'sort_order' => 0]);
        $c2 = $this->makeCategory($made['tenant'], ['name' => 'C2', 'sort_order' => 1]);
        $c3 = $this->makeCategory($made['tenant'], ['name' => 'C3', 'sort_order' => 2]);

        // Non-empty categories only: the public menu omits empty ones.
        $this->makeProduct($made['tenant'], $c1, ['name' => 'C1 Ürün']);
        $this->makeProduct($made['tenant'], $c2, ['name' => 'C2 Ürün']);
        $this->makeProduct($made['tenant'], $c3, ['name' => 'C3 Ürün']);

        $orderOf = fn (): array => [$c1->fresh()->sort_order, $c2->fresh()->sort_order, $c3->fresh()->sort_order];
        $original = $orderOf();

        // Valid complete permutation persists.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/kategoriler/siralama'), [
                'ids' => [$c3->getKey(), $c1->getKey(), $c2->getKey()],
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $this->assertSame([1, 2, 0], $orderOf());

        // Every incomplete permutation is rejected and changes nothing.
        $badIdSets = [
            'partial subset' => [[$c3->getKey(), $c1->getKey()]],
            'duplicates' => [[$c3->getKey(), $c3->getKey(), $c1->getKey()]],
            'unknown id' => [[$c3->getKey(), $c1->getKey(), 987654321]],
            'empty' => [[]],
        ];

        foreach ($badIdSets as $label => [$ids]) {
            $response = $this->actingAs($made['owner'])
                ->patch($this->menuUrl('acme', '/kategoriler/siralama'), ['ids' => $ids], ['Accept' => 'application/json']);
            $this->assertSame(422, $response->status(), "Category reorder must reject: {$label}.");
        }

        $this->assertSame([1, 2, 0], $orderOf(), 'Failed reorders must not partially update.');

        // Public menu follows the persisted order.
        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $pos = [strpos($html, 'C3'), strpos($html, 'C1'), strpos($html, 'C2')];
        $this->assertLessThan($pos[1], $pos[0]);
        $this->assertLessThan($pos[2], $pos[1]);
        $this->assertSame($original[0], 0);
    }

    public function test_product_reorder_permutations_are_category_exact(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $cat = $this->makeCategory($made['tenant'], ['name' => 'Sıralı']);
        $sibling = $this->makeCategory($made['tenant'], ['name' => 'Komşu']);

        $p1 = $this->makeProduct($made['tenant'], $cat, ['name' => 'P1', 'sort_order' => 0]);
        $p2 = $this->makeProduct($made['tenant'], $cat, ['name' => 'P2', 'sort_order' => 1]);
        $outsider = $this->makeProduct($made['tenant'], $sibling, ['name' => 'Komşu Ürün', 'sort_order' => 0]);

        // Valid swap persists.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/urunler/siralama'), [
                'category_id' => $cat->getKey(),
                'ids' => [$p2->getKey(), $p1->getKey()],
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'))
            ->assertSessionHas('status');

        $this->assertSame(1, (int) $p1->fresh()->sort_order);
        $this->assertSame(0, (int) $p2->fresh()->sort_order);

        $badPayloads = [
            'partial subset' => ['category_id' => $cat->getKey(), 'ids' => [$p2->getKey()]],
            'duplicates' => ['category_id' => $cat->getKey(), 'ids' => [$p2->getKey(), $p2->getKey()]],
            'product from sibling category' => ['category_id' => $cat->getKey(), 'ids' => [$p2->getKey(), $outsider->getKey()]],
            'missing category_id' => ['ids' => [$p2->getKey(), $p1->getKey()]],
            'foreign category_id' => ['category_id' => 987654321, 'ids' => [$p2->getKey(), $p1->getKey()]],
        ];

        foreach ($badPayloads as $label => $payload) {
            $response = $this->actingAs($made['owner'])
                ->patch($this->menuUrl('acme', '/urunler/siralama'), $payload, ['Accept' => 'application/json']);
            $this->assertSame(422, $response->status(), "Product reorder must reject: {$label}.");
        }

        $this->assertSame(1, (int) $p1->fresh()->sort_order);
        $this->assertSame(0, (int) $p2->fresh()->sort_order);
        $this->assertSame(0, (int) $outsider->fresh()->sort_order);
        $this->assertSame($sibling->getKey(), $outsider->fresh()->category_id);
    }

    // ------------------------------------------------------------------
    // Product images: store, validate, remove.
    // ------------------------------------------------------------------

    public function test_product_image_upload_stores_private_uuid_path_and_remove_clears(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant']);

        $bytes = $this->gdImageBytes('png', 120, 80);

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Görsel Ürün',
                'price' => '20.00',
                'sort_order' => 0,
                'image' => $this->uploadFile('urun.png', $bytes, 'image/png'),
            ])
            ->assertStatus(303)
            ->assertRedirect($this->menuUrl('acme'));

        $made['tenant']->makeCurrent();

        try {
            /** @var Product $product */
            $product = Product::query()->where('name', 'Görsel Ürün')->firstOrFail();
            $path = (string) $product->image_path;
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertMatchesRegularExpression(
            '#\Atenants/'.$made['tenant']->getKey().'/products/[0-9a-f-]{36}\.(png|jpe?g|webp)\z#',
            $path,
            'Stored path must be tenants/{id}/products/{uuid}.{ext}.'
        );

        $this->get($this->tenantHost('acme', '/medya/urun/'.$product->getKey()))->assertOk();
        $this->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertViewHas('menu', fn (array $menu): bool => $this->assertMenuImagePresent($menu, $product->getKey()));

        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/urunler/'.$product->getKey()), [
                'category_id' => $category->getKey(),
                'name' => 'Görsel Ürün',
                'price' => '20.00',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
                'remove_image' => true,
            ])
            ->assertStatus(303);

        $this->assertNull($product->fresh()->image_path);
        $this->assertFalse(Storage::disk('local')->exists($path) || Storage::disk('public')->exists($path));
        $this->get($this->tenantHost('acme', '/medya/urun/'.$product->getKey()))->assertNotFound();
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidProductImages(): array
    {
        return [
            'svg file' => ['kotu.svg', 'svg', 'image/svg+xml'],
            'php filename with png bytes' => ['kabuk.php', 'png', 'image/png'],
            'jpg filename with svg content' => ['foto.jpg', 'svg', 'image/jpeg'],
            'fake image bytes' => ['sahte.png', 'random', 'image/png'],
            'oversized image' => ['buyuk.png', 'oversized', 'image/png'],
            'over-dimension image' => ['genis.png', 'wide', 'image/png'],
        ];
    }

    #[DataProvider('invalidProductImages')]
    public function test_invalid_product_images_rejected_without_storage_or_db_mutation(
        string $filename,
        string $kind,
        string $mime
    ): void {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant']);

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Kötü Görsel',
                'price' => '5.00',
                'sort_order' => 0,
                'image' => $this->uploadFile($filename, $this->gdImageBytes($kind, 100, 100), $mime),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->where('name', 'Kötü Görsel')->count());
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // ------------------------------------------------------------------
    // Fixture image crafting (GD only, no new packages).
    // ------------------------------------------------------------------

    private function gdImageBytes(string $kind, int $width, int $height): string
    {
        if ($kind === 'svg') {
            return '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>';
        }

        if ($kind === 'random') {
            return random_bytes(512);
        }

        if (! function_exists('imagecreatetruecolor')) {
            $this->fail('GD extension is required to craft image fixtures.');
        }

        $size = match ($kind) {
            'oversized' => [$width, $height, 3 * 1024 * 1024],
            'wide' => [5000, 10, 0],
            default => [$width, $height, 0],
        };

        $image = imagecreatetruecolor(max(1, $size[0]), max(1, $size[1]));
        $color = imagecolorallocate($image, 200, 100, 50);

        if ($color === false) {
            imagedestroy($image);
            $this->fail('GD failed to allocate the fixture color.');
        }

        imagefill($image, 0, 0, $color);
        ob_start();

        if ($kind === 'jpeg') {
            imagejpeg($image);
        } else {
            imagepng($image);
        }

        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        if ($size[2] > strlen($bytes)) {
            $bytes .= str_repeat("\0", $size[2] - strlen($bytes));
        }

        return $bytes;
    }

    private function uploadFile(string $filename, string $bytes, string $mime): UploadedFile
    {
        $dir = sys_get_temp_dir().'/opencode/phase04-'.bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $path = $dir.'/'.$filename;
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $filename, $mime, null, true);
    }

    /**
     * @param  array<string, mixed>  $menu
     */
    private function assertMenuImagePresent(array $menu, int|string $productId): bool
    {
        /** @var array<int, array<string, mixed>> $categories */
        $categories = $menu['categories'] ?? [];

        foreach ($categories as $category) {
            /** @var array<int, array<string, mixed>> $products */
            $products = $category['products'] ?? [];

            foreach ($products as $product) {
                if ((int) ($product['id'] ?? -1) === (int) $productId) {
                    $this->assertNotEmpty($product['image_url'] ?? null);

                    return true;
                }
            }
        }

        $this->fail('Product '.$productId.' with image not found in the public menu payload.');
    }
}
