<?php

namespace Tests\Feature\Pages;

use App\Models\User;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Pages\PageBlockData;
use App\Modules\Pages\PageBlockPresenter;
use App\Modules\Pages\PageReader;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\MenuThemeRenderer;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

class PageBlockTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    private const SAVE_PROBE = 'phase06-save-probe';

    private static bool $saveProbeArmed = false;

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    private function png(string $name = 'blok.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 100, 100);
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     * @param  array<string, mixed>  $extra
     */
    private function createPage(array $made, array $extra = []): Page
    {
        $made['tenant']->makeCurrent();

        try {
            return Page::query()->create(array_merge([
                'title' => 'Hakkımızda',
                'slug' => 'hakkimizda',
            ], $extra));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     * @param  array<string, mixed>  $extra
     */
    private function createBlock(array $made, Page $page, array $extra = []): PageBlock
    {
        $made['tenant']->makeCurrent();

        try {
            return PageBlock::query()->create(array_merge([
                'page_id' => $page->getKey(),
                'type' => 'text',
                'data' => ['text' => 'Merhaba'],
            ], $extra));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function blocksUrl(string $slug, Page $page): string
    {
        return $this->tenantHost($slug, '/yonetim/sayfalar/'.$page->getKey().'/bloklar');
    }

    /**
     * Run a DB read inside the tenant context (BelongsToTenant fails
     * closed without one, so bare queries in tests would see nothing).
     *
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function scoped(array $made, callable $callback): mixed
    {
        $made['tenant']->makeCurrent();

        try {
            return $callback();
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function blockUrl(string $slug, Page $page, PageBlock $block): string
    {
        return $this->blocksUrl($slug, $page).'/'.$block->getKey();
    }

    private function pagesReorderUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/sayfalar/siralama');
    }

    private function editUrl(string $slug, Page $page): string
    {
        return $this->tenantHost($slug, '/yonetim/sayfalar/'.$page->getKey());
    }

    public function test_store_heading_defaults_level_and_text_block(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'heading',
            'data' => ['text' => '  Vizyonumuz  '],
        ])->assertStatus(303)
            ->assertRedirect($this->editUrl('acme', $page))
            ->assertSessionHas('status', 'Block added.');

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $this->assertSame(['text' => 'Vizyonumuz', 'level' => 2], $block->getAttribute('data'));

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'text',
            'data' => ['text' => 'Uzun açıklama'],
        ])->assertStatus(303);

        $this->actingAs($made['owner'])->get($this->editUrl('acme', $page))
            ->assertOk()
            ->assertInertia(fn ($inertia) => $inertia
                ->component('pages/edit')
                ->has('page.blocks', 2)
                ->where('page.blocks.0.type', 'heading')
                ->where('page.blocks.0.data', ['text' => 'Vizyonumuz', 'level' => 2])
                ->where('page.blocks.0.image_urls', []));
    }

    public function test_store_rejects_bad_type_level_and_unknown_data_keys(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'video',
            'data' => ['text' => 'x'],
        ])->assertSessionHasErrors('type');

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'heading',
            'data' => ['text' => 'x', 'level' => 5],
        ])->assertSessionHasErrors('data.level');

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'text',
            'data' => ['text' => 'x', 'evil' => 1],
        ])->assertSessionHasErrors('data.evil');

        $this->assertSame(0, $this->scoped($made, fn () => PageBlock::query()->count()));
    }

    public function test_store_image_requires_upload_and_persists_server_path(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Vitrin'],
        ])->assertSessionHasErrors('image');

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Vitrin', 'caption' => 'Ön cephe', 'path' => '/hacker/x.jpg'],
            'image' => $this->png(),
        ])->assertSessionHasErrors('data.path');

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Vitrin', 'caption' => 'Ön cephe'],
            'image' => $this->png(),
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $data = $block->getAttribute('data');

        $this->assertSame('Vitrin', $data['alt']);
        $this->assertArrayHasKey('path', $data);
        $this->assertTrue(TenantMediaStorage::isPageOwnedBy($data['path'], (int) $made['tenant']->getKey()));
        $this->assertTrue(Storage::disk('local')->exists($data['path']));

        // Owner sees the persisted media URL; the edit payload keeps data.
        $this->actingAs($made['owner'])->get($this->editUrl('acme', $page))
            ->assertOk()
            ->assertInertia(fn ($inertia) => $inertia
                ->has('page.blocks', 1)
                ->has('page.blocks.0.image_urls', 1));
    }

    public function test_store_gallery_requires_matching_images_and_caps_at_twelve(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            'images' => [$this->png('bir.png')],
        ])->assertSessionHasErrors('images');

        $items = array_map(fn ($i): array => ['alt' => 'Görsel '.$i], range(1, 13));

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => $items],
            'images' => array_map(fn ($i) => $this->png("g{$i}.png"), range(1, 13)),
        ])->assertSessionHasErrors('images');

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki', 'caption' => 'C']]],
            'images' => [$this->png('bir.png'), $this->png('iki.png')],
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $data = $block->getAttribute('data');

        $this->assertCount(2, $data['items']);
        $this->assertCount(2, array_filter($data['items'], fn ($item): bool => isset($item['path'])));

        foreach ($data['items'] as $item) {
            $this->assertTrue(Storage::disk('local')->exists($item['path']));
        }
    }

    public function test_store_rejects_foreign_keys_and_wrong_slot_files(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        foreach (['tenant_id', 'page_id'] as $field) {
            $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
                'type' => 'text',
                'data' => ['text' => 'x'],
                $field => 1,
            ])->assertSessionHasErrors($field);
        }

        // Gallery images on an image block are rejected as unknown.
        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'x'],
            'image' => $this->png(),
            'images' => [$this->png()],
        ])->assertSessionHasErrors('images');

        // Files on a text block are rejected.
        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'text',
            'data' => ['text' => 'x'],
            'image' => $this->png(),
        ])->assertSessionHasErrors('image');

        $this->assertSame(0, $this->scoped($made, fn () => PageBlock::query()->count()));
    }

    public function test_update_is_immutable_type_but_edits_content(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);
        $block = $this->createBlock($made, $page);

        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page, $block), [
            'type' => 'heading',
            'data' => ['text' => 'x'],
        ])->assertSessionHasErrors('type');

        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page, $block), [
            'data' => ['text' => 'Güncellendi'],
        ])->assertStatus(303)
            ->assertRedirect($this->editUrl('acme', $page));

        $this->assertSame(['text' => 'Güncellendi'], $block->fresh()->getAttribute('data'));

        // Echoing the stored type back is accepted and ignored.
        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page, $block), [
            'type' => 'text',
            'data' => ['text' => 'Aynı türle'],
        ])->assertStatus(303);

        $this->assertSame('text', $block->fresh()->getAttribute('type'));
        $this->assertSame(['text' => 'Aynı türle'], $block->fresh()->getAttribute('data'));
    }

    public function test_update_image_without_upload_preserves_path_and_replaces_with_upload(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Eski'],
            'image' => $this->png('eski.png'),
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $oldPath = $block->getAttribute('data')['path'];

        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page, $block), [
            'data' => ['alt' => 'Yeni alt'],
        ])->assertStatus(303);

        $this->assertSame($oldPath, $block->fresh()->getAttribute('data')['path']);
        $this->assertTrue(Storage::disk('local')->exists($oldPath));

        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page, $block), [
            'data' => ['alt' => 'Yeni alt'],
            'image' => $this->png('yeni.png'),
        ])->assertStatus(303);

        $newPath = $block->fresh()->getAttribute('data')['path'];
        $this->assertNotSame($oldPath, $newPath);
        $this->assertTrue(Storage::disk('local')->exists($newPath));
        $this->assertFalse(Storage::disk('local')->exists($oldPath));
    }

    public function test_update_gallery_without_upload_preserves_paths_and_rejects_count_change(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            'images' => [$this->png('bir.png'), $this->png('iki.png')],
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $oldPaths = array_column($block->getAttribute('data')['items'], 'path');

        // Count change without new uploads is rejected.
        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page, $block), [
            'data' => ['items' => [['alt' => 'Tek']]],
        ])->assertSessionHasErrors('data.items');

        $this->actingAs($made['owner'])->patch($this->blockUrl('acme', $page, $block), [
            'data' => ['items' => [['alt' => 'Bir yeni'], ['alt' => 'İki', 'caption' => 'C']]],
        ])->assertStatus(303);

        $fresh = $block->fresh()->getAttribute('data');
        $this->assertSame($oldPaths, array_column($fresh['items'], 'path'));
        $this->assertSame('Bir yeni', $fresh['items'][0]['alt']);
    }

    public function test_update_gallery_with_uploads_replaces_entire_set_and_cleans_old_files(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            'images' => [$this->png('bir.png'), $this->png('iki.png')],
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $oldPaths = $block->getAttribute('data')['items'];
        $oldPaths = array_column($oldPaths, 'path');

        // Browser file edits arrive as multipart POST with _method spoofing.
        $this->actingAs($made['owner'])->post($this->blockUrl('acme', $page, $block), [
            '_method' => 'PATCH',
            'data' => ['items' => [['alt' => 'Tek']]],
            'images' => [$this->png('tek.png')],
        ])->assertStatus(303)
            ->assertRedirect($this->editUrl('acme', $page));

        $fresh = $block->fresh()->getAttribute('data');

        $this->assertCount(1, $fresh['items']);
        $this->assertSame('Tek', $fresh['items'][0]['alt']);
        $this->assertNotContains($fresh['items'][0]['path'], $oldPaths);
        $this->assertTrue(Storage::disk('local')->exists($fresh['items'][0]['path']));

        foreach ($oldPaths as $oldPath) {
            $this->assertFalse(Storage::disk('local')->exists($oldPath));
        }
    }

    public function test_update_accepts_same_type_echo_via_spoofed_multipart(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Vitrin'],
            'image' => $this->png(),
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $path = $block->getAttribute('data')['path'];

        // The UI echoes the current type on every save: same value is
        // accepted (and ignored), only a change is rejected.
        $this->actingAs($made['owner'])->post($this->blockUrl('acme', $page, $block), [
            '_method' => 'PATCH',
            'type' => 'image',
            'data' => ['alt' => 'Vitrin Yeni'],
        ])->assertStatus(303);

        $fresh = $block->fresh()->getAttribute('data');

        $this->assertSame('Vitrin Yeni', $fresh['alt']);
        $this->assertSame($path, $fresh['path']);
    }

    public function test_validation_failure_stages_no_files_and_creates_no_row(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        // Count mismatch fails before any staging happens.
        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => [['alt' => 'Tek']]],
            'images' => [$this->png('bir.png'), $this->png('iki.png')],
        ])->assertSessionHasErrors('images');

        $this->assertSame(0, $this->scoped($made, fn () => PageBlock::query()->count()));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_db_save_failure_compensates_staged_file_and_creates_no_row(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);
        $before = Storage::disk('local')->allFiles();
        sort($before);

        PageBlock::creating(function (PageBlock $probe): void {
            if (self::$saveProbeArmed) {
                throw new RuntimeException(self::SAVE_PROBE);
            }
        });

        self::$saveProbeArmed = true;

        try {
            $this->withoutExceptionHandling();
            $bubbled = false;

            try {
                $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
                    'type' => 'image',
                    'data' => ['alt' => 'Yarım'],
                    'image' => $this->png(),
                ]);
            } catch (RuntimeException $e) {
                $this->assertSame(self::SAVE_PROBE, $e->getMessage());
                $bubbled = true;
            }

            if (! $bubbled) {
                $this->fail('Forced DB save failure neither bubbled nor errored; compensation is unverifiable.');
            }

            $this->assertSame(0, $this->scoped($made, fn () => PageBlock::query()->count()));

            $after = Storage::disk('local')->allFiles();
            sort($after);
            $this->assertSame($before, $after, 'Staged file must be compensated on DB failure.');
        } finally {
            self::$saveProbeArmed = false;
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeFailureModes(): array
    {
        return [
            'write returns false' => ['false'],
            'write throws IO error' => ['throw'],
        ];
    }

    #[DataProvider('writeFailureModes')]
    public function test_gallery_second_write_failure_cleans_first_staged_file(string $mode): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);
        $before = Storage::disk('local')->allFiles();
        sort($before);

        // Partial proxy of the fake adapter: the first putFileAs really
        // stages (recorded), the second fails; everything else delegates.
        $real = Storage::disk('local');
        $calls = 0;
        $firstStored = null;
        $firstExistedBeforeFailure = false;
        $proxy = Mockery::mock($real)->makePartial();
        $proxy->shouldReceive('putFileAs')->twice()->andReturnUsing(
            function ($path, $file, $name = null, $options = []) use ($real, $mode, &$calls, &$firstStored, &$firstExistedBeforeFailure) {
                $calls++;

                if ($calls === 1) {
                    $stored = $real->putFileAs($path, $file, $name, $options);

                    if (is_string($stored)) {
                        $firstStored = $stored;
                    }

                    return $stored;
                }

                if (is_string($firstStored)) {
                    $firstExistedBeforeFailure = $real->exists($firstStored);
                }

                if ($mode === 'throw') {
                    throw new RuntimeException('phase06-gallery-write-probe');
                }

                return false;
            });
        Storage::set('local', $proxy);

        try {
            $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
                'type' => 'gallery',
                'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
                'images' => [$this->png('bir.png'), $this->png('iki.png')],
            ])->assertSessionHasErrors('images');
        } finally {
            Storage::set('local', $real);
        }

        $this->assertSame(2, $calls, 'Both uploads must reach the disk (first staged, second attempted).');
        $this->assertNotNull($firstStored);
        $this->assertTrue($firstExistedBeforeFailure, 'First gallery file must exist before the second failure.');
        $this->assertFalse(Storage::disk('local')->exists($firstStored), 'First staged file must be cleaned.');
        $this->assertSame(0, $this->scoped($made, fn () => PageBlock::query()->count()));

        $after = Storage::disk('local')->allFiles();
        sort($after);
        $this->assertSame($before, $after, 'No new files may orphan on staging failure.');
    }

    public function test_store_honors_string_sort_order_from_multipart_bodies(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'text',
            'data' => ['text' => 'Sıralı'],
            'sort_order' => '3',
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());

        $this->assertSame(3, (int) $block->getAttribute('sort_order'));
    }

    public function test_public_image_urls_preserve_slot_indexes_with_placeholders(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made, ['is_published' => true]);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            'images' => [$this->png('bir.png'), $this->png('iki.png')],
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $paths = array_column($block->getAttribute('data')['items'], 'path');
        Storage::disk('local')->delete($paths[0]);

        $made['tenant']->makeCurrent();

        try {
            $read = PageReader::publicBySlug('hakkimizda');
            $this->assertNotNull($read);
            $urls = $read->blocks[0]['image_urls'];
            $this->assertCount(2, $urls);
            $this->assertSame('', $urls[0], 'Missing slot keeps its index with a falsy placeholder.');
            $this->assertStringStartsWith('/medya/sayfa/'.$block->getKey().'/1', $urls[1]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_owner_image_urls_preserve_slot_indexes_with_placeholders(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'gallery',
            'data' => ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
            'images' => [$this->png('bir.png'), $this->png('iki.png')],
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $paths = array_column($block->getAttribute('data')['items'], 'path');
        Storage::disk('local')->delete($paths[1]);

        $made['tenant']->makeCurrent();

        try {
            $fresh = PageBlock::query()->firstOrFail();
            $row = PageBlockPresenter::forOwner($fresh, (int) $page->getKey(), (int) $made['tenant']->getKey());
            $this->assertNotNull($row);
            $this->assertCount(2, $row['image_urls']);
            $this->assertStringStartsWith('/yonetim/sayfalar/', $row['image_urls'][0]);
            $this->assertSame('', $row['image_urls'][1]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_fresh_path_merge_rejects_stale_gallery_counts(): void
    {
        try {
            PageBlockData::withFreshPaths(
                'gallery',
                ['items' => [['alt' => 'Bir'], ['alt' => 'İki']]],
                [],
                ['only/one.png']
            );
            $this->fail('Stale gallery count must fail closed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.items', $e->errors());
        }
    }

    public function test_fresh_path_merge_aligns_current_paths_by_index(): void
    {
        $kept = PageBlockData::withFreshPaths(
            'gallery',
            ['items' => [['alt' => 'A'], ['alt' => 'B']]],
            [],
            ['p1.png', 'p2.png']
        );

        $this->assertSame('p1.png', $kept['items'][0]['path']);
        $this->assertSame('p2.png', $kept['items'][1]['path']);

        $replaced = PageBlockData::withFreshPaths(
            'gallery',
            ['items' => [['alt' => 'Tek']]],
            ['yeni.png'],
            ['eski1.png', 'eski2.png']
        );

        $this->assertSame('yeni.png', $replaced['items'][0]['path']);

        $image = PageBlockData::withFreshPaths(
            'image',
            ['alt' => 'A', 'caption' => null],
            [],
            ['eski.png']
        );

        $this->assertSame('eski.png', $image['path']);

        try {
            PageBlockData::withFreshPaths('image', ['alt' => 'A', 'caption' => null], [], []);
            $this->fail('Path-less image data must fail closed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data', $e->errors());
        }
    }

    public function test_page_reorder_reads_full_set_under_tenant_lock(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $one = $this->createPage($made, ['slug' => 'bir', 'title' => 'Bir']);
        $two = $this->createPage($made, ['slug' => 'iki', 'title' => 'İki']);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->actingAs($made['owner'])->patch($this->pagesReorderUrl('acme'), [
            'ids' => [$two->getKey(), $one->getKey()],
        ])->assertStatus(303);

        $lock = null;
        $select = null;
        $updates = [];

        foreach ($queries as $index => $sql) {
            if ($lock === null && str_contains($sql, 'tenants') && str_contains($sql, 'for update')) {
                $lock = $index;
            }

            if ($select === null && str_contains($sql, 'from "pages"') && str_contains($sql, 'order by')) {
                $select = $index;
            }

            if (str_starts_with(ltrim($sql), 'update "pages"')) {
                $updates[] = $index;
            }
        }

        $this->assertNotNull($lock, 'Tenant lock must be observed.');
        $this->assertNotNull($select, 'Full-set read must be observed.');
        $this->assertGreaterThan($lock, $select, 'Full-set check must run under the held tenant lock.');
        $this->assertNotEmpty($updates);

        foreach ($updates as $position) {
            $this->assertGreaterThan($select, $position, 'Mutations must follow the in-lock check.');
        }
    }

    public function test_block_reorder_reads_full_set_under_tenant_lock(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);
        $one = $this->createBlock($made, $page, ['data' => ['text' => 'Bir']]);
        $two = $this->createBlock($made, $page, ['data' => ['text' => 'İki']]);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->actingAs($made['owner'])->patch($this->blocksUrl('acme', $page).'/siralama', [
            'ids' => [$two->getKey(), $one->getKey()],
        ])->assertStatus(303);

        $lock = null;
        $select = null;
        $updates = [];

        foreach ($queries as $index => $sql) {
            if ($lock === null && str_contains($sql, 'tenants') && str_contains($sql, 'for update')) {
                $lock = $index;
            }

            if ($select === null && str_contains($sql, 'from "page_blocks"') && str_contains($sql, 'order by')) {
                $select = $index;
            }

            if (str_starts_with(ltrim($sql), 'update "page_blocks"')) {
                $updates[] = $index;
            }
        }

        $this->assertNotNull($lock, 'Tenant lock must be observed.');
        $this->assertNotNull($select, 'Full-set read must be observed.');
        $this->assertGreaterThan($lock, $select, 'Full-set check must run under the held tenant lock.');
        $this->assertNotEmpty($updates);

        foreach ($updates as $position) {
            $this->assertGreaterThan($select, $position, 'Mutations must follow the in-lock check.');
        }
    }

    public function test_nested_page_block_mismatch_is_404(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $one = $this->createPage($made, ['slug' => 'bir', 'title' => 'Bir']);
        $two = $this->createPage($made, ['slug' => 'iki', 'title' => 'İki']);
        $block = $this->createBlock($made, $two);

        $wrong = $this->tenantHost('acme', '/yonetim/sayfalar/'.$one->getKey().'/bloklar/'.$block->getKey());

        $this->actingAs($made['owner'])->patch($wrong, [
            'data' => ['text' => 'x'],
        ])->assertNotFound();

        $this->actingAs($made['owner'])->delete($wrong)->assertNotFound();
    }

    public function test_foreign_tenant_block_is_unreachable(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageA = $this->createPage($madeA);
        $blockA = $this->createBlock($madeA, $pageA);
        $loginB = 'http://bcafe.'.config('app.base_domain').'/yonetim/giris';

        // B's session on B's host with A's IDs: binding scopes to B, 404.
        $foreign = $this->tenantHost('bcafe', '/yonetim/sayfalar/'.$pageA->getKey().'/bloklar/'.$blockA->getKey());
        $this->actingAs($madeB['owner'])->patch($foreign, [
            'data' => ['text' => 'x'],
        ])->assertNotFound();

        // A acting on B's host is rejected at the owner gate.
        $pageB = $this->createPage($madeB, ['slug' => 'yabanci', 'title' => 'Yabancı']);
        $blockB = $this->createBlock($madeB, $pageB);
        $this->actingAs($madeA['owner'])
            ->patch($this->blockUrl('bcafe', $pageB, $blockB), ['data' => ['text' => 'x']])
            ->assertRedirect($loginB);

        $this->assertSame('Merhaba', $blockA->fresh()->getAttribute('data')['text']);
        $this->assertSame('Merhaba', $blockB->fresh()->getAttribute('data')['text']);
    }

    public function test_reorder_blocks_requires_exact_page_set(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);
        $one = $this->createBlock($made, $page, ['data' => ['text' => 'Bir']]);
        $two = $this->createBlock($made, $page, ['data' => ['text' => 'İki']]);
        $other = $this->createPage($made, ['slug' => 'diger', 'title' => 'Diğer']);
        $foreign = $this->createBlock($made, $other);

        $this->actingAs($made['owner'])->patch($this->blocksUrl('acme', $page).'/siralama', [
            'ids' => [$two->getKey(), $one->getKey()],
        ])->assertStatus(303)
            ->assertRedirect($this->editUrl('acme', $page));

        $this->assertSame(0, (int) $two->fresh()->getAttribute('sort_order'));

        $this->actingAs($made['owner'])->patch($this->blocksUrl('acme', $page).'/siralama', [
            'ids' => [$one->getKey()],
        ])->assertSessionHasErrors('ids');

        // A block from another page is rejected.
        $this->actingAs($made['owner'])->patch($this->blocksUrl('acme', $page).'/siralama', [
            'ids' => [$one->getKey(), $foreign->getKey()],
        ])->assertSessionHasErrors('ids');
    }

    public function test_destroy_block_removes_its_media_after_commit(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Silinecek'],
            'image' => $this->png(),
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $path = $block->getAttribute('data')['path'];
        $this->assertTrue(Storage::disk('local')->exists($path));

        $this->actingAs($made['owner'])->delete($this->blockUrl('acme', $page, $block))
            ->assertStatus(303)
            ->assertRedirect($this->editUrl('acme', $page));

        $this->assertSame(0, $this->scoped($made, fn () => PageBlock::query()->count()));
        $this->assertFalse(Storage::disk('local')->exists($path));
    }

    public function test_owner_media_serves_draft_but_public_media_requires_publication(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Vitrin'],
            'image' => $this->png(),
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        $blockId = (int) $block->getKey();

        $ownerUrl = $this->tenantHost('acme', "/yonetim/sayfalar/{$page->getKey()}/bloklar/{$blockId}/gorsel/0");
        $publicUrl = $this->tenantHost('acme', "/medya/sayfa/{$blockId}/0");

        // Draft: owner sees the image, the public does not.
        $this->actingAs($made['owner'])->get($ownerUrl)->assertOk();
        $this->get($publicUrl)->assertNotFound();

        $this->scoped($made, fn () => $page->forceFill(['is_published' => true])->save());

        // WS-C: publication-gated media revalidates on every reuse (private
        // ETag, max-age=0) — never no-store and never a long-lived public
        // cache. Owner media stays private + short-lived.
        $public = $this->get($publicUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $cache = (string) $public->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('max-age=0', $cache);
        $this->assertStringContainsString('must-revalidate', $cache);
        $this->assertStringNotContainsString('no-store', $cache);
        $this->assertStringNotContainsString('immutable', $cache);
        $this->assertNotEmpty($public->headers->get('ETag'));

        $ownerCache = (string) $this->actingAs($made['owner'])->get($ownerUrl)->assertOk()->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $ownerCache);
        $this->assertStringContainsString('max-age=3600', $ownerCache);
    }

    public function test_published_page_renders_blocks_navigation_and_escapes_content(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $published = $this->createPage($made, [
            'slug' => 'hakkimizda',
            'title' => 'Hakkımızda',
            'is_published' => true,
            'show_in_navigation' => true,
        ]);
        $this->createBlock($made, $published, [
            'type' => 'heading',
            'data' => ['text' => 'Vitrin', 'level' => 2],
        ]);
        $this->createBlock($made, $published, [
            'type' => 'text',
            'data' => ['text' => '<script>alert(1)</script>Merhaba'],
        ]);

        $response = $this->get($this->tenantHost('acme', '/hakkimizda'));

        $response->assertOk();
        $response->assertSee('Hakkımızda');
        $response->assertSee('Vitrin');
        $response->assertSee('href="/hakkimizda"', false);
        $response->assertSee('aria-current="page"', false);
        // XSS payload is escaped, never executed.
        $response->assertSee('&lt;script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_corrupt_block_is_skipped_but_page_still_renders(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made, ['is_published' => true, 'show_in_navigation' => true]);
        $good = $this->createBlock($made, $page);
        $bad = $this->createBlock($made, $page, ['type' => 'text', 'data' => ['text' => 'İyi']]);

        $made['tenant']->makeCurrent();

        try {
            $bad->forceFill(['data' => ['nope' => 1]])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        $response = $this->get($this->tenantHost('acme', '/hakkimizda'));

        $response->assertOk();
        $response->assertSee('Merhaba');
        $response->assertDontSee('nope', false);

        $made['tenant']->makeCurrent();

        try {
            $read = PageReader::publicBySlug('hakkimizda');
            $this->assertNotNull($read);
            $this->assertCount(1, $read->blocks);
            $this->assertSame((int) $good->getKey(), $read->blocks[0]['id']);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_public_image_urls_omit_missing_files(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made, ['is_published' => true]);

        $this->actingAs($made['owner'])->post($this->blocksUrl('acme', $page), [
            'type' => 'image',
            'data' => ['alt' => 'Vitrin'],
            'image' => $this->png(),
        ])->assertStatus(303);

        $block = $this->scoped($made, fn () => PageBlock::query()->firstOrFail());
        Storage::disk('local')->delete($block->getAttribute('data')['path']);

        $made['tenant']->makeCurrent();

        try {
            $read = PageReader::publicBySlug('hakkimizda');
            $this->assertNotNull($read);
            $this->assertCount(1, $read->blocks);
            $this->assertSame([], $read->blocks[0]['image_urls']);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_menu_renderer_injects_navigation_without_changing_menu_shape(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPage($made, ['slug' => 'hakkimizda', 'title' => 'Hakkımızda', 'is_published' => true, 'show_in_navigation' => true]);

        $made['tenant']->makeCurrent();

        try {
            $view = MenuThemeRenderer::render();
            $data = $view->getData();

            $this->assertArrayHasKey('menu', $data);
            $this->assertArrayHasKey('theme', $data);
            $this->assertSame(
                [['title' => 'Hakkımızda', 'slug' => 'hakkimizda', 'url' => '/hakkimizda']],
                $data['navigation']
            );

            // Menu DTO keys are untouched.
            $this->assertSame(['business', 'categories', 'is_empty'], array_keys($data['menu']));
            $this->assertSame(
                ['key', 'label', 'variant', 'primary_color', 'font_key', 'font_stack', 'font_css', 'view', 'is_preview', 'is_custom_color'],
                array_keys($data['theme'])
            );

            // Block payload validation accepts every code-owned type.
            foreach (['heading', 'text', 'image', 'gallery'] as $type) {
                $this->assertTrue(PageBlockData::isType($type));
            }
        } finally {
            Tenant::forgetCurrent();
        }
    }
}
