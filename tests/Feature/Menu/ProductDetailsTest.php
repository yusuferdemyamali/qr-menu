<?php

namespace Tests\Feature\Menu;

use App\Models\User;
use App\Modules\Menu\BusinessMenuReader;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\Support\CalorieInput;
use App\Modules\Menu\Support\ProductAllergens;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

class ProductDetailsTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    private function menuUrl(string $slug, string $path = '/yonetim/menu'): string
    {
        return $this->tenantHost($slug, $path);
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function ownedCategory(array $made, string $name): Category
    {
        $made['tenant']->makeCurrent();

        try {
            return Category::query()->create(['name' => $name]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_migration_adds_nullable_columns_without_touching_existing_rows(): void
    {
        $this->assertTrue(Schema::hasColumns('products', ['ingredients', 'allergens', 'calories']));

        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Klasik');

        // Legacy payload without new fields still creates a publishable product.
        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Sade Ürün',
                'price' => '10.00',
            ])
            ->assertStatus(303);

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->firstOrFail();
            $this->assertNull($product->getAttribute('ingredients'));
            $this->assertNull($product->getAttribute('allergens'));
            $this->assertNull($product->getAttribute('calories'));
            $this->assertTrue((bool) $product->getAttribute('is_visible'));

            $menu = BusinessMenuReader::forCurrent()->toArray();
            $this->assertFalse($menu['is_empty']);
            $row = $menu['categories'][0]['products'][0];
            $this->assertNull($row['ingredients']);
            $this->assertSame([], $row['allergens']);
            $this->assertNull($row['calories']);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_catalog_exposes_stable_keys_and_turkish_labels(): void
    {
        $options = ProductAllergens::options();

        $this->assertCount(14, $options);
        $this->assertSame(
            ['gluten', 'crustaceans', 'eggs', 'fish', 'peanut', 'soy', 'milk', 'nuts', 'celery', 'mustard', 'sesame', 'sulphites', 'lupin', 'molluscs'],
            array_column($options, 'key')
        );

        $byKey = array_column($options, 'label', 'key');
        $this->assertSame('Gluten içeren tahıllar', $byKey['gluten']);
        $this->assertSame('Süt ve süt ürünleri', $byKey['milk']);
        $this->assertSame('Yumurta', $byKey['eggs']);

        // Demo keys requested by the parallel lane must exist.
        foreach (['milk', 'gluten', 'eggs', 'mustard', 'fish', 'soy'] as $key) {
            $this->assertArrayHasKey($key, $byKey);
        }

        $this->assertSame([], ProductAllergens::labels(null));
        $this->assertSame([], ProductAllergens::labels([]));
        $this->assertSame(
            ['Süt ve süt ürünleri', 'Gluten içeren tahıllar'],
            ProductAllergens::labels(['milk', 'gluten'])
        );
    }

    public function test_create_persists_details_and_exposes_owner_and_public_contracts(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Tatlılar');

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Fındıklı Kek',
                'description' => 'Klasik açıklama.',
                'ingredients' => 'Un, yumurta, süt.',
                'allergens' => ['milk', 'gluten', 'eggs'],
                'calories' => '250,50',
                'price' => '120.00',
            ])
            ->assertStatus(303);

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->firstOrFail();
            $this->assertSame('Klasik açıklama.', $product->description);
            $this->assertSame('Un, yumurta, süt.', $product->getAttribute('ingredients'));
            $this->assertSame(['gluten', 'eggs', 'milk'], $product->getAttribute('allergens'));
            $this->assertSame('250.50', CalorieInput::stored($product->getAttribute('calories')));
            $pid = (int) $product->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        // Owner JSON + Inertia props.

        $this->actingAs($made['owner'])
            ->get($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"))
            ->assertOk()
            ->assertJson([
                'ingredients' => 'Un, yumurta, süt.',
                'allergens' => ['gluten', 'eggs', 'milk'],
                'calories' => '250.50',
                'description' => 'Klasik açıklama.',
            ]);

        $this->actingAs($made['owner'])->get($this->menuUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('products.0.ingredients', 'Un, yumurta, süt.')
                ->where('products.0.allergens', ['gluten', 'eggs', 'milk'])
                ->where('products.0.calories', '250.50')
                ->where('allergenOptions', ProductAllergens::options()));

        // Public normalized view: raw ingredients text, Turkish labels, decimal string.
        $made['tenant']->makeCurrent();

        try {
            $menu = BusinessMenuReader::forCurrent()->toArray();
        } finally {
            Tenant::forgetCurrent();
        }

        $row = $menu['categories'][0]['products'][0];
        $this->assertSame('Un, yumurta, süt.', $row['ingredients']);
        $this->assertSame(['Gluten içeren tahıllar', 'Yumurta', 'Süt ve süt ürünleri'], $row['allergens']);
        $this->assertSame('250.50', $row['calories']);
        $this->assertSame('Klasik açıklama.', $row['description']);
    }

    public function test_zero_calories_valid_blank_means_unset(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'İçecekler');

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Su',
                'price' => '5.00',
                'calories' => '0',
            ])
            ->assertStatus(303);

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->firstOrFail();
            $this->assertSame('0.00', CalorieInput::stored($product->getAttribute('calories')));
            $pid = (int) $product->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        // Blank clears to null, distinct from valid 0.
        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"), [
                '_method' => 'PATCH',
                'category_id' => $category->getKey(),
                'name' => 'Su',
                'price' => '5.00',
                'calories' => '   ',
            ])
            ->assertStatus(303);

        $this->assertNull(Product::withoutGlobalScopes()->find($pid)->getAttribute('calories'));

        // Explicit null also clears.
        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"), [
                '_method' => 'PATCH',
                'category_id' => $category->getKey(),
                'name' => 'Su',
                'price' => '5.00',
                'calories' => null,
                'ingredients' => null,
                'allergens' => null,
            ])
            ->assertStatus(303);

        $fresh = Product::withoutGlobalScopes()->find($pid);
        $this->assertNull($fresh->getAttribute('calories'));
        $this->assertNull($fresh->getAttribute('ingredients'));
        $this->assertNull($fresh->getAttribute('allergens'));
    }

    public function test_validation_rejects_bad_details(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Ana');

        $bad = function (array $payload, string $field) use ($made, $category): void {
            $this->actingAs($made['owner'])
                ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), array_merge([
                    'category_id' => $category->getKey(),
                    'name' => 'Deneme',
                    'price' => '10.00',
                ], $payload))
                ->assertSessionHasErrors([$field]);
        };

        $bad(['calories' => '-5'], 'calories');
        $bad(['calories' => '-0.01'], 'calories');
        $bad(['calories' => 'abc'], 'calories');
        $bad(['calories' => '12.999'], 'calories');
        $bad(['calories' => '1000000'], 'calories');
        $bad(['calories' => '1,234.56'], 'calories');
        $bad(['allergens' => ['unknown-key']], 'allergens.0');
        $bad(['allergens' => 'milk'], 'allergens');
        $bad(['allergens' => ['k' => 'milk']], 'allergens');
        $bad(['allergens' => array_fill(0, 15, 'milk')], 'allergens');
        $bad(['ingredients' => str_repeat('a', 2001)], 'ingredients');
        $bad(['ingredients' => ['dizi']], 'ingredients');

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_legacy_update_without_details_preserves_them(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Tatlı');

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Kek',
                'description' => 'Eski açıklama',
                'ingredients' => 'Un, şeker.',
                'allergens' => ['milk'],
                'calories' => '100.00',
                'price' => '50.00',
            ]);
            $pid = (int) $product->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        // Legacy payload omits the new fields: they must survive.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"), [
                'category_id' => $category->getKey(),
                'name' => 'Kek Yeni',
                'price' => '55.00',
            ])
            ->assertStatus(303);

        $fresh = Product::withoutGlobalScopes()->find($pid);
        $this->assertSame('Kek Yeni', $fresh->name);
        $this->assertSame('Un, şeker.', $fresh->getAttribute('ingredients'));
        $this->assertSame(['milk'], $fresh->getAttribute('allergens'));
        $this->assertSame('100.00', CalorieInput::stored($fresh->getAttribute('calories')));
    }

    public function test_empty_allergens_clears_and_multipart_null_clears(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Kahvaltı');

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Omlet',
                'price' => '40.00',
                'allergens' => ['eggs', 'milk'],
            ]);
            $pid = (int) $product->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        // Empty array clears to null (unset, not allergen-free claim).
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"), [
                'category_id' => $category->getKey(),
                'name' => 'Omlet',
                'price' => '40.00',
                'allergens' => [],
            ])
            ->assertStatus(303);

        $this->assertNull(Product::withoutGlobalScopes()->find($pid)->getAttribute('allergens'));

        // Restore, then clear via explicit null (Inertia multipart workaround).
        $made['tenant']->makeCurrent();

        try {
            Product::query()->whereKey($pid)->update(['allergens' => ['eggs']]);
        } finally {
            Tenant::forgetCurrent();
        }

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"), [
                '_method' => 'PATCH',
                'category_id' => $category->getKey(),
                'name' => 'Omlet',
                'price' => '40.00',
                'allergens' => null,
            ])
            ->assertStatus(303);

        $this->assertNull(Product::withoutGlobalScopes()->find($pid)->getAttribute('allergens'));
    }

    public function test_description_independent_from_ingredients(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Tatlı');

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Baklava',
                'description' => 'Antep usulü.',
                'ingredients' => 'Un, fıstık, şerbet.',
                'price' => '200.00',
            ])
            ->assertStatus(303);

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->firstOrFail();
            $this->assertSame('Antep usulü.', $product->description);
            $this->assertSame('Un, fıstık, şerbet.', $product->getAttribute('ingredients'));
            $pid = (int) $product->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        // Clearing ingredients must not touch description.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"), [
                'category_id' => $category->getKey(),
                'name' => 'Baklava',
                'description' => 'Antep usulü.',
                'ingredients' => '',
                'price' => '200.00',
            ])
            ->assertStatus(303);

        $fresh = Product::withoutGlobalScopes()->find($pid);
        $this->assertSame('Antep usulü.', $fresh->description);
        $this->assertNull($fresh->getAttribute('ingredients'));
    }

    public function test_details_do_not_leak_across_tenants_and_reflect_immediately(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $catA = $this->ownedCategory($madeA, 'A Kat');

        $madeA['tenant']->makeCurrent();

        try {
            $productA = Product::query()->create([
                'category_id' => $catA->getKey(),
                'name' => 'Gizli İçerik',
                'ingredients' => 'Gizli tarif',
                'allergens' => ['fish'],
                'calories' => '300.00',
                'price' => '99.00',
            ]);
            $pid = (int) $productA->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        // Foreign tenant cannot read/update the row.
        $this->actingAs($madeB['owner'])
            ->get($this->menuUrl('bcafe', "/yonetim/menu/urunler/{$pid}"))
            ->assertNotFound();

        $otherCat = $this->ownedCategory($madeB, 'B Kat');

        $this->actingAs($madeB['owner'])
            ->patch($this->menuUrl('bcafe', "/yonetim/menu/urunler/{$pid}"), [
                'category_id' => $otherCat->getKey(),
                'name' => 'Çalındı',
                'price' => '1.00',
            ])
            ->assertNotFound();

        // Public menu of the other tenant never contains the details.
        $html = (string) $this->get($this->tenantHost('bcafe', '/'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Gizli İçerik', $html);
        $this->assertStringNotContainsString('Gizli tarif', $html);

        // Reader reflects mutations immediately (no stale cache) with new fields.
        $madeA['tenant']->makeCurrent();

        try {
            $before = BusinessMenuReader::forCurrent()->toArray();
            $this->assertSame('Gizli tarif', $before['categories'][0]['products'][0]['ingredients']);

            Product::query()->whereKey($pid)->update(['ingredients' => 'Yeni tarif']);

            $after = BusinessMenuReader::forCurrent()->toArray();
            $this->assertSame('Yeni tarif', $after['categories'][0]['products'][0]['ingredients']);
            $this->assertSame(['Balık'], $after['categories'][0]['products'][0]['allergens']);
            $this->assertSame('300.00', $after['categories'][0]['products'][0]['calories']);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_legacy_row_shape_stays_nullable_and_publishable(): void
    {
        // Backward-compat proof: the new columns are nullable with no
        // data-changing backfill, so exact pre-migration rows keep working.
        foreach (['ingredients', 'allergens', 'calories'] as $column) {
            $info = DB::selectOne(
                "SELECT is_nullable FROM information_schema.columns WHERE table_name = 'products' AND column_name = ?",
                [$column]
            );
            $this->assertNotNull($info, "products.{$column} must exist.");
            $this->assertSame('YES', $info->is_nullable, "products.{$column} must stay nullable.");
        }

        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Klasik');

        // Exact pre-migration INSERT shape: new columns never mentioned.
        DB::table('products')->insert([
            'tenant_id' => $made['tenant']->getKey(),
            'category_id' => $category->getKey(),
            'name' => 'Eski Kayıt',
            'price' => '42.00',
            'sort_order' => 0,
            'is_visible' => true,
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->where('name', 'Eski Kayıt')->firstOrFail();
            $pid = (int) $product->getKey();
            $this->assertNull($product->getAttribute('ingredients'));
            $this->assertNull($product->getAttribute('allergens'));
            $this->assertNull($product->getAttribute('calories'));
        } finally {
            Tenant::forgetCurrent();
        }

        // Publish status is unaffected by the missing details.
        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('Eski Kayıt', $html);

        // A legacy update payload (no new fields) preserves the NULLs.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', "/yonetim/menu/urunler/{$pid}"), [
                'category_id' => $category->getKey(),
                'name' => 'Eski Kayıt Yeni',
                'price' => '43.00',
            ])
            ->assertStatus(303);

        $fresh = Product::withoutGlobalScopes()->find($pid);
        $this->assertSame('Eski Kayıt Yeni', $fresh->name);
        $this->assertNull($fresh->getAttribute('ingredients'));
        $this->assertNull($fresh->getAttribute('allergens'));
        $this->assertNull($fresh->getAttribute('calories'));
    }

    public function test_database_check_rejects_negative_and_nan_calories(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Ana');
        $tenantId = (int) $made['tenant']->getKey();
        $categoryId = (int) $category->getKey();

        $made['tenant']->makeCurrent();

        try {
            $before = Product::query()->count();
        } finally {
            Tenant::forgetCurrent();
        }

        $insert = 'INSERT INTO products (tenant_id, category_id, name, price, calories, sort_order, is_visible, is_available, created_at, updated_at) VALUES (?, ?, ?, \'10.00\', ?, 0, true, true, NOW(), NOW())';

        // Each probe runs under its own savepoint: the CHECK violation
        // aborts only the probe, and the rollback keeps the surrounding
        // RefreshDatabase test transaction usable. No probe rows survive.
        DB::statement('SAVEPOINT probe_negative');

        try {
            DB::insert($insert, [$tenantId, $categoryId, 'NegatifProb', -1]);
            $this->fail('Negative calories must violate products_calories_nonnegative.');
        } catch (QueryException $e) {
            $this->assertSame('23514', (string) $e->getCode());
        } finally {
            DB::statement('ROLLBACK TO SAVEPOINT probe_negative');
            DB::statement('RELEASE SAVEPOINT probe_negative');
        }

        // PostgreSQL treats NaN >= 0 as true, so the CHECK excludes NaN
        // explicitly; the application validator already rejects it.
        DB::statement('SAVEPOINT probe_nan');

        try {
            DB::insert($insert, [$tenantId, $categoryId, 'NanProb', 'NaN']);
            $this->fail('NaN calories must violate products_calories_nonnegative.');
        } catch (QueryException $e) {
            $this->assertSame('23514', (string) $e->getCode());
        } finally {
            DB::statement('ROLLBACK TO SAVEPOINT probe_nan');
            DB::statement('RELEASE SAVEPOINT probe_nan');
        }

        // Zero is valid at the SQL layer too; rolled back afterwards.
        DB::statement('SAVEPOINT probe_zero');

        try {
            DB::insert($insert, [$tenantId, $categoryId, 'SifirProb', 0]);

            $made['tenant']->makeCurrent();

            try {
                $zero = Product::query()->where('name', 'SifirProb')->firstOrFail();
                $this->assertSame('0.00', CalorieInput::stored($zero->getAttribute('calories')));
            } finally {
                Tenant::forgetCurrent();
            }
        } finally {
            DB::statement('ROLLBACK TO SAVEPOINT probe_zero');
            DB::statement('RELEASE SAVEPOINT probe_zero');
        }

        // Table stays usable and no probe rows remain.
        $made['tenant']->makeCurrent();

        try {
            $this->assertSame($before, Product::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_allergens_list_shape_is_enforced_and_canonicalized(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Ana');

        // Sequential (multipart-style numeric) lists are the accepted shape.
        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Liste Ürün',
                'price' => '10.00',
                'allergens' => ['milk', 'eggs'],
            ])
            ->assertStatus(303);

        // Duplicates collapse to catalog order instead of failing.
        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Tekrar Ürün',
                'price' => '10.00',
                'allergens' => ['milk', 'milk', 'eggs'],
            ])
            ->assertStatus(303);

        $made['tenant']->makeCurrent();

        try {
            $dup = Product::query()->where('name', 'Tekrar Ürün')->firstOrFail();
            $this->assertSame(['eggs', 'milk'], $dup->getAttribute('allergens'));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_calorie_float_inputs_reject_hidden_overprecision(): void
    {
        // Exactly representable floats keep working.
        $this->assertSame('250.50', CalorieInput::normalize(250.5));
        $this->assertSame('5.00', CalorieInput::normalize(5.0));
        $this->assertSame('0.00', CalorieInput::normalize(0.0));

        // Tiny nonzero values that %.10F would round down to "0" are
        // overprecision and must be rejected, not silently stored as zero.
        $this->assertNull(CalorieInput::normalize(1e-11));
        $this->assertNull(CalorieInput::normalize(1.00000000001));

        // Non-finite and negative floats are rejected.
        $this->assertNull(CalorieInput::normalize(NAN));
        $this->assertNull(CalorieInput::normalize(INF));
        $this->assertNull(CalorieInput::normalize(-INF));
        $this->assertNull(CalorieInput::normalize(-0.5));
    }

    public function test_reader_query_count_constant_with_detail_rows(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $makeDetailProduct = function (Category $category, string $name, int $order) use ($made): void {
            $made['tenant']->makeCurrent();

            try {
                Product::query()->create([
                    'category_id' => $category->getKey(),
                    'name' => $name,
                    'description' => 'Desc '.$order,
                    'ingredients' => 'Un, şeker '.$order,
                    'allergens' => ['milk', 'eggs'],
                    'calories' => '100.00',
                    'price' => '20.00',
                    'sort_order' => $order,
                ]);
            } finally {
                Tenant::forgetCurrent();
            }
        };

        $small = $this->ownedCategory($made, 'Küçük');
        $makeDetailProduct($small, 'Tek Ürün', 0);

        $countRelevantQueries = function (): int {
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

            $this->get($this->tenantHost('acme', '/'))->assertOk();

            return count($queries);
        };

        $smallCount = $countRelevantQueries();
        $this->assertGreaterThan(0, $smallCount, 'Listener must observe the menu queries.');

        for ($c = 0; $c < 5; $c++) {
            $category = $this->ownedCategory($made, 'Kat '.$c);

            for ($p = 0; $p < 4; $p++) {
                $makeDetailProduct($category, "Ürün {$c}-{$p}", $p);
            }
        }

        $largeCount = $countRelevantQueries();

        $this->assertSame(
            $smallCount,
            $largeCount,
            "Relevant-table query count must stay constant as detail rows grow (eager loading, no N+1). Small={$smallCount} large={$largeCount}."
        );

        // Details ride the same eager load: spot-check rendered output.
        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('Un, şeker 0', $html);
    }

    public function test_public_html_hides_escapes_and_isolates_ingredient_details(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $category = $this->ownedCategory($madeA, 'Ana');

        $evil = '<script>alert("kat")</script> Un & "şeker" <b>kalın</b>';

        $madeA['tenant']->makeCurrent();

        try {
            Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Detaylı Ürün',
                'ingredients' => $evil,
                'allergens' => ['milk', 'gluten'],
                'calories' => '100.00',
                'price' => '50.00',
            ]);
            Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Kesirli Ürün',
                'calories' => '12.50',
                'price' => '60.00',
            ]);
            Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Saklı Ürün',
                'ingredients' => 'Saklı-tarif-XYZ-1',
                'price' => '50.00',
                'is_visible' => false,
            ]);
            Category::query()->create(['name' => 'Gizli Kat', 'is_visible' => false]);
            $hiddenCat = Category::query()->where('name', 'Gizli Kat')->firstOrFail();
            Product::query()->create([
                'category_id' => $hiddenCat->getKey(),
                'name' => 'Gizli Kat Ürünü',
                'ingredients' => 'Gizli-kat-tarif-XYZ-2',
                'price' => '50.00',
            ]);
        } finally {
            Tenant::forgetCurrent();
        }

        $otherCat = $this->ownedCategory($madeB, 'B Kat');

        $madeB['tenant']->makeCurrent();

        try {
            Product::query()->create([
                'category_id' => $otherCat->getKey(),
                'name' => 'B Özel Ürün',
                'ingredients' => 'Bcafe-gizli-tarif-XYZ-3',
                'price' => '50.00',
            ]);
        } finally {
            Tenant::forgetCurrent();
        }

        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();

        // User content is escaped by the settled Blade ({{ }}), never raw.
        $this->assertStringContainsString('Detaylı Ürün', $html);
        $this->assertStringNotContainsString($evil, $html);
        $this->assertStringNotContainsString('<b>kalın</b>', $html);
        $this->assertStringContainsString(e($evil), $html);

        // Designer trims calories for display: whole values render without
        // decimals ("100 kcal"), fractions with a comma ("12,5 kcal").
        $this->assertStringContainsString('Süt ve süt ürünleri', $html);
        $this->assertStringContainsString('Gluten içeren tahıllar', $html);
        $this->assertStringContainsString('Kesirli Ürün', $html);
        $this->assertStringContainsString('100 kcal', $html);
        $this->assertStringContainsString('12,5 kcal', $html);

        // Hidden rows and foreign-tenant details never leak.
        $this->assertStringNotContainsString('Saklı Ürün', $html);
        $this->assertStringNotContainsString('Saklı-tarif-XYZ-1', $html);
        $this->assertStringNotContainsString('Gizli Kat', $html);
        $this->assertStringNotContainsString('Gizli-kat-tarif-XYZ-2', $html);
        $this->assertStringNotContainsString('Bcafe-gizli-tarif-XYZ-3', $html);

        // A menu with no details anywhere renders no detail rows at all.
        $sade = $this->makeBusiness('sade');
        $this->activateTenant('sade');
        $plainCat = $this->ownedCategory($sade, 'Düz');

        $sade['tenant']->makeCurrent();

        try {
            Product::query()->create([
                'category_id' => $plainCat->getKey(),
                'name' => 'Düz Ürün',
                'price' => '10.00',
            ]);
        } finally {
            Tenant::forgetCurrent();
        }

        $plainHtml = (string) $this->get($this->tenantHost('sade', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('Düz Ürün', $plainHtml);
        $this->assertStringNotContainsString('İçindekiler', $plainHtml);
        $this->assertStringNotContainsString('Alerjenler', $plainHtml);
        $this->assertStringNotContainsString('Kalori', $plainHtml);
        // No per-product extras subtree (the dialog script text mentioning
        // the selector still exists; only the rendered element must not).
        $this->assertStringNotContainsString('class="mv-full"', $plainHtml);
        $this->assertStringNotContainsString('mv-full-list', $plainHtml);
    }
}
