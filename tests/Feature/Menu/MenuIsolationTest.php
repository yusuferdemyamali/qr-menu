<?php

declare(strict_types=1);

namespace Tests\Feature\Menu;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 04 hostile isolation lane (TEST-ONLY, negative focus).
 * Contract: models App\Modules\Menu\Models\Category/Product (BelongsToTenant);
 * management under {slug}.BASE_DOMAIN/yonetim/menu (owner only, mutations 303
 * to /yonetim/menu with session status); public GET {slug}.BASE_DOMAIN/ and
 * GET {slug}.BASE_DOMAIN/medya/urun/{product}. Backend lane implements
 * concurrently: every test fails closed with a clear backend-missing message
 * until models/tables/routes land. */
class MenuIsolationTest extends TestCase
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

    // ------------------------------------------------------------------
    // Guards + fixtures.
    // ------------------------------------------------------------------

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

    private function loginUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/giris');
    }

    private function makeAdmin(string $email): User
    {
        return User::factory()->create([
            'tenant_id' => null,
            'role' => User::ROLE_PLATFORM_ADMIN,
            'email' => $email,
        ]);
    }

    // ------------------------------------------------------------------
    // Same names across tenants never mix.
    // ------------------------------------------------------------------

    public function test_two_tenants_can_use_same_category_and_product_names(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $catA = $this->makeCategory($madeA['tenant'], ['name' => 'İçecekler']);
        $catB = $this->makeCategory($madeB['tenant'], ['name' => 'İçecekler']);
        $prodA = $this->makeProduct($madeA['tenant'], $catA, ['name' => 'Latte', 'price' => '45.00']);
        $prodB = $this->makeProduct($madeB['tenant'], $catB, ['name' => 'Latte', 'price' => '50.00']);

        $this->assertNotSame($catA->getKey(), $catB->getKey());
        $this->assertNotSame($prodA->getKey(), $prodB->getKey());

        $this->actingAs($madeA['owner'])->get($this->menuUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('menu/index')
                ->where('categories.0.name', 'İçecekler')
                ->where('products.0.name', 'Latte')
                ->where('products.0.price', '45.00'));

        $this->actingAs($madeB['owner'])->get($this->menuUrl('bcafe'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('categories.0.name', 'İçecekler')
                ->where('products.0.name', 'Latte')
                ->where('products.0.price', '50.00'));

        // Public menus are disjoint too.
        $this->get($this->tenantHost('acme', '/'))->assertOk()->assertSee('45,00', false);
        $this->get($this->tenantHost('bcafe', '/'))->assertOk()->assertSee('50,00', false);
    }

    // ------------------------------------------------------------------
    // Foreign ID guessing: direct GET/PATCH/DELETE resolve to 404.
    // ------------------------------------------------------------------

    public function test_foreign_category_ids_are_unreachable_for_get_patch_delete(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $foreign = $this->makeCategory($madeB['tenant'], ['name' => 'Gizli']);

        $base = $this->menuUrl('acme', '/kategoriler/'.$foreign->getKey());

        $this->actingAs($madeA['owner'])->get($base)->assertNotFound();
        $this->actingAs($madeA['owner'])
            ->patch($base, ['name' => 'Çalıntı', 'sort_order' => 0, 'is_visible' => true], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->actingAs($madeA['owner'])->delete($base)->assertNotFound();

        $this->assertSame('Gizli', $foreign->fresh()->name);
    }

    public function test_foreign_product_ids_are_unreachable_for_get_patch_delete(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $catB = $this->makeCategory($madeB['tenant']);
        $foreign = $this->makeProduct($madeB['tenant'], $catB, ['name' => 'Gizli Ürün']);

        $base = $this->menuUrl('acme', '/urunler/'.$foreign->getKey());

        $this->actingAs($madeA['owner'])->get($base)->assertNotFound();
        $this->actingAs($madeA['owner'])
            ->patch($base, [
                'category_id' => $this->makeCategory($madeA['tenant'])->getKey(),
                'name' => 'Çalıntı',
                'price' => '1.00',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->actingAs($madeA['owner'])->delete($base)->assertNotFound();

        $this->assertSame('Gizli Ürün', $foreign->fresh()->name);
    }

    public function test_product_cannot_be_linked_to_a_foreign_category(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $catA = $this->makeCategory($madeA['tenant']);
        $foreignCat = $this->makeCategory($madeB['tenant'], ['name' => 'Yabancı']);

        // Create with a foreign category is rejected and stores nothing.
        $this->actingAs($madeA['owner'])
            ->post($this->menuUrl('acme', '/urunler'), [
                'category_id' => $foreignCat->getKey(),
                'name' => 'Sızma',
                'price' => '9.99',
                'sort_order' => 0,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category_id');

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->where('name', 'Sızma')->count());
        } finally {
            Tenant::forgetCurrent();
        }

        // Re-linking an owned product onto a foreign category is rejected too.
        $product = $this->makeProduct($madeA['tenant'], $catA, ['name' => 'Sahipli']);

        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/urunler/'.$product->getKey()), [
                'category_id' => $foreignCat->getKey(),
                'name' => 'Sahipli',
                'price' => '9.99',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category_id');

        $this->assertSame($catA->getKey(), $product->fresh()->category_id);
    }

    public function test_reorder_with_foreign_ids_is_rejected_without_partial_update(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $catA1 = $this->makeCategory($madeA['tenant'], ['name' => 'A1', 'sort_order' => 0]);
        $catA2 = $this->makeCategory($madeA['tenant'], ['name' => 'A2', 'sort_order' => 1]);
        $foreign = $this->makeCategory($madeB['tenant'], ['name' => 'Yabancı']);

        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/kategoriler/siralama'), [
                'ids' => [$catA2->getKey(), $foreign->getKey()],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame(0, $catA1->fresh()->sort_order);
        $this->assertSame(1, $catA2->fresh()->sort_order);

        $prodA = $this->makeProduct($madeA['tenant'], $catA1, ['name' => 'P1', 'sort_order' => 0]);
        $foreignProd = $this->makeProduct($madeB['tenant'], $foreign, ['name' => 'YP', 'sort_order' => 0]);

        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/urunler/siralama'), [
                'category_id' => $catA1->getKey(),
                'ids' => [$foreignProd->getKey()],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame(0, $prodA->fresh()->sort_order);
        $this->assertSame($catA1->getKey(), $prodA->fresh()->category_id);
    }

    // ------------------------------------------------------------------
    // Session / role matrix: guest, foreign owner, platform admin.
    // ------------------------------------------------------------------

    public function test_guest_foreign_owner_and_platform_admin_cannot_manage_menu(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $admin = $this->makeAdmin('owner@admin.test');
        $category = $this->makeCategory($madeA['tenant'], ['name' => 'Korunan']);

        $index = $this->menuUrl('acme');
        $member = $this->menuUrl('acme', '/kategoriler/'.$category->getKey());

        // Guests are sent to the tenant login for reads and writes.
        $this->get($index)->assertRedirect($this->loginUrl('acme'));
        $this->get($member)->assertRedirect($this->loginUrl('acme'));
        $this->post($index.'/kategoriler', ['name' => 'X'])->assertRedirect($this->loginUrl('acme'));
        $this->delete($member)->assertRedirect($this->loginUrl('acme'));

        // A valid session replayed on another tenant host is rejected.
        $this->actingAs($madeB['owner'])->get($index)->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($madeB['owner'])->get($member)->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($madeB['owner'])->post($index.'/kategoriler', ['name' => 'X'])->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($madeB['owner'])->delete($member)->assertRedirect($this->loginUrl('acme'));

        // Platform admins can never enter a tenant panel as owners.
        $this->actingAs($admin)->get($index)->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($admin)->get($member)->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($admin)->delete($member)->assertRedirect($this->loginUrl('acme'));

        $this->assertSame('Korunan', $category->fresh()->name);
        $this->assertTrue($category->fresh()->exists);
    }

    // ------------------------------------------------------------------
    // Missing context: fail-closed queries and writes.
    // ------------------------------------------------------------------

    public function test_model_queries_and_writes_fail_closed_without_context(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($madeA['tenant'], ['name' => 'Bağlamlı']);
        $product = $this->makeProduct($madeA['tenant'], $category, ['name' => 'Bağlamlı Ürün']);

        Tenant::forgetCurrent();

        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, Product::query()->count());
        $this->assertNull(Category::query()->find($category->getKey()));
        $this->assertNull(Product::query()->find($product->getKey()));

        try {
            Category::query()->create(['name' => 'Bağlamsız', 'sort_order' => 0]);
            $this->fail('Category creation without a tenant context must throw.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            Product::query()->create(['category_id' => $category->getKey(), 'name' => 'X', 'price' => '1.00', 'sort_order' => 0]);
            $this->fail('Product creation without a tenant context must throw.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        // Cross-tenant writes are refused even when the row is forced into hand.
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $madeB['tenant']->makeCurrent();

        try {
            /** @var Category $unscoped */
            $unscoped = Category::query()->withoutGlobalScopes()->findOrFail($category->getKey());

            try {
                $unscoped->update(['name' => 'Kaçırıldı']);
                $this->fail('Cross-tenant category update must throw.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }

            /** @var Product $unscopedProduct */
            $unscopedProduct = Product::query()->withoutGlobalScopes()->findOrFail($product->getKey());

            try {
                $unscopedProduct->delete();
                $this->fail('Cross-tenant product delete must throw.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame('Bağlamlı', $category->fresh()->name);
        $this->assertTrue($product->fresh()->exists);
    }

    // ------------------------------------------------------------------
    // Forged server-side fields are never authoritative.
    // ------------------------------------------------------------------

    public function test_forged_tenant_id_image_path_and_disk_are_rejected(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $category = $this->makeCategory($madeA['tenant']);

        foreach (['tenant_id', 'image_path', 'disk'] as $field) {
            $response = $this->actingAs($madeA['owner'])
                ->post($this->menuUrl('acme', '/urunler'), [
                    'category_id' => $category->getKey(),
                    'name' => 'Dürüst Ürün',
                    'price' => '5.00',
                    'sort_order' => 0,
                    $field => $field === 'tenant_id' ? $madeB['tenant']->getKey() : 'tenants/'.$madeB['tenant']->getKey().'/products/11111111-2222-3333-4444-555555555555.png',
                ], ['Accept' => 'application/json']);

            $response->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->where('name', 'Dürüst Ürün')->count());
        } finally {
            Tenant::forgetCurrent();
        }

        $product = $this->makeProduct($madeA['tenant'], $category, ['name' => 'Sahipli']);

        $this->actingAs($madeA['owner'])
            ->patch($this->menuUrl('acme', '/urunler/'.$product->getKey()), [
                'category_id' => $category->getKey(),
                'name' => 'Sahipli',
                'price' => '5.00',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
                'tenant_id' => $madeB['tenant']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tenant_id');

        $fresh = $product->fresh();
        $this->assertSame($madeA['tenant']->getKey(), $fresh->tenant_id);
        $this->assertNull($fresh->image_path);
    }

    // ------------------------------------------------------------------
    // Stored foreign file paths never leak across tenants.
    // ------------------------------------------------------------------

    public function test_stored_foreign_product_path_serves_404_and_null_url(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $catA = $this->makeCategory($madeA['tenant']);
        $catB = $this->makeCategory($madeB['tenant']);

        $bytes = $this->gdPngBytes(80, 60);
        $file = $this->uploadFile('gercek.png', $bytes, 'image/png');

        $created = $this->actingAs($madeB['owner'])
            ->post($this->menuUrl('bcafe', '/urunler'), [
                'category_id' => $catB->getKey(),
                'name' => 'B Foto',
                'price' => '7.00',
                'sort_order' => 0,
                'image' => $file,
            ]);

        $this->assertLessThan(400, $created->status(), 'Valid product image upload must not error.');

        $madeB['tenant']->makeCurrent();

        try {
            /** @var Product $bProduct */
            $bProduct = Product::query()->where('name', 'B Foto')->firstOrFail();
            $bPath = (string) $bProduct->image_path;
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertNotSame('', $bPath);

        $aProduct = $this->makeProduct($madeA['tenant'], $catA, ['name' => 'A Ürün']);

        // BelongsToTenant is fail-closed on save: poisoning the stored path
        // needs the owning tenant context, exactly like production code.
        $madeA['tenant']->makeCurrent();

        try {
            $aProduct->forceFill(['image_path' => $bPath])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        // Public image endpoint: poisoned reference answers 404 ...
        $this->get($this->tenantHost('acme', '/medya/urun/'.$aProduct->getKey()))->assertNotFound();

        // ... the public menu exposes a null image URL instead of B's file ...
        $this->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertViewHas('menu', fn (array $menu): bool => $this->assertMenuImageNull($menu, $aProduct->getKey()));

        // ... while B's own image keeps working.
        $this->get($this->tenantHost('bcafe', '/medya/urun/'.$bProduct->getKey()))->assertOk();

        // Sibling-prefix escape must not match either.
        $sibling = 'tenants/'.$madeA['tenant']->getKey().'0/products/11111111-2222-3333-4444-555555555555.png';
        $madeA['tenant']->makeCurrent();

        try {
            $aProduct->forceFill(['image_path' => $sibling])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->get($this->tenantHost('acme', '/medya/urun/'.$aProduct->getKey()))->assertNotFound();
    }

    public function test_public_product_image_matrix_returns_404(): void
    {
        $this->requireMenuBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $other = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $visibleCat = $this->makeCategory($made['tenant'], ['name' => 'Görünür']);
        $hiddenCat = $this->makeCategory($made['tenant'], ['name' => 'Gizli', 'is_visible' => false]);

        $hiddenProduct = $this->makeProduct($made['tenant'], $visibleCat, ['name' => 'Gizli Ürün', 'is_visible' => false]);
        $hiddenCatProduct = $this->makeProduct($made['tenant'], $hiddenCat, ['name' => 'Gizli Kategori Ürünü']);
        $foreignCat = $this->makeCategory($other['tenant']);
        $foreignProduct = $this->makeProduct($other['tenant'], $foreignCat, ['name' => 'Yabancı']);

        $imageHost = fn (string $slug, int|string $id): string => $this->tenantHost($slug, '/medya/urun/'.$id);

        foreach ([
            $imageHost('acme', $hiddenProduct->getKey()),
            $imageHost('acme', $hiddenCatProduct->getKey()),
            $imageHost('acme', $foreignProduct->getKey()),
            $imageHost('bcafe', $hiddenProduct->getKey()),
            $imageHost('acme', 999999999),
            'http://'.config('app.base_domain').'/medya/urun/'.$hiddenProduct->getKey(),
            'http://unknown.'.config('app.base_domain').'/medya/urun/'.$hiddenProduct->getKey(),
        ] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_management_gorsel_is_owner_only_but_allows_hidden_photo(): void
    {
        $this->requireMenuBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $category = $this->makeCategory($madeA['tenant']);

        $bytes = $this->gdPngBytes(80, 60);
        $created = $this->actingAs($madeA['owner'])
            ->post($this->menuUrl('acme', '/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Fotoğraflı',
                'price' => '11.00',
                'sort_order' => 0,
                'image' => $this->uploadFile('foto.png', $bytes, 'image/png'),
            ]);

        $this->assertLessThan(400, $created->status(), 'Valid product image upload must not error.');

        $madeA['tenant']->makeCurrent();

        try {
            /** @var Product $product */
            $product = Product::query()->where('name', 'Fotoğraflı')->firstOrFail();
            $product->update(['is_visible' => false]);
        } finally {
            Tenant::forgetCurrent();
        }

        $gorsel = $this->menuUrl('acme', '/urunler/'.$product->getKey().'/gorsel');

        // Hidden from the public ...
        $this->get($this->tenantHost('acme', '/medya/urun/'.$product->getKey()))->assertNotFound();

        // ... but the owner preview still serves it.
        $ownerResponse = $this->actingAs($madeA['owner'])->get($gorsel);
        $ownerResponse->assertOk();
        $this->assertStringStartsWith('image/', (string) $ownerResponse->headers->get('Content-Type'));

        // Guests, foreign owners and platform admins are redirected to login.
        // NOTE: actingAs persists for later calls in the same test, so the
        // session is explicitly logged out before the guest assertion.
        Auth::guard('web')->logout();
        $this->get($gorsel)->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($madeB['owner'])->get($gorsel)->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($this->makeAdmin('owner@gorsel.test'))->get($gorsel)->assertRedirect($this->loginUrl('acme'));
    }

    // ------------------------------------------------------------------
    // Fixture image crafting (GD only, no new packages).
    // ------------------------------------------------------------------

    private function gdPngBytes(int $width, int $height): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->fail('GD extension is required to craft image fixtures.');
        }

        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        $color = imagecolorallocate($image, 12, 34, 56);

        if ($color === false) {
            imagedestroy($image);
            $this->fail('GD failed to allocate the fixture color.');
        }

        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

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
    private function assertMenuImageNull(array $menu, int|string $productId): bool
    {
        /** @var array<int, array<string, mixed>> $categories */
        $categories = $menu['categories'] ?? [];
        $wanted = (int) $productId;

        foreach ($categories as $category) {
            /** @var array<int, array<string, mixed>> $products */
            $products = $category['products'] ?? [];

            foreach ($products as $product) {
                if ((int) ($product['id'] ?? -1) === $wanted) {
                    $this->assertNull($product['image_url'] ?? null, 'Foreign image reference must surface as null URL.');

                    return true;
                }
            }
        }

        // A null-URL product that vanished from the menu entirely is also safe.
        return true;
    }

    /**
     * @phpstan-ignore-next-line Unused helper kept symmetric with sibling lanes.
     */
    private function assertModelInstance(Model $model): void
    {
        $this->assertTrue($model->exists);
    }
}
