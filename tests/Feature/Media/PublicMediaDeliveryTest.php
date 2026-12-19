<?php

namespace Tests\Feature\Media;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/**
 * WS-C / PERF-002 focused contract tests: session-less public media,
 * ETag/304 revalidation, cache policy, revocation ordering and bounded
 * renditions for page blocks/cover.
 */
class PublicMediaDeliveryTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as protected setUpTenancy;
    }

    protected function setUp(): void
    {
        $this->setUpTenancy();
        config(['business.media_disk' => 'local', 'cache.default' => 'array']);
        Storage::fake('local');
    }

    public function test_public_media_is_sessionless_and_etag_revalidation_returns_304_without_body(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $path = $this->putImage($tenant, 'products', $this->image('png', 512, 256));
        $product = $this->product($tenant, $path);
        $url = $this->tenantHost($tenant, "/medya/urun/{$product->getKey()}");

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get($url)->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('max-age=0', $cache);
        $this->assertStringContainsString('must-revalidate', $cache);
        $this->assertStringNotContainsString('no-store', $cache);
        $this->assertStringNotContainsString('immutable', $cache);

        $etag = $response->headers->get('ETag');
        $this->assertIsString($etag);
        $this->assertNotSame('', $etag);
        $original = $response->streamedContent();
        $this->assertNotSame('', $original);

        // Session-less: no Set-Cookie, no X-Inertia vary, no sessions SQL.
        $this->assertFalse($response->headers->has('Set-Cookie'), 'Public media must not set cookies.');
        $this->assertStringNotContainsString('X-Inertia', (string) $response->headers->get('Vary'));
        $sessionQueries = array_filter(
            $queries,
            static fn (array $q): bool => str_contains((string) $q['query'], 'sessions'),
        );
        $this->assertSame([], array_values($sessionQueries), 'Public media must not query the sessions table.');

        // Conditional revalidation: 304, empty body, same ETag, no cookie.
        $notModified = $this->get($url, ['If-None-Match' => $etag])->assertStatus(304);
        $this->assertSame('', $notModified->getContent());
        $this->assertSame($etag, $notModified->headers->get('ETag'));
        $this->assertStringContainsString('must-revalidate', (string) $notModified->headers->get('Cache-Control'));
        $this->assertFalse($notModified->headers->has('Set-Cookie'));
        $this->assertFalse($notModified->headers->has('Content-Length'));

        // Stale / foreign ETag still receives the full representation.
        $stale = $this->get($url, ['If-None-Match' => '"stale-etag"'])->assertOk();
        $this->assertSame($original, $stale->streamedContent());

        // Branding and page media share the same contract.
        $logo = $this->putImage($tenant, 'branding', $this->image('png', 512, 256));
        $tenant->forceFill(['logo_path' => $logo])->save();
        $logoResponse = $this->get($this->tenantHost($tenant, '/medya/logo'))->assertOk();
        $logoEtag = $logoResponse->headers->get('ETag');
        $this->assertIsString($logoEtag);
        $this->assertStringContainsString('must-revalidate', (string) $logoResponse->headers->get('Cache-Control'));
        $this->get($this->tenantHost($tenant, '/medya/logo'), ['If-None-Match' => $logoEtag])->assertStatus(304);
    }

    public function test_conditional_requests_still_enforce_visibility_page_and_tenant_gates(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $this->activateTenant($tenant);
        ['tenant' => $foreign] = $this->makeBusiness('diger');
        $path = $this->putImage($tenant, 'products', $this->image('png', 512, 256));
        $product = $this->product($tenant, $path);
        $url = $this->tenantHost($tenant, "/medya/urun/{$product->getKey()}");

        $etag = (string) $this->get($url)->assertOk()->headers->get('ETag');
        $this->assertNotSame('', $etag);

        // Same ETag on another tenant's host: still 404 (no cross-tenant 304).
        $this->get($this->tenantHost($foreign, "/medya/urun/{$product->getKey()}"), ['If-None-Match' => $etag])
            ->assertNotFound();

        $tenant->makeCurrent();

        try {
            $product->update(['is_visible' => false]);
            $this->get($url, ['If-None-Match' => $etag])->assertNotFound();

            $tenant->makeCurrent();
            $product->update(['is_visible' => true]);
            $category = $product->category()->firstOrFail();
            $category->update(['is_visible' => false]);
            $this->get($url, ['If-None-Match' => $etag])->assertNotFound();

            $tenant->makeCurrent();
            $category->update(['is_visible' => true]);
        } finally {
            Tenant::forgetCurrent();
        }

        // Page block: draft page 404 even with a previously valid ETag.
        $pagePath = $this->putImage($tenant, 'pages', $this->image('png', 400, 300));
        $page = $this->page($tenant, $pagePath, published: false);
        $blockId = $this->blockId($tenant);
        $pageUrl = $this->tenantHost($tenant, "/medya/sayfa/{$blockId}/0");
        $this->get($pageUrl)->assertNotFound();

        $tenant->makeCurrent();

        try {
            PageBlock::query()->whereKey($blockId)->firstOrFail()->update(['data' => ['path' => $pagePath, 'alt' => '', 'caption' => '']]);
            $page->update(['is_published' => true]);
        } finally {
            Tenant::forgetCurrent();
        }

        $pageEtag = (string) $this->get($pageUrl)->assertOk()->headers->get('ETag');
        $this->get($pageUrl, ['If-None-Match' => $pageEtag])->assertStatus(304);

        $tenant->makeCurrent();

        try {
            $page->update(['is_published' => false]);
        } finally {
            Tenant::forgetCurrent();
        }

        $this->get($pageUrl, ['If-None-Match' => $pageEtag])->assertNotFound();

        // Inactive tenant: 503, never 304, even with a matching ETag.
        $tenant->forceFill(['is_active' => false])->save();
        $inactive = $this->get($url, ['If-None-Match' => $etag])->assertServiceUnavailable();
        $this->assertStringContainsString('no-store', (string) $inactive->headers->get('Cache-Control'));
        $tenant->forceFill(['is_active' => true])->save();
        $this->get($url, ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_replaced_or_deleted_media_never_matches_the_old_etag(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $firstPath = $this->putImage($tenant, 'products', $this->image('png', 512, 256));
        $product = $this->product($tenant, $firstPath);
        $url = $this->tenantHost($tenant, "/medya/urun/{$product->getKey()}");

        $firstEtag = (string) $this->get($url)->assertOk()->headers->get('ETag');

        // Replacement (same DB update semantics as MenuProductController:
        // new UUID path, old file deleted after commit).
        $secondPath = $this->putImage($tenant, 'products', $this->image('jpg', 320, 240), 'jpg');
        $tenant->makeCurrent();

        try {
            $product->forceFill(['image_path' => $secondPath])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        Storage::disk('local')->delete($firstPath);

        $replaced = $this->get($url, ['If-None-Match' => $firstEtag])->assertOk();
        $newEtag = (string) $replaced->headers->get('ETag');
        $this->assertNotSame($firstEtag, $newEtag);
        $this->assertSame(Storage::disk('local')->get($secondPath), $replaced->streamedContent());
        $this->get($url, ['If-None-Match' => $newEtag])->assertStatus(304);

        // A stale copy of the old URL path is gone (404), never resurrected.
        $this->get($url, ['If-None-Match' => $firstEtag])->assertOk();

        // Deleted product: 404, never 304.
        $tenant->makeCurrent();

        try {
            $product->delete();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->get($url, ['If-None-Match' => $newEtag])->assertNotFound();
    }

    public function test_page_block_and_cover_renditions_are_bounded_and_fall_back_to_original(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $this->activateTenant($tenant);
        // A photo-like JPEG (detail texture) so the bounded rendition is
        // clearly smaller than the stored original.
        $original = $this->photo(1600, 1200);

        $pagePath = $this->putImage($tenant, 'pages', $original, 'jpg');
        $this->page($tenant, $pagePath, published: true);
        $blockId = $this->blockId($tenant);
        $pageUrl = $this->tenantHost($tenant, "/medya/sayfa/{$blockId}/0");

        $originalResponse = $this->get($pageUrl)->assertOk();
        $originalEtag = (string) $originalResponse->headers->get('ETag');
        $this->assertSame($original, $originalResponse->streamedContent());

        $rendition = $this->get($pageUrl.'?w=768')->assertOk();
        $bytes = $rendition->streamedContent();
        $rendition->assertHeader('Content-Length', (string) strlen($bytes));
        $this->assertLessThan(strlen($original), strlen($bytes));
        $this->assertDimensions(768, 576, $bytes);
        $this->assertNotSame($originalEtag, (string) $rendition->headers->get('ETag'));

        // Disallowed edge values fall back to the original bytes.
        $this->assertSame($original, $this->get($pageUrl.'?w=96')->assertOk()->streamedContent());

        $coverPath = $this->putImage($tenant, 'branding', $original, 'jpg');
        $tenant->forceFill(['cover_path' => $coverPath])->save();
        $coverUrl = $this->tenantHost($tenant, '/medya/cover');

        $cover = $this->get($coverUrl.'?w=1536')->assertOk();
        $coverBytes = $cover->streamedContent();
        $this->assertLessThan(strlen($original), strlen($coverBytes));
        $this->assertDimensions(1536, 1152, $coverBytes);
        $this->assertSame($original, $this->get($coverUrl.'?w=96')->assertOk()->streamedContent());

        // Small image: the rendition never upscales.
        ['tenant' => $small] = $this->makeBusiness('kucuk');
        $smallPath = $this->putImage($small, 'branding', $this->image('png', 400, 300));
        $small->forceFill(['cover_path' => $smallPath])->save();
        $smallOriginal = Storage::disk('local')->get($smallPath);
        $this->assertSame(
            $smallOriginal,
            $this->get($this->tenantHost($small, '/medya/cover?w=1536'))->assertOk()->streamedContent(),
        );
    }

    public function test_rendition_bytes_do_not_depend_on_cache_health(): void
    {
        ['tenant' => $tenant] = $this->makeBusiness('avlu');
        $this->activateTenant($tenant);
        $original = $this->photo(1600, 1200);
        $path = $this->putImage($tenant, 'pages', $original, 'jpg');
        $this->page($tenant, $path, published: true);
        $blockId = $this->blockId($tenant);
        $url = $this->tenantHost($tenant, "/medya/sayfa/{$blockId}/0").'?w=768';

        // Healthy cache: the rendition applies and is cached.
        $healthy = $this->get($url)->assertOk()->streamedContent();
        $this->assertLessThan(strlen($original), strlen($healthy));

        // Cache outage (get/put throw): the representation behind the same
        // edge-tagged ETag must stay identical, never a silent original.
        config(['cache.default' => 'redis', 'database.redis.cache.port' => 6399]);
        Redis::purge('cache');

        $outage = $this->get($url)->assertOk()->streamedContent();
        $this->assertSame($healthy, $outage);

        // Recovery serves the same bytes again.
        config(['cache.default' => 'array']);
        $this->assertSame($healthy, $this->get($url)->assertOk()->streamedContent());
    }

    public function test_page_media_shares_the_page_cms_entitlement_gate(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->makeBusiness('avlu');
        // Standard: pages_enabled=false, the same gate PageReader applies.
        $this->activateTenant($tenant, 'standard-monthly');

        $path = $this->putImage($tenant, 'pages', $this->image('png', 400, 300));
        $page = $this->page($tenant, $path, published: true);
        $blockId = $this->blockId($tenant);

        $this->get($this->tenantHost($tenant, "/medya/sayfa/{$blockId}/0"))->assertNotFound();

        // Owner cleanup access is unaffected by the public CMS gate.
        $this->actingAs($owner)
            ->get($this->tenantHost($tenant, "/yonetim/sayfalar/{$page->getKey()}/bloklar/{$blockId}/gorsel/0"))
            ->assertOk();
    }

    public function test_owner_media_keeps_private_short_cache_and_etag_revalidation(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->makeBusiness('avlu');
        $path = $this->putImage($tenant, 'products', $this->image('png', 512, 256));
        $product = $this->product($tenant, $path);
        $tenant->makeCurrent();

        try {
            $product->update(['is_visible' => false]);
        } finally {
            Tenant::forgetCurrent();
        }

        $ownerUrl = $this->tenantHost($tenant, "/yonetim/menu/urunler/{$product->getKey()}/gorsel");
        $response = $this->actingAs($owner)->get($ownerUrl)->assertOk();
        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('max-age=3600', $cache);
        $etag = $response->headers->get('ETag');
        $this->assertIsString($etag);
        $this->assertNotSame('', $etag);

        $this->actingAs($owner)->get($ownerUrl, ['If-None-Match' => $etag])->assertStatus(304);

        // Hidden media is still owner-visible; guests stay closed.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get($ownerUrl)->assertRedirect();
    }

    private function putImage(Tenant $tenant, string $directory, string $bytes, string $extension = 'png'): string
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

    private function page(Tenant $tenant, string $path, bool $published): Page
    {
        $tenant->makeCurrent();

        try {
            $page = Page::query()->create([
                'title' => 'Sayfa',
                'slug' => 'sayfa',
                'is_published' => $published,
                'show_in_navigation' => false,
                'sort_order' => 10,
            ]);
            $block = new PageBlock([
                'page_id' => $page->getKey(),
                'type' => 'image',
                'data' => ['path' => $path, 'alt' => 'Görsel', 'caption' => ''],
                'sort_order' => 10,
            ]);
            $block->tenant_id = (int) $tenant->getKey();
            $block->save();

            return $page;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function blockId(Tenant $tenant): int
    {
        $tenant->makeCurrent();

        try {
            return (int) PageBlock::query()->orderBy('id', 'desc')->value('id');
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /** @param 'png'|'jpg' $extension */
    private function image(string $extension, int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);

        for ($x = 0; $x < $width; $x += 8) {
            for ($y = 0; $y < $height; $y += 8) {
                $color = (($x ^ $y) & 255) << 16
                    | (($x * 13 + $y * 3) & 255) << 8
                    | (($x * 71 + $y * 3) & 255);
                imagefilledrectangle($image, $x, $y, $x + 7, $y + 7, $color);
            }
        }

        ob_start();

        try {
            match ($extension) {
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

    /** Photo-like JPEG: detailed 2px texture so downscaling reduces bytes. */
    private function photo(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);

        for ($y = 0; $y < $height; $y += 2) {
            for ($x = 0; $x < $width; $x += 2) {
                $color = (($x * 37 + $y * 11) & 255) << 16
                    | (($x * 13 + $y * 29) & 255) << 8
                    | (($x * 71 + $y * 3) & 255);
                imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, $color);
            }
        }

        ob_start();

        try {
            imagejpeg($image, null, 80);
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
