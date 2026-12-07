<?php

namespace Tests\Feature\Menu;

use App\Models\User;
use App\Modules\Menu\BusinessMenuReader;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\Support\PriceInput;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

class MenuManagementTest extends TestCase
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

    public function test_guest_and_foreign_owner_cannot_open_menu(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        $this->get($this->menuUrl('acme'))->assertRedirect($login);
        $this->actingAs($madeB['owner'])->get($this->menuUrl('acme'))->assertRedirect($login);
    }

    public function test_index_renders_contract_props(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->postTenant($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ])->assertRedirect();

        $this->get($this->menuUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('menu/index')
                ->where('tenant.slug', 'acme')
                ->where('owner.email', 'owner@acme.test')
                ->where('categories', [])
                ->where('products', [])
                ->where('status', null));
    }

    public function test_owner_creates_category_with_303_and_flash(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $other = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $response = $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/kategoriler'), [
                'name' => 'Tatlılar',
                'is_visible' => true,
            ]);

        $response->assertStatus(303);
        $response->assertRedirect('/yonetim/menu');
        $response->assertSessionHas('status', 'Kategori eklendi.');

        $made['tenant']->makeCurrent();

        try {
            $category = Category::query()->firstOrFail();
            $this->assertSame('Tatlılar', $category->name);
            $this->assertSame(0, $category->sort_order);
            $this->assertTrue($category->is_visible);
        } finally {
            Tenant::forgetCurrent();
        }

        $other['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Category::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_two_tenants_can_reuse_the_same_category_name(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $this->actingAs($madeA['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/kategoriler'), ['name' => 'Kahvaltı'])
            ->assertStatus(303);

        $this->actingAs($madeB['owner'])
            ->post($this->menuUrl('bcafe', '/yonetim/menu/kategoriler'), ['name' => 'Kahvaltı'])
            ->assertStatus(303);

        foreach ([$madeA, $madeB] as $made) {
            $made['tenant']->makeCurrent();

            try {
                $this->assertSame(['Kahvaltı'], Category::query()->pluck('name')->all());
            } finally {
                Tenant::forgetCurrent();
            }
        }
    }

    public function test_category_validation_rejects_blank_long_and_forged_tenant(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/kategoriler'), ['name' => '   '])
            ->assertSessionHasErrors(['name']);

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/kategoriler'), ['name' => str_repeat('a', 121)])
            ->assertSessionHasErrors(['name']);

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/kategoriler'), [
                'name' => 'Sızma',
                'tenant_id' => 999,
            ])
            ->assertSessionHasErrors(['tenant_id']);

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Category::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_category_show_update_and_isolation(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $categoryA = $this->ownedCategory($madeA, 'Tatlılar');
        $categoryB = $this->ownedCategory($madeB, 'Yabancı');

        // Same-tenant JSON read contract.
        $this->actingAs($madeA['owner'])
            ->get($this->menuUrl('acme', "/yonetim/menu/kategoriler/{$categoryA->getKey()}"))
            ->assertOk()
            ->assertJson([
                'id' => $categoryA->getKey(),
                'name' => 'Tatlılar',
                'sort_order' => 0,
                'is_visible' => true,
            ]);

        // Foreign IDs 404 on read, update and delete.
        $foreign = "/yonetim/menu/kategoriler/{$categoryB->getKey()}";

        $this->actingAs($madeA['owner'])->get($this->menuUrl('acme', $foreign))->assertNotFound();
        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', $foreign), ['name' => 'Çalındı'])
            ->assertNotFound();
        $this->actingAs($madeA['owner'])->delete($this->menuUrl('acme', $foreign))->assertNotFound();

        $this->assertSame('Yabancı', $categoryB->fresh()->name);

        // Same-tenant update.
        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', "/yonetim/menu/kategoriler/{$categoryA->getKey()}"), [
                'name' => 'Serinletici Tatlılar',
                'is_visible' => false,
            ])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Kategori güncellendi.');

        $fresh = $categoryA->fresh();
        $this->assertSame('Serinletici Tatlılar', $fresh->name);
        $this->assertFalse($fresh->is_visible);
    }

    public function test_category_delete_is_refused_while_products_exist(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Ana Yemekler');
        $this->ownedProduct($made, $category, 'Kebap', '120.00');

        $this->actingAs($made['owner'])
            ->delete($this->menuUrl('acme', "/yonetim/menu/kategoriler/{$category->getKey()}"))
            ->assertSessionHasErrors(['category']);

        $this->assertNotNull($category->fresh());

        // Empty category deletes cleanly.
        $empty = $this->ownedCategory($made, 'Boş');

        $this->actingAs($made['owner'])
            ->delete($this->menuUrl('acme', "/yonetim/menu/kategoriler/{$empty->getKey()}"))
            ->assertStatus(303)
            ->assertSessionHas('status', 'Kategori silindi.');

        $this->assertNull($empty->fresh());
    }

    public function test_category_reorder_persists_and_rejects_bad_permutations(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $one = $this->ownedCategory($madeA, 'Bir');
        $two = $this->ownedCategory($madeA, 'İki');
        $foreign = $this->ownedCategory($madeB, 'Yabancı');

        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/kategoriler/siralama'), [
                'ids' => [$two->getKey(), $one->getKey()],
            ])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Kategori sıralaması kaydedildi.');

        $this->assertSame(0, (int) $two->fresh()->sort_order);
        $this->assertSame(1, (int) $one->fresh()->sort_order);

        // Incomplete permutation.
        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/kategoriler/siralama'), [
                'ids' => [$one->getKey()],
            ])
            ->assertSessionHasErrors(['ids']);

        // Foreign ID mixed in.
        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/kategoriler/siralama'), [
                'ids' => [$one->getKey(), $foreign->getKey()],
            ])
            ->assertSessionHasErrors(['ids']);

        // Duplicated ID.
        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/kategoriler/siralama'), [
                'ids' => [$one->getKey(), $one->getKey()],
            ])
            ->assertSessionHasErrors(['ids']);

        // Order unchanged after the rejected attempts.
        $this->assertSame(0, (int) $two->fresh()->sort_order);
        $this->assertSame(1, (int) $one->fresh()->sort_order);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validPrices(): array
    {
        return [
            'dot decimals' => ['12.50', '12.50'],
            'comma decimals' => ['12,50', '12.50'],
            'plain integer' => ['12', '12.00'],
            'single decimal' => ['12.5', '12.50'],
            'zero' => ['0', '0.00'],
            'small comma' => ['0,99', '0.99'],
            'maximum' => ['9999999999.99', '9999999999.99'],
            'leading zeros' => ['007.50', '7.50'],
            'surrounding spaces' => ['  12,50  ', '12.50'],
        ];
    }

    #[DataProvider('validPrices')]
    public function test_product_create_normalizes_valid_prices(string $input, string $stored): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'İçecekler');

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Türk Kahvesi',
                'price' => $input,
            ])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Ürün eklendi.');

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->firstOrFail();
            $this->assertSame($stored, PriceInput::stored($product->getAttribute('price')));
            $this->assertTrue($product->is_visible);
            $this->assertTrue($product->is_available);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPrices(): array
    {
        return [
            'negative' => ['-5'],
            'thousands dot + comma' => ['1.234,56'],
            'thousands comma + dot' => ['1,234.56'],
            'three decimals' => ['12.999'],
            'trailing dot' => ['12.'],
            'leading dot' => ['.50'],
            'exponent' => ['1e3'],
            'currency text' => ['₺12'],
            'letters' => ['abc'],
            'empty' => [''],
            'blank' => ['   '],
            'double comma' => ['12,,50'],
            'too large' => ['10000000000'],
            'nan' => ['NaN'],
        ];
    }

    #[DataProvider('invalidPrices')]
    public function test_product_create_rejects_invalid_prices(mixed $input): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'İçecekler');

        $this->actingAs($made['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Türk Kahvesi',
                'price' => $input,
            ])
            ->assertSessionHasErrors(['price']);

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_product_rejects_foreign_category_and_forbidden_fields(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $foreign = $this->ownedCategory($madeB, 'Yabancı');

        $this->actingAs($madeA['owner'])
            ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                'category_id' => $foreign->getKey(),
                'name' => 'Sızma Ürün',
                'price' => '10.00',
            ])
            ->assertSessionHasErrors(['category_id']);

        foreach (['tenant_id', 'image_path', 'disk'] as $field) {
            $category = $this->ownedCategory($madeA, 'Kategori '.$field);

            $this->actingAs($madeA['owner'])
                ->post($this->menuUrl('acme', '/yonetim/menu/urunler'), [
                    'category_id' => $category->getKey(),
                    'name' => 'Deneme',
                    'price' => '10.00',
                    $field => $field === 'tenant_id' ? 999 : 'tenants/999/products/11111111-2222-3333-4444-555555555555.png',
                ])
                ->assertSessionHasErrors([$field]);
        }

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_product_show_update_delete_and_isolation(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $categoryA = $this->ownedCategory($madeA, 'Tatlılar');
        $productA = $this->ownedProduct($madeA, $categoryA, 'Sütlaç', '25.00');
        $categoryB = $this->ownedCategory($madeB, 'Yabancı');
        $productB = $this->ownedProduct($madeB, $categoryB, 'Yabancı Ürün', '5.00');

        // Same-tenant JSON read contract.
        $this->actingAs($madeA['owner'])
            ->get($this->menuUrl('acme', "/yonetim/menu/urunler/{$productA->getKey()}"))
            ->assertOk()
            ->assertJson([
                'id' => $productA->getKey(),
                'category_id' => $categoryA->getKey(),
                'name' => 'Sütlaç',
                'price' => '25.00',
            ]);

        // Foreign IDs 404 on direct read, update and delete.
        $foreign = "/yonetim/menu/urunler/{$productB->getKey()}";

        $this->actingAs($madeA['owner'])->get($this->menuUrl('acme', $foreign))->assertNotFound();
        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', $foreign), [
                'category_id' => $categoryA->getKey(),
                'name' => 'Çalındı',
                'price' => '1.00',
            ])
            ->assertNotFound();
        $this->actingAs($madeA['owner'])->delete($this->menuUrl('acme', $foreign))->assertNotFound();

        $this->assertSame('Yabancı Ürün', $productB->fresh()->name);

        // Multipart POST with _method=PATCH, exactly like the frontend sends.
        $this->actingAs($madeA['owner'])
            ->post($this->menuUrl('acme', "/yonetim/menu/urunler/{$productA->getKey()}"), [
                '_method' => 'PATCH',
                'category_id' => $categoryA->getKey(),
                'name' => 'Fırın Sütlaç',
                'description' => 'Güveçte, hafif yanık.',
                'price' => '30,00',
                'is_available' => false,
            ])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Ürün güncellendi.');

        $fresh = $productA->fresh();
        $this->assertSame('Fırın Sütlaç', $fresh->name);
        $this->assertSame('Güveçte, hafif yanık.', $fresh->description);
        $this->assertSame('30.00', PriceInput::stored($fresh->price));
        $this->assertFalse($fresh->is_available);

        // Moving a product onto a foreign category is rejected.
        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', "/yonetim/menu/urunler/{$productA->getKey()}"), [
                'category_id' => $categoryB->getKey(),
                'name' => 'Fırın Sütlaç',
                'price' => '30.00',
            ])
            ->assertSessionHasErrors(['category_id']);

        // Delete removes the row.
        $this->actingAs($madeA['owner'])
            ->delete($this->menuUrl('acme', "/yonetim/menu/urunler/{$productA->getKey()}"))
            ->assertStatus(303)
            ->assertSessionHas('status', 'Ürün silindi.');

        $this->assertNull($productA->fresh());
    }

    public function test_product_reorder_persists_within_category(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Kebaplar');
        $other = $this->ownedCategory($made, 'Pideler');

        $one = $this->ownedProduct($made, $category, 'Adana', '100.00');
        $two = $this->ownedProduct($made, $category, 'Urfa', '100.00');
        $stray = $this->ownedProduct($made, $other, 'Kıymalı', '90.00');

        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/urunler/siralama'), [
                'category_id' => $category->getKey(),
                'ids' => [$two->getKey(), $one->getKey()],
            ])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Ürün sıralaması kaydedildi.');

        $this->assertSame(0, (int) $two->fresh()->sort_order);
        $this->assertSame(1, (int) $one->fresh()->sort_order);

        // Product from another category is not a valid permutation member.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/urunler/siralama'), [
                'category_id' => $category->getKey(),
                'ids' => [$one->getKey(), $stray->getKey()],
            ])
            ->assertSessionHasErrors(['ids']);

        // Missing member is rejected too.
        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/urunler/siralama'), [
                'category_id' => $category->getKey(),
                'ids' => [$one->getKey()],
            ])
            ->assertSessionHasErrors(['ids']);
    }

    public function test_index_orders_products_by_category_then_product_order(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $second = $this->ownedCategory($made, 'İkinci');
        $first = $this->ownedCategory($made, 'Birinci');

        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/kategoriler/siralama'), [
                'ids' => [$first->getKey(), $second->getKey()],
            ])
            ->assertStatus(303);

        $b = $this->ownedProduct($made, $first, 'B Ürünü', '5.00');
        $a = $this->ownedProduct($made, $first, 'A Ürünü', '5.00');
        $this->ownedProduct($made, $second, 'C Ürünü', '5.00');

        $this->actingAs($made['owner'])
            ->patch($this->menuUrl('acme', '/yonetim/menu/urunler/siralama'), [
                'category_id' => $first->getKey(),
                'ids' => [$a->getKey(), $b->getKey()],
            ])
            ->assertStatus(303);

        $this->actingAs($made['owner'])->get($this->menuUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('menu/index')
                ->where('products.0.name', 'A Ürünü')
                ->where('products.1.name', 'B Ürünü')
                ->where('products.2.name', 'C Ürünü')
                ->where('products.2.category_id', $second->getKey())
                ->where('categories.0.name', 'Birinci')
                ->where('categories.1.name', 'İkinci')
                ->where('categories.0.products_count', 2));
    }

    public function test_reader_filters_hidden_rows_and_formats_turkish_price(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $visible = $this->ownedCategory($made, 'Görünür');
        $hiddenCategory = $this->ownedCategory($made, 'Gizli', false);
        $empty = $this->ownedCategory($made, 'Boş');

        $this->ownedProduct($made, $visible, 'Görünür Ürün', '1234.50');
        $this->ownedProduct($made, $visible, 'Tükenen Ürün', '10.00', true, false);
        $this->ownedProduct($made, $visible, 'Gizli Ürün', '10.00', false);
        $this->ownedProduct($made, $hiddenCategory, 'Gizli Kategorideki', '10.00');

        $made['tenant']->makeCurrent();

        try {
            $menu = BusinessMenuReader::forCurrent()->toArray();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertFalse($menu['is_empty']);
        $this->assertSame('acme', $menu['business']['slug']);
        $this->assertCount(1, $menu['categories']);
        $this->assertSame('Görünür', $menu['categories'][0]['name']);

        $products = $menu['categories'][0]['products'];
        $this->assertSame(['Görünür Ürün', 'Tükenen Ürün'], array_column($products, 'name'));
        $this->assertSame('1234.50', $products[0]['price']);
        $this->assertSame('1.234,50 ₺', $products[0]['price_formatted']);
        $this->assertTrue($products[0]['is_available']);
        $this->assertFalse($products[1]['is_available']);

        // Category names must never leak hidden rows, and the empty category
        // is excluded so the empty state stays accurate.
        $this->assertNotContains('Boş', array_column($menu['categories'], 'name'));
    }

    public function test_reader_reports_empty_menu_without_demo_products(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $made['tenant']->makeCurrent();

        try {
            $menu = BusinessMenuReader::forCurrent()->toArray();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertTrue($menu['is_empty']);
        $this->assertSame([], $menu['categories']);
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function ownedCategory(array $made, string $name, bool $visible = true): Category
    {
        $made['tenant']->makeCurrent();

        try {
            return Category::query()->create(['name' => $name, 'is_visible' => $visible]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function ownedProduct(
        array $made,
        Category $category,
        string $name,
        string $price,
        bool $visible = true,
        bool $available = true,
    ): Product {
        $made['tenant']->makeCurrent();

        try {
            return Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => $name,
                'price' => $price,
                'is_visible' => $visible,
                'is_available' => $available,
            ]);
        } finally {
            Tenant::forgetCurrent();
        }
    }
}
