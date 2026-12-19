<?php

namespace Tests\Feature\Menu;

use App\Models\User;
use App\Modules\Menu\BusinessMenuReader;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

class MenuMediaTest extends TestCase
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

    private function png(string $name = 'urun.png', int $width = 100, int $height = 100): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height);
    }

    private function oversizedPng(string $name, int $kilobytes): UploadedFile
    {
        $file = UploadedFile::fake()->image($name, 100, 100);
        $path = $file->getRealPath();
        $this->assertNotFalse($path);
        file_put_contents($path, str_repeat('0', $kilobytes * 1024), FILE_APPEND);
        clearstatcache(true, $path);

        return $file;
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function ownedCategory(array $made, string $name = 'Fotoğraflılar'): Category
    {
        $made['tenant']->makeCurrent();

        try {
            return Category::query()->create(['name' => $name]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     * @param  array<string, mixed>  $extra
     */
    private function createProduct(array $made, Category $category, array $extra = []): Product
    {
        $made['tenant']->makeCurrent();

        try {
            return Product::query()->create(array_merge([
                'category_id' => $category->getKey(),
                'name' => 'Görsel Ürün',
                'price' => '20.00',
            ], $extra));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function setImagePath(array $made, Product $product, string $path): void
    {
        // image_path is server-owned (never fillable): tests assign it the
        // same way controllers do — direct attribute write in context.
        $made['tenant']->makeCurrent();

        try {
            $product->forceFill(['image_path' => $path])->save();
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function ownerImageUrl(Product $product): string
    {
        return $this->tenantHost('acme', "/yonetim/menu/urunler/{$product->getKey()}/gorsel");
    }

    private function publicImageUrl(Product $product): string
    {
        return $this->tenantHost('acme', "/medya/urun/{$product->getKey()}");
    }

    public function test_owner_uploads_product_image_and_both_routes_serve_it(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Fotoğraflı Menemen',
                'price' => '85,50',
                'image' => $this->png(),
            ])
            ->assertStatus(303)
            ->assertSessionHas('status', 'Product added.');

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->where('name', 'Fotoğraflı Menemen')->firstOrFail();
            $path = (string) $product->image_path;
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertMatchesRegularExpression(
            '#\Atenants/'.$made['tenant']->getKey().'/products/[0-9a-f-]{36}\.png\z#',
            $path
        );
        Storage::disk('local')->assertExists($path);

        // Management index exposes the owner image URL (never the raw path).
        $this->actingAs($made['owner'])->get($this->tenantHost('acme', '/yonetim/menu'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('menu/index')
                ->where('products.0.image_url', fn (?string $url): bool => $url !== null
                    && str_starts_with((string) $url, "/yonetim/menu/urunler/{$product->getKey()}/gorsel")));

        $this->actingAs($made['owner'])->get($this->ownerImageUrl($product))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get($this->publicImageUrl($product))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // WS-C: public product media must revalidate on every reuse
        // (private, max-age=0, must-revalidate) — never no-store and never
        // a long-lived public/immutable cache.
        $publicResponse = $this->get($this->publicImageUrl($product))->assertOk();
        $publicCache = (string) $publicResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $publicCache, 'Public product media must be private.');
        $this->assertStringContainsString('max-age=0', $publicCache, 'Public product media must revalidate.');
        $this->assertStringContainsString('must-revalidate', $publicCache, 'Public product media must revalidate.');
        $this->assertStringNotContainsString('no-store', $publicCache, 'Public product media should be revalidation-cacheable.');
        $this->assertStringNotContainsString('immutable', $publicCache, 'Public product media must not be immutable.');
        $this->assertNotEmpty($publicResponse->headers->get('ETag'), 'Public product media must carry an ETag.');
    }

    public function test_hidden_product_image_serves_to_owner_but_404s_publicly(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);
        $product = $this->createProduct($made, $category, ['is_visible' => false]);

        $path = 'tenants/'.$made['tenant']->getKey().'/products/'.Str::uuid()->toString().'.png';
        Storage::disk('local')->put($path, 'fake-bytes');

        $this->setImagePath($made, $product, $path);

        // Owner preview serves hidden images ...
        $this->actingAs($made['owner'])->get($this->ownerImageUrl($product))->assertOk();

        // ... the public route does not ...
        $this->get($this->publicImageUrl($product))->assertNotFound();

        // ... and the public reader exposes a null URL instead.
        $made['tenant']->makeCurrent();

        try {
            $menu = BusinessMenuReader::forCurrent()->toArray();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertTrue($menu['is_empty']);
    }

    public function test_invalid_uploads_are_rejected_and_leave_no_file(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);

        $svg = UploadedFile::fake()->create('urun.svg', 10, 'image/svg+xml');

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'SVG Hilesi',
                'price' => '10.00',
                'image' => $svg,
            ])
            ->assertSessionHasErrors(['image']);

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Dev Görsel',
                'price' => '10.00',
                'image' => $this->oversizedPng('dev.png', 3000),
            ])
            ->assertSessionHasErrors(['image']);

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Geniş Görsel',
                'price' => '10.00',
                'image' => $this->png('genis.png', 4200, 100),
            ])
            ->assertSessionHasErrors(['image']);

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$made['tenant']->getKey().'/products'));
    }

    public function test_simultaneous_remove_and_upload_is_rejected(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);
        $product = $this->createProduct($made, $category);

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', "/yonetim/menu/urunler/{$product->getKey()}"), [
                '_method' => 'PATCH',
                'category_id' => $category->getKey(),
                'name' => 'Görsel Ürün',
                'price' => '20.00',
                'image' => $this->png(),
                'remove_image' => true,
            ])
            ->assertSessionHasErrors(['image']);

        $this->assertNull($product->fresh()->image_path);
    }

    public function test_replacing_image_deletes_old_file_only_after_commit(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Değişen Görsel',
                'price' => '15.00',
                'image' => $this->png('eski.png'),
            ])
            ->assertStatus(303);

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->where('name', 'Değişen Görsel')->firstOrFail();
            $oldPath = (string) $product->image_path;
        } finally {
            Tenant::forgetCurrent();
        }

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', "/yonetim/menu/urunler/{$product->getKey()}"), [
                '_method' => 'PATCH',
                'category_id' => $category->getKey(),
                'name' => 'Değişen Görsel',
                'price' => '15.00',
                'image' => $this->png('yeni.png'),
            ])
            ->assertStatus(303);

        $newPath = (string) $product->fresh()->image_path;

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertExists($newPath);
        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_remove_image_clears_path_and_deletes_file(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Kaldırılan Görsel',
                'price' => '15.00',
                'image' => $this->png(),
            ])
            ->assertStatus(303);

        $made['tenant']->makeCurrent();

        try {
            $product = Product::query()->where('name', 'Kaldırılan Görsel')->firstOrFail();
            $oldPath = (string) $product->image_path;
        } finally {
            Tenant::forgetCurrent();
        }

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', "/yonetim/menu/urunler/{$product->getKey()}"), [
                'category_id' => $category->getKey(),
                'name' => 'Kaldırılan Görsel',
                'price' => '15.00',
                'remove_image' => true,
            ])
            ->assertStatus(303);

        $this->assertNull($product->fresh()->image_path);
        Storage::disk('local')->assertMissing($oldPath);
        $this->actingAs($made['owner'])->get($this->ownerImageUrl($product))->assertNotFound();
    }

    public function test_delete_keeps_file_still_referenced_by_another_product(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);

        $path = 'tenants/'.$made['tenant']->getKey().'/products/'.Str::uuid()->toString().'.png';
        Storage::disk('local')->put($path, 'shared-bytes');

        $first = $this->createProduct($made, $category, ['name' => 'Birinci']);
        $second = $this->createProduct($made, $category, ['name' => 'İkinci']);

        $this->setImagePath($made, $first, $path);
        $this->setImagePath($made, $second, $path);

        $this->actingAs($made['owner'])
            ->delete($this->tenantHost('acme', "/yonetim/menu/urunler/{$first->getKey()}"))
            ->assertStatus(303);

        Storage::disk('local')->assertExists($path);

        $this->actingAs($made['owner'])
            ->delete($this->tenantHost('acme', "/yonetim/menu/urunler/{$second->getKey()}"))
            ->assertStatus(303);

        Storage::disk('local')->assertMissing($path);
    }

    public function test_cross_tenant_and_guest_image_access_is_closed(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $category = $this->ownedCategory($madeA);
        $product = $this->createProduct($madeA, $category);

        $path = 'tenants/'.$madeA['tenant']->getKey().'/products/'.Str::uuid()->toString().'.png';
        Storage::disk('local')->put($path, 'acme-bytes');

        $this->setImagePath($madeA, $product, $path);

        $gorselOnAcme = $this->tenantHost('acme', "/yonetim/menu/urunler/{$product->getKey()}/gorsel");
        $publicOnBcafe = $this->tenantHost('bcafe', "/medya/urun/{$product->getKey()}");

        // Guest is sent to login, foreign owners cannot use the owner route.
        $this->get($gorselOnAcme)->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
        $this->actingAs($madeB['owner'])->get($gorselOnAcme)
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');

        // Cross-tenant public access 404s through scoped binding.
        $this->get($publicOnBcafe)->assertNotFound();

        // A's own file is untouched by the probes.
        Storage::disk('local')->assertExists($path);
    }

    public function test_missing_file_serves_404_and_null_index_url(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made);

        $ghost = 'tenants/'.$made['tenant']->getKey().'/products/'.Str::uuid()->toString().'.png';
        $product = $this->createProduct($made, $category);
        $this->setImagePath($made, $product, $ghost);

        $this->assertFalse(TenantMediaStorage::disk()->exists($ghost));

        $this->actingAs($made['owner'])->get($this->ownerImageUrl($product))->assertNotFound();
        $this->get($this->publicImageUrl($product))->assertNotFound();

        $this->actingAs($made['owner'])->get($this->tenantHost('acme', '/yonetim/menu'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('products.0.image_url', null));
    }

    public function test_public_menu_root_renders_once_blade_lands(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->ownedCategory($made, 'Kahvaltı');
        $this->createProduct($made, $category, ['name' => 'Menemen', 'price' => '85.50']);
        $this->createProduct($made, $category, ['name' => 'Gizli Menemen', 'price' => '90.00', 'is_visible' => false]);

        $html = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();

        $this->assertStringContainsString('Menemen', $html);
        $this->assertStringNotContainsString('Gizli Menemen', $html);
    }
}
