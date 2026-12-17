<?php

namespace Tests\Feature\Menu;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

class PublicMediaRenditionTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected setUpTenancy;
    }

    protected function setUp(): void
    {
        $this->setUpTenancy();
        config(['business.media_disk' => 'local', 'cache.default' => 'array']);
        Storage::fake('local');
    }

    public function test_public_webp_rendition_reduces_product_bytes_and_leaves_the_original_unchanged(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->makeBusiness('avlu');
        $original = $this->image('webp');
        $path = $this->putImage($tenant, 'products', 'webp', $original);
        $product = $this->product($tenant, $path);
        $url = $this->tenantHost($tenant, "/medya/urun/{$product->getKey()}");

        $this->assertSame($original, $this->get($url)->assertOk()->streamedContent());

        $response = $this->get($url.'?v=opaque&w=128')->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, private');
        $bytes = $response->streamedContent();
        $response->assertHeader('Content-Length', (string) strlen($bytes));
        $this->assertLessThan(strlen($original), strlen($bytes));
        $this->assertDimensions(128, 64, $bytes);
        $this->assertSame($bytes, $this->get($url.'?w=128&v=other')->assertOk()->streamedContent());
        $this->assertDimensions(256, 128, $this->get($url.'?w=256')->assertOk()->streamedContent());

        foreach (['v=opaque', 'w=768', 'w=96', 'w=127', 'w[]=128', 'w=128.0', 'w=%20128%20'] as $query) {
            $this->assertSame($original, $this->get($url.'?'.$query)->assertOk()->streamedContent(), $query);
        }

        $ownerUrl = $this->tenantHost($tenant, "/yonetim/menu/urunler/{$product->getKey()}/gorsel?w=128");
        $this->assertSame($original, $this->actingAs($owner)->get($ownerUrl)->assertOk()->streamedContent());
        $this->assertSame($original, Storage::disk('local')->get($path));
    }

    public function test_logo_rendition_preserves_png_transparency_but_cover_stays_original(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $original = $this->image('png');
        $logo = $this->putImage($tenant, 'branding', 'png', $original);
        $cover = $this->putImage($tenant, 'branding', 'png', $original);
        $tenant->forceFill(['logo_path' => $logo, 'cover_path' => $cover])->save();
        $url = $this->tenantHost($tenant, '/medya/logo');

        $this->assertSame($original, $this->get($url)->assertOk()->streamedContent());
        $response = $this->get($url.'?w=96')->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, private');
        $bytes = $response->streamedContent();
        $response->assertHeader('Content-Length', (string) strlen($bytes));
        $this->assertLessThan(strlen($original), strlen($bytes));
        $this->assertDimensions(96, 48, $bytes);
        $image = imagecreatefromstring($bytes);
        $this->assertNotFalse($image);
        $transparent = imagecolorat($image, 0, 0);
        $this->assertNotFalse($transparent);
        $this->assertSame(127, ($transparent >> 24) & 0x7F);
        $opaque = imagecolorat($image, 95, 47);
        $this->assertNotFalse($opaque);
        $this->assertSame(0, ($opaque >> 24) & 0x7F);
        $this->assertDimensions(192, 96, $this->get($url.'?w=192')->assertOk()->streamedContent());
        $this->assertSame($original, $this->get($url.'?w=128')->assertOk()->streamedContent());
        $this->assertSame($original, $this->get($this->tenantHost($tenant, '/medya/cover?w=96'))->assertOk()->streamedContent());
    }

    public function test_warm_rendition_cannot_bypass_tenant_visibility_active_or_file_checks(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        ['tenant' => $foreign] = $this->makeBusiness('diger');
        $path = $this->putImage($tenant, 'products', 'webp', $this->image('webp'));
        $product = $this->product($tenant, $path);
        $route = "/medya/urun/{$product->getKey()}?w=128";
        $url = $this->tenantHost($tenant, $route);

        $this->assertDimensions(128, 64, $this->get($url)->assertOk()->streamedContent());
        $this->get($this->tenantHost($foreign, $route))->assertNotFound();

        $tenant->makeCurrent();

        try {
            $category = $product->category()->firstOrFail();
            $product->update(['is_visible' => false]);
            $this->get($url)->assertNotFound();

            $tenant->makeCurrent();
            $product->update(['is_visible' => true]);
            $category->update(['is_visible' => false]);
            $this->get($url)->assertNotFound();

            $tenant->makeCurrent();
            $category->update(['is_visible' => true]);
        } finally {
            Tenant::forgetCurrent();
        }

        $tenant->forceFill(['is_active' => false])->save();
        $this->get($url)->assertServiceUnavailable();

        $tenant->forceFill(['is_active' => true])->save();
        Storage::disk('local')->delete($path);
        $this->get($url)->assertNotFound();
    }

    public function test_corrupt_or_exif_oriented_sources_fall_back_to_the_original(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $jpeg = $this->image('jpg');
        // A valid little-endian EXIF block with orientation 6 (90 degrees).
        $exif = "Exif\0\0".pack('H*', '49492a0008000000010012010300010000000600000000000000');
        $oriented = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        foreach (['webp' => 'broken image', 'jpg' => $oriented] as $extension => $original) {
            $path = $this->putImage($tenant, 'products', $extension, $original);
            $product = $this->product($tenant, $path);
            $url = $this->tenantHost($tenant, "/medya/urun/{$product->getKey()}?w=128");
            $this->assertSame($original, $this->get($url)->assertOk()->streamedContent());
        }
    }

    public function test_unavailable_cache_falls_back_to_the_original(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $original = $this->image('webp');
        $path = $this->putImage($tenant, 'products', 'webp', $original);
        $product = $this->product($tenant, $path);
        $url = $this->tenantHost($tenant, "/medya/urun/{$product->getKey()}?w=128");

        Cache::shouldReceive('store')->once()->andThrow(new RuntimeException('Cache unavailable.'));
        $this->assertSame($original, $this->get($url)->assertOk()->streamedContent());
    }

    private function putImage(Tenant $tenant, string $directory, string $extension, string $bytes): string
    {
        $path = 'tenants/'.$tenant->getKey().'/'.$directory.'/'.Str::uuid().'.'.$extension;
        Storage::disk('local')->put($path, $bytes);

        return $path;
    }

    private function product(Tenant $tenant, string $path): Product
    {
        $tenant->makeCurrent();

        try {
            $category = Category::query()->create(['name' => 'Kahvaltı']);
            $product = Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Menemen',
                'price' => '85.50',
            ]);
            $product->forceFill(['image_path' => $path])->save();

            return $product;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /** @param 'webp'|'png'|'jpg' $extension */
    private function image(string $extension): string
    {
        $image = imagecreatetruecolor(512, 256);
        $this->assertNotFalse($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        $this->assertNotFalse($transparent);
        imagefill($image, 0, 0, $transparent);

        for ($x = 64; $x < 512; $x++) {
            for ($y = 0; $y < 256; $y++) {
                $color = (($x ^ $y) & 255) << 16
                    | (($x * 13 + $y * 3) & 255) << 8
                    | (($x * 71 + $y * 3) & 255);
                imagesetpixel($image, $x, $y, $color);
            }
        }

        ob_start();

        try {
            match ($extension) {
                'webp' => imagewebp($image, null, 92),
                'png' => imagepng($image),
                'jpg' => imagejpeg($image),
            };
            $bytes = ob_get_contents();
            $this->assertIsString($bytes);

            return $bytes;
        } finally {
            ob_end_clean();
        }
    }

    private function assertDimensions(int $width, int $height, string $bytes): void
    {
        $info = getimagesizefromstring($bytes);
        $this->assertNotFalse($info);

        $this->assertSame([$width, $height], [$info[0], $info[1]]);
    }
}
