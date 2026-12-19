<?php

declare(strict_types=1);

namespace Tests\Feature\Pages;

use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 06 page media lane (TEST-ONLY). JPEG/PNG/WebP, 2 MB, 4096px;
 * server-owned paths under tenants/{id}/pages/; type immutable. */
class PageMediaTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesPageFixtures;
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    private function oversizedPng(string $name, int $kilobytes): UploadedFile
    {
        $file = $this->pngUpload($name);
        $path = $file->getRealPath();
        $this->assertNotFalse($path);
        file_put_contents($path, str_repeat('0', $kilobytes * 1024), FILE_APPEND);
        clearstatcache(true, $path);

        return $file;
    }

    public function test_image_block_upload_serves_public_and_owner_routes(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'galeri']);

        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'Vitrin', 'caption' => 'Ön cephe'], ['image' => $this->pngUpload()]);

        $data = $this->blockData($made['tenant'], $block);
        $this->assertSame('Vitrin', $data['alt'] ?? null);
        $this->assertSame('Ön cephe', $data['caption'] ?? null);
        $this->assertMatchesRegularExpression(
            '#\Atenants/'.$made['tenant']->getKey().'/pages/[0-9a-f-]{36}\.png\z#',
            (string) ($data['path'] ?? '')
        );
        Storage::disk('local')->assertExists((string) $data['path']);

        $public = $this->publicPageImageUrl('acme', $block->getKey(), 0);
        $response = $this->get($public);
        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        // WS-C: public page media revalidates on every reuse via ETag
        // (private, max-age=0, must-revalidate); directive order is
        // normalized by Symfony, so assert directives individually.
        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('max-age=0', $cache);
        $this->assertStringContainsString('must-revalidate', $cache);
        $this->assertStringNotContainsString('no-store', $cache);
        $this->assertNotEmpty($response->headers->get('ETag'));

        $this->actingAs($made['owner'])
            ->get($this->ownerGorselUrl('acme', $page->getKey(), $block->getKey(), 0))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $ownerCache = (string) $this->actingAs($made['owner'])
            ->get($this->ownerGorselUrl('acme', $page->getKey(), $block->getKey(), 0))
            ->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $ownerCache);
        $this->assertStringContainsString('max-age=3600', $ownerCache);

        // Out-of-range slots 404.
        $this->get($this->publicPageImageUrl('acme', $block->getKey(), 1))->assertNotFound();
    }

    public function test_draft_page_media_is_closed_publicly_but_open_to_owner(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'taslak', 'is_published' => false]);
        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'Gizli'], ['image' => $this->pngUpload()]);

        $this->get($this->publicPageImageUrl('acme', $block->getKey(), 0))->assertNotFound();

        $this->actingAs($made['owner'])
            ->get($this->ownerGorselUrl('acme', $page->getKey(), $block->getKey(), 0))
            ->assertOk();

        // The public page DTO exposes no usable image URLs while drafted.
        $this->actingAs($made['owner'])->patch($this->pagesUrl('acme', '/'.$page->getKey()), [
            'title' => 'Hakkımızda',
            'slug' => 'taslak',
            'is_published' => true,
            'show_in_navigation' => false,
            'sort_order' => 0,
        ])->assertRedirect();

        $this->get($this->publicPageImageUrl('acme', $block->getKey(), 0))->assertOk();
    }

    public function test_gallery_replace_semantics_and_file_cleanup(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'fotograflar']);

        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'gallery',
            ['items' => [['alt' => 'Bir', 'caption' => ''], ['alt' => 'İki', 'caption' => '']]],
            ['images' => [$this->pngUpload('g1.png'), $this->pngUpload('g2.png')]]);

        $first = $this->blockData($made['tenant'], $block);
        $this->assertCount(2, $first['items'] ?? []);
        $oldPaths = array_column($first['items'], 'path');
        $this->assertCount(2, $oldPaths);
        foreach ($oldPaths as $path) {
            Storage::disk('local')->assertExists($path);
        }

        // Metadata-only update preserves current own paths and files.
        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page->getKey(), $block->getKey()), [
            'data' => ['items' => [['alt' => 'Bir Yeni', 'caption' => ''], ['alt' => 'İki', 'caption' => '']]],
        ])->assertRedirect();

        $kept = $this->blockData($made['tenant'], $block);
        $this->assertSame($oldPaths, array_column($kept['items'], 'path'), 'No-file updates must preserve paths.');
        $this->assertSame('Bir Yeni', $kept['items'][0]['alt']);

        // Uploading fully replaces the gallery: old files are deleted.
        $this->actingAs($made['owner'])->post($this->blockUrl('acme', $page->getKey(), $block->getKey()), [
            '_method' => 'PATCH',
            'data' => ['items' => [['alt' => 'Tek', 'caption' => '']]],
            'images' => [$this->pngUpload('yeni.png')],
        ])->assertRedirect();

        $replaced = $this->blockData($made['tenant'], $block);
        $this->assertCount(1, $replaced['items'] ?? []);
        $this->assertNotContains($replaced['items'][0]['path'], $oldPaths);
        Storage::disk('local')->assertExists($replaced['items'][0]['path']);
        foreach ($oldPaths as $path) {
            Storage::disk('local')->assertMissing($path);
        }
    }

    public function test_block_type_is_immutable(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'sabit']);
        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Orijinal']);

        // Type is not an accepted update key at all: echoing it back is
        // rejected as unknown (keyed by field), so the type can never move.
        $this->actingAs($made['owner'])
            ->patch($this->blockUrl('acme', $page->getKey(), $block->getKey()), [
                'type' => 'heading',
                'data' => ['text' => 'Orijinal', 'level' => 2],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');

        $fresh = $block->fresh();
        $this->assertSame('text', $fresh->getAttribute('type'));
        $this->assertSame(['text' => 'Orijinal'], $this->blockData($made['tenant'], $block));

        // Data updates without a type key work.
        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page->getKey(), $block->getKey()), [
            'data' => ['text' => 'Güncellendi'],
        ])->assertRedirect();
        $this->assertSame(['text' => 'Güncellendi'], $this->blockData($made['tenant'], $block));

        // Echoing the stored type back is accepted and leaves the type put.
        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page->getKey(), $block->getKey()), [
            'type' => 'text',
            'data' => ['text' => 'Aynı Tür Yankı'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('text', $block->fresh()->getAttribute('type'));
        $this->assertSame(['text' => 'Aynı Tür Yankı'], $this->blockData($made['tenant'], $block));
    }

    public function test_invalid_uploads_are_rejected_and_leave_no_files(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'yukleme']);

        $svg = UploadedFile::fake()->create('hila.svg', 10, 'image/svg+xml');

        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'image',
                'data' => ['alt' => 'SVG'],
                'image' => $svg,
            ])
            ->assertSessionHasErrors(['image']);

        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'image',
                'data' => ['alt' => 'Dev'],
                'image' => $this->oversizedPng('dev.png', 3000),
            ])
            ->assertSessionHasErrors(['image']);

        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'image',
                'data' => ['alt' => 'Geniş'],
                'image' => $this->pngUpload('genis.png', 4200, 100),
            ])
            ->assertSessionHasErrors(['image']);

        // Gallery count mismatch and bounds.
        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'gallery',
                'data' => ['items' => [['alt' => 'A'], ['alt' => 'B']]],
                'images' => [$this->pngUpload('tek.png')],
            ])
            ->assertSessionHasErrors(['images']);

        $manyItems = array_fill(0, 13, ['alt' => 'X']);
        $manyFiles = [];
        for ($i = 0; $i < 13; $i++) {
            $manyFiles[] = $this->pngUpload('cok-'.$i.'.png');
        }
        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'gallery',
                'data' => ['items' => $manyItems],
                'images' => $manyFiles,
            ])
            ->assertSessionHasErrors(['images']);

        // Missing file and missing schema are rejected too.
        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'image',
                'data' => ['alt' => 'Dosyasız'],
            ])
            ->assertSessionHasErrors(['image']);

        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'heading',
                'data' => ['level' => 4],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->actingAs($made['owner'])
            ->post($this->blockStoreUrl('acme', $page->getKey()), [
                'type' => 'besinci-tip',
                'data' => ['text' => 'X'],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, PageBlock::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$made['tenant']->getKey().'/pages'));
    }

    public function test_forged_storage_paths_in_schema_are_rejected(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a']);

        $forged = 'tenants/'.$madeB['tenant']->getKey().'/pages/11111111-2222-3333-4444-555555555555.png';

        $this->actingAs($madeA['owner'])
            ->post($this->blockStoreUrl('acme', $pageA->getKey()), [
                'type' => 'image',
                'data' => ['alt' => 'Hile', 'path' => $forged],
                'image' => $this->pngUpload(),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->actingAs($madeA['owner'])
            ->post($this->blockStoreUrl('acme', $pageA->getKey()), [
                'type' => 'gallery',
                'data' => ['items' => [['alt' => 'Hile', 'path' => $forged]]],
                'images' => [$this->pngUpload()],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertSame(0, PageBlock::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$madeA['tenant']->getKey().'/pages'));
    }

    public function test_cross_tenant_and_guest_media_access_is_closed(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a']);
        $block = $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $pageA, 'image',
            ['alt' => 'A foto'], ['image' => $this->pngUpload()]);

        $data = $this->blockData($madeA['tenant'], $block);
        $path = (string) ($data['path'] ?? '');
        $this->assertNotSame('', $path);

        $gorselOnAcme = $this->ownerGorselUrl('acme', $pageA->getKey(), $block->getKey(), 0);

        // Guest is sent to login; foreign owners cannot use the owner route.
        Auth::guard('web')->logout();
        $this->get($gorselOnAcme)->assertRedirect($this->pageLoginUrl('acme'));
        $this->actingAs($madeB['owner'])->get($gorselOnAcme)
            ->assertRedirect($this->pageLoginUrl('acme'));

        // Cross-tenant public access 404s through scoped binding.
        $this->get($this->publicPageImageUrl('bcafe', $block->getKey(), 0))->assertNotFound();

        // A's own file is untouched by the probes.
        Storage::disk('local')->assertExists($path);
    }

    public function test_stored_foreign_path_serves_404_and_empty_image_urls(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a']);
        $pageB = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'b']);

        $blockB = $this->createBlockViaHttp($madeB['tenant'], $madeB['owner'], $pageB, 'image',
            ['alt' => 'B foto'], ['image' => $this->pngUpload('b.png')]);
        $bPath = (string) ($this->blockData($madeB['tenant'], $blockB)['path'] ?? '');
        $this->assertNotSame('', $bPath);

        $blockA = $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $pageA, 'image',
            ['alt' => 'A foto'], ['image' => $this->pngUpload('a.png')]);

        // Poison the stored path (owning context, like production code does).
        $madeA['tenant']->makeCurrent();

        try {
            /** @var PageBlock $poisoned */
            $poisoned = PageBlock::query()->whereKey($blockA->getKey())->firstOrFail();
            $data = is_array($poisoned->getAttribute('data')) ? $poisoned->getAttribute('data') : [];
            $data['path'] = $bPath;
            $poisoned->forceFill(['data' => $data])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->get($this->publicPageImageUrl('acme', $blockA->getKey(), 0))->assertNotFound();

        $payload = $this->viewPagePayload($this->get($this->publicPageUrl('acme', 'a'))->assertOk());
        $this->assertIsArray($payload);
        foreach ($payload['blocks'] ?? [] as $row) {
            if ((int) ($row['id'] ?? -1) === (int) $blockA->getKey()) {
                $this->assertSame([], $row['image_urls'], 'Foreign image reference must surface as empty URLs.');
            }
        }

        // Sibling-prefix escape must not match either.
        $sibling = 'tenants/'.$madeA['tenant']->getKey().'0/pages/11111111-2222-3333-4444-555555555555.png';
        $madeA['tenant']->makeCurrent();

        try {
            /** @var PageBlock $again */
            $again = PageBlock::query()->whereKey($blockA->getKey())->firstOrFail();
            $data = is_array($again->getAttribute('data')) ? $again->getAttribute('data') : [];
            $data['path'] = $sibling;
            $again->forceFill(['data' => $data])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->get($this->publicPageImageUrl('acme', $blockA->getKey(), 0))->assertNotFound();

        // B's own image keeps working.
        $this->get($this->publicPageImageUrl('bcafe', $blockB->getKey(), 0))->assertOk();
    }

    public function test_missing_file_serves_404_and_empty_image_urls(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'hayalet']);
        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'Hayalet'], ['image' => $this->pngUpload()]);

        $ghost = (string) ($this->blockData($made['tenant'], $block)['path'] ?? '');
        Storage::disk('local')->delete($ghost);

        $this->actingAs($made['owner'])
            ->get($this->ownerGorselUrl('acme', $page->getKey(), $block->getKey(), 0))
            ->assertNotFound();
        $this->get($this->publicPageImageUrl('acme', $block->getKey(), 0))->assertNotFound();

        $payload = $this->viewPagePayload($this->get($this->publicPageUrl('acme', 'hayalet'))->assertOk());
        $this->assertIsArray($payload);
        foreach ($payload['blocks'] ?? [] as $row) {
            if ((int) ($row['id'] ?? -1) === (int) $block->getKey()) {
                $this->assertSame([], $row['image_urls']);
            }
        }
    }

    public function test_rejected_gallery_replacement_leaves_disk_and_db_untouched(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'reddedilen']);
        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'gallery',
            ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            ['images' => [$this->pngUpload('r1.png'), $this->pngUpload('r2.png')]]);

        $beforeData = $this->blockData($made['tenant'], $block);
        $disk = Storage::disk('local');
        $beforeFiles = $disk->allFiles('tenants/'.$made['tenant']->getKey().'/pages');
        sort($beforeFiles);
        $this->assertCount(2, $beforeFiles);

        // Count mismatch: validation fails, nothing is staged or changed.
        $this->actingAs($made['owner'])->post($this->blockUrl('acme', $page->getKey(), $block->getKey()), [
            '_method' => 'PATCH',
            'data' => ['items' => [['alt' => 'Tek']]],
            'images' => [$this->pngUpload('y1.png'), $this->pngUpload('y2.png'), $this->pngUpload('y3.png')],
        ])->assertSessionHasErrors(['images']);

        // Invalid file in the set: validation fails, nothing is staged.
        $this->actingAs($made['owner'])->post($this->blockUrl('acme', $page->getKey(), $block->getKey()), [
            '_method' => 'PATCH',
            'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            'images' => [$this->pngUpload('z1.png'), UploadedFile::fake()->create('hila.svg', 10, 'image/svg+xml')],
        ])->assertSessionHasErrors(['images.1']);

        $this->assertSame($beforeData, $this->blockData($made['tenant'], $block));

        $afterFiles = $disk->allFiles('tenants/'.$made['tenant']->getKey().'/pages');
        sort($afterFiles);
        $this->assertSame($beforeFiles, $afterFiles, 'Rejected replacements must leave no staged files behind.');
    }

    public function test_page_delete_removes_all_block_files(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'toplu-sil']);
        $image = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'Kapak'], ['image' => $this->pngUpload('kapak.png')]);
        $gallery = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'gallery',
            ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            ['images' => [$this->pngUpload('s1.png'), $this->pngUpload('s2.png')]]);

        $paths = [(string) ($this->blockData($made['tenant'], $image)['path'] ?? '')];
        foreach ($this->blockData($made['tenant'], $gallery)['items'] ?? [] as $item) {
            $paths[] = (string) ($item['path'] ?? '');
        }
        $this->assertCount(3, array_filter($paths));

        $this->actingAs($made['owner'])
            ->delete($this->pagesUrl('acme', '/'.$page->getKey()))
            ->assertRedirect();

        foreach ($paths as $path) {
            $this->assertFalse(Storage::disk('local')->exists($path), 'Page delete must clean up every block file.');
        }

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, PageBlock::query()->where('page_id', $page->getKey())->withoutGlobalScopes()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_block_delete_keeps_file_still_referenced(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'paylasim']);
        $blockA = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'A'], ['image' => $this->pngUpload('pay-a.png')]);
        $blockB = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'B'], ['image' => $this->pngUpload('pay-b.png')]);

        $pathA = (string) ($this->blockData($made['tenant'], $blockA)['path'] ?? '');
        $pathB = (string) ($this->blockData($made['tenant'], $blockB)['path'] ?? '');
        $this->assertNotSame('', $pathA);
        $this->assertNotSame('', $pathB);

        // Fabricate a shared reference (same tenant), as the cleaner guards.
        $made['tenant']->makeCurrent();

        try {
            /** @var PageBlock $forced */
            $forced = PageBlock::query()->whereKey($blockB->getKey())->firstOrFail();
            $forced->forceFill(['data' => ['alt' => 'B', 'caption' => null, 'path' => $pathA]])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        Storage::disk('local')->delete($pathB);

        $this->actingAs($made['owner'])
            ->delete($this->blockUrl('acme', $page->getKey(), $blockA->getKey()))
            ->assertRedirect();

        $this->assertTrue(Storage::disk('local')->exists($pathA), 'A file still referenced by another block must be kept.');

        $this->actingAs($made['owner'])
            ->delete($this->blockUrl('acme', $page->getKey(), $blockB->getKey()))
            ->assertRedirect();

        $this->assertFalse(Storage::disk('local')->exists($pathA), 'Once unreferenced, the file must be removed.');
    }

    public function test_partially_missing_gallery_keeps_slot_placeholders(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'eksik-slot']);
        $gallery = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'gallery',
            ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            ['images' => [$this->pngUpload('k1.png'), $this->pngUpload('k2.png')]]);

        $paths = array_column($this->blockData($made['tenant'], $gallery)['items'] ?? [], 'path');
        $this->assertCount(2, $paths);
        Storage::disk('local')->delete($paths[1]);

        // Missing slot 404s, present slot still serves.
        $this->get($this->publicPageImageUrl('acme', $gallery->getKey(), 1))->assertNotFound();
        $this->get($this->publicPageImageUrl('acme', $gallery->getKey(), 0))->assertOk();

        // The DTO keeps slot indexes: URL at 0, '' placeholder at 1.
        $payload = $this->viewPagePayload($this->get($this->publicPageUrl('acme', 'eksik-slot'))->assertOk());
        $this->assertIsArray($payload);
        foreach ($payload['blocks'] ?? [] as $row) {
            if ((int) ($row['id'] ?? -1) === (int) $gallery->getKey()) {
                $this->assertCount(2, $row['image_urls'], 'Slot indexes must be preserved.');
                $this->assertStringStartsWith('/medya/sayfa/', (string) $row['image_urls'][0]);
                $this->assertSame('', $row['image_urls'][1], 'Missing files surface as empty placeholders, never shifted URLs.');
            }
        }
    }

    public function test_block_delete_removes_its_files(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'temizlik']);
        $gallery = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'gallery',
            ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            ['images' => [$this->pngUpload('t1.png'), $this->pngUpload('t2.png')]]);

        $paths = array_column($this->blockData($made['tenant'], $gallery)['items'] ?? [], 'path');
        $this->assertCount(2, $paths);

        $this->actingAs($made['owner'])
            ->delete($this->blockUrl('acme', $page->getKey(), $gallery->getKey()))
            ->assertRedirect();

        foreach ($paths as $path) {
            Storage::disk('local')->assertMissing($path);
        }

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, PageBlock::query()->whereKey($gallery->getKey())->count());
        } finally {
            Tenant::forgetCurrent();
        }

        // The page itself still renders with the remaining blocks.
        $this->get($this->publicPageUrl('acme', 'temizlik'))->assertOk();
    }

    public function test_heading_level_defaults_to_2(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'varsayilan']);

        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'heading', ['text' => 'Seviyesiz']);

        $this->assertSame(2, $this->blockData($made['tenant'], $block)['level'] ?? null);
    }
}
