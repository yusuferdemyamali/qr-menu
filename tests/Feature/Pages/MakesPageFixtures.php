<?php

declare(strict_types=1);

namespace Tests\Feature\Pages;

use App\Models\User;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/* Phase 06 shared page fixtures (TEST-ONLY). Seeding goes through HTTP
 * except corrupt/poison probes which use forceFill. */
trait MakesPageFixtures
{
    // ------------------------------------------------------------------
    // Guards.
    // ------------------------------------------------------------------

    protected function requirePageBackend(): void
    {
        $this->assertTrue(class_exists(Page::class), 'Page model '.Page::class.' is missing.');
        $this->assertTrue(class_exists(PageBlock::class), 'PageBlock model '.PageBlock::class.' is missing.');
        $this->assertTrue(
            Schema::hasTable('pages') && Schema::hasTable('page_blocks'),
            'pages/page_blocks tables are not migrated.'
        );
    }

    // ------------------------------------------------------------------
    // URLs.
    // ------------------------------------------------------------------

    protected function pagesUrl(string $slug, string $suffix = ''): string
    {
        return $this->tenantHost($slug, '/yonetim/sayfalar'.$suffix);
    }

    protected function pageReorderUrl(string $slug): string
    {
        return $this->pagesUrl($slug, '/siralama');
    }

    protected function blockStoreUrl(string $slug, int|string $pageId): string
    {
        return $this->pagesUrl($slug, '/'.$pageId.'/bloklar');
    }

    protected function blockUrl(string $slug, int|string $pageId, int|string $blockId): string
    {
        return $this->pagesUrl($slug, '/'.$pageId.'/bloklar/'.$blockId);
    }

    protected function blockReorderUrl(string $slug, int|string $pageId): string
    {
        return $this->pagesUrl($slug, '/'.$pageId.'/bloklar/siralama');
    }

    protected function ownerGorselUrl(string $slug, int|string $pageId, int|string $blockId, int $slot): string
    {
        return $this->pagesUrl($slug, '/'.$pageId.'/bloklar/'.$blockId.'/gorsel/'.$slot);
    }

    protected function publicPageImageUrl(string $slug, int|string $blockId, int $slot): string
    {
        return $this->tenantHost($slug, '/medya/sayfa/'.$blockId.'/'.$slot);
    }

    protected function publicPageUrl(string $slug, string $pageSlug): string
    {
        return $this->tenantHost($slug, '/'.$pageSlug);
    }

    protected function pageLoginUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/giris');
    }

    /**
     * Reserved page slugs: mirrors the backend PageSlug policy — the page
     * route-head denylist merged with the tenancy denylist, compared
     * case-insensitively by the backend.
     *
     * @return list<string>
     */
    protected function reservedPageSlugs(): array
    {
        $pages = config('pages.reserved_slugs', []);
        $tenancy = config('tenancy.reserved_slugs', []);

        return array_values(array_unique(array_merge(
            is_array($pages) ? $pages : [],
            is_array($tenancy) ? $tenancy : []
        )));
    }

    // ------------------------------------------------------------------
    // HTTP seeding (faithful: exercises real validation + storage).
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function createPageViaHttp(Tenant $tenant, User $owner, array $overrides = []): Page
    {
        $payload = array_merge([
            'title' => 'Hakkımızda',
            'slug' => 'sayfa-'.Str::lower(Str::random(6)),
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ], $overrides);

        $response = $this->actingAs($owner)->post($this->pagesUrl($tenant->slug), $payload);
        $this->assertLessThan(400, $response->status(), 'Page creation must succeed: '.json_encode($response->exception ?? $response->getContent()));

        $tenant->makeCurrent();

        try {
            /** @var Page $page */
            $page = Page::query()->where('slug', $payload['slug'])->firstOrFail();

            return $page;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $extra  Extra top-level fields (image/images).
     */
    protected function createBlockViaHttp(Tenant $tenant, User $owner, Page $page, string $type, array $data = [], array $extra = []): PageBlock
    {
        $before = $this->blockIds($tenant, $page);

        $response = $this->actingAs($owner)->post(
            $this->blockStoreUrl($tenant->slug, $page->getKey()),
            array_merge(['type' => $type, 'data' => $data], $extra)
        );
        $this->assertLessThan(400, $response->status(), 'Block creation must succeed: '.substr((string) $response->getContent(), 0, 500));

        $after = $this->blockIds($tenant, $page);
        $created = array_values(array_diff($after, $before));
        $this->assertCount(1, $created, 'Exactly one block must be created.');

        $tenant->makeCurrent();

        try {
            /** @var PageBlock $block */
            $block = PageBlock::query()->whereKey($created[0])->firstOrFail();

            return $block;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return list<int>
     */
    protected function blockIds(Tenant $tenant, Page $page): array
    {
        $tenant->makeCurrent();

        try {
            return array_values(PageBlock::query()->where('page_id', $page->getKey())
                ->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function blockData(Tenant $tenant, PageBlock $block): array
    {
        $tenant->makeCurrent();

        try {
            /** @var PageBlock $fresh */
            $fresh = PageBlock::query()->whereKey($block->getKey())->firstOrFail();
            $data = $fresh->getAttribute('data');

            return is_array($data) ? $data : [];
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * Direct write bypassing controller validation (corrupt/poison probes).
     *
     * @param  array<string, mixed>  $attrs
     */
    protected function forceBlock(Tenant $tenant, Page $page, array $attrs): PageBlock
    {
        $tenant->makeCurrent();

        try {
            $block = new PageBlock;
            $block->forceFill(array_merge([
                'page_id' => $page->getKey(),
                'type' => 'text',
                'data' => ['text' => 'Zorla'],
                'sort_order' => 0,
            ], $attrs));
            $block->save();

            return $block;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return array{pages: list<array<string, mixed>>, blocks: list<array<string, mixed>>}
     */
    protected function snapshotPages(Tenant $tenant): array
    {
        $tenant->makeCurrent();

        try {
            $pages = array_values(Page::query()->orderBy('id')->get()->map(
                fn (Page $p): array => $p->getAttributes()
            )->all());
            $blocks = array_values(PageBlock::query()->orderBy('id')->get()->map(
                fn (PageBlock $b): array => $b->getAttributes()
            )->all());

            return ['pages' => $pages, 'blocks' => $blocks];
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return array{page: Page, headingId: int, textId: int}
     */
    protected function seedSimplePage(Tenant $tenant, User $owner, string $slug = 'hakkimizda'): array
    {
        $page = $this->createPageViaHttp($tenant, $owner, [
            'title' => 'Hakkımızda',
            'slug' => $slug,
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ]);

        $heading = $this->createBlockViaHttp($tenant, $owner, $page, 'heading', [
            'text' => 'Hikayemiz',
            'level' => 2,
        ]);
        $text = $this->createBlockViaHttp($tenant, $owner, $page, 'text', [
            'text' => '2010 yılından beri hizmet veriyoruz.',
        ]);

        return ['page' => $page, 'headingId' => (int) $heading->getKey(), 'textId' => (int) $text->getKey()];
    }

    // ------------------------------------------------------------------
    // File fixtures (GD only, no new packages).
    // ------------------------------------------------------------------

    protected function gdPngBytes(int $width, int $height): string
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

    protected function uploadFile(string $filename, string $bytes, string $mime): UploadedFile
    {
        $dir = sys_get_temp_dir().'/opencode/phase06-'.bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $path = $dir.'/'.$filename;
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $filename, $mime, null, true);
    }

    protected function pngUpload(string $name = 'sayfa.png', int $width = 100, int $height = 100): UploadedFile
    {
        return $this->uploadFile($name, $this->gdPngBytes($width, $height), 'image/png');
    }

    // ------------------------------------------------------------------
    // Reader helpers.
    // ------------------------------------------------------------------

    /**
     * @param  TestResponse<SymfonyResponse>  $response
     * @return array<string, mixed>|null
     */
    protected function viewPagePayload(TestResponse $response): ?array
    {
        $data = $response->viewData('page');

        return is_array($data) ? $data : null;
    }

    /**
     * @param  TestResponse<SymfonyResponse>  $response
     * @return list<array{title: mixed, slug: mixed, url: mixed}>
     */
    protected function viewNavigation(TestResponse $response): array
    {
        $raw = $response->viewData('navigation');
        $this->assertIsArray($raw, 'Public/preview responses must expose a navigation view variable.');

        $nav = [];

        foreach (array_values($raw) as $entry) {
            $this->assertIsArray($entry);
            $this->assertArrayHasKey('title', $entry);
            $this->assertArrayHasKey('slug', $entry);
            $this->assertArrayHasKey('url', $entry);
            $nav[] = [
                'title' => $entry['title'],
                'slug' => $entry['slug'],
                'url' => $entry['url'],
            ];
        }

        return $nav;
    }
}
