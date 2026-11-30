<?php

declare(strict_types=1);

namespace Tests\Feature\Themes;

use App\Models\User;
use App\Modules\Menu\BusinessMenuReader;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/* Theme test-lane fixtures (TEST-ONLY).
 * Shared by ThemeRenderTest, ThemePreviewTest, ThemeIsolationTest.
 * Locked contract under test: GET/PATCH /yonetim/gorunum (owner only),
 * GET /yonetim/gorunum/onizleme (owner only), flat
 * theme_key/primary_color/font_key on save and preview, Inertia
 * themes/index props (tenant owner themes fonts colors current
 * preview_url status), $menu unchanged BusinessMenuReader array, public and
 * preview assertViewIs('public.menu'), $theme
 * {key,label,variant,primary_color,font_key,font_stack,view,is_preview,
 * is_custom_color}, shared views themes.menu / themes.page. The color
 * allowlist is discovered from the server catalog (GET index props): six
 * legacy entries preserved exactly plus the ten theme defaults flagged
 * is_theme_default. Fonts are the theme-default + locked
 * sans/serif/rounded set. Page/block snapshots ride along
 * in snapshotContent (when the tables exist) so save/preview preservation
 * covers pages too.
 */
trait MakesThemeFixtures
{
    // ------------------------------------------------------------------
    // Guards + model fixtures.
    // ------------------------------------------------------------------

    private function requireThemeBackend(): void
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

    private function makeAdmin(string $email): User
    {
        return User::factory()->create([
            'tenant_id' => null,
            'role' => User::ROLE_PLATFORM_ADMIN,
            'email' => $email,
        ]);
    }

    private function png(string $name = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 100, 100);
    }

    // ------------------------------------------------------------------
    // URLs.
    // ------------------------------------------------------------------

    private function loginUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/giris');
    }

    private function appearanceUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/gorunum');
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function appearancePreviewUrl(string $slug, array $query = []): string
    {
        $url = $this->tenantHost($slug, '/yonetim/gorunum/onizleme');

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }

    // ------------------------------------------------------------------
    // Server catalog discovery (never hardcoded colors).
    // ------------------------------------------------------------------

    /**
     * Exact index contract: themes is the ThemeRegistry::themes() list,
     * fonts the ThemeRegistry::fonts() list, colors the
     * ThemeRegistry::colors() list (legacy + theme defaults), current the
     * ThemeSettings::resolve() triple.
     *
     * @param  TestResponse<SymfonyResponse>  $response
     * @return array<string, mixed>
     */
    private function themeProps(TestResponse $response): array
    {
        /** @var mixed $page */
        $page = $response->viewData('page');
        $this->assertIsArray($page, 'Appearance index must be an Inertia response with a page object.');
        $this->assertIsArray($page['props'] ?? null, 'Appearance index Inertia page must expose props.');

        /** @var array<string, mixed> $props */
        $props = $page['props'];

        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private function catalogThemeKeys(array $props): array
    {
        $this->assertArrayHasKey('themes', $props, 'Appearance index must expose a themes catalog.');
        $raw = $props['themes'];

        foreach ($raw as $entry) {
            $this->assertSame(
                ['key', 'label', 'description', 'default_primary_color', 'default_font_key', 'default_display_font', 'variant', 'preview_image'],
                array_keys($entry),
                'Each themes entry must carry exactly the registry keys.'
            );
            $this->assertNotSame('', trim((string) ($entry['label'] ?? '')));
            $this->assertNotSame('', trim((string) ($entry['description'] ?? '')));
            $this->assertSame('/theme-previews/'.$entry['variant'].'.webp', $entry['preview_image']);
        }

        $keys = array_column($raw, 'key');
        $this->assertSame(
            ['minimal', 'cafe', 'premium', 'riviera', 'botanica', 'street', 'sakura', 'patisserie', 'azure', 'bistro'],
            $keys,
            'Themes catalog must be exactly the ten locked themes.'
        );

        // Legacy keys survive in place with explicit variant slugs.
        $variants = array_column($raw, 'variant', 'key');
        $this->assertSame('canvas', $variants['minimal']);
        $this->assertSame('espresso', $variants['cafe']);
        $this->assertSame('noir', $variants['premium']);

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private function catalogFontKeys(array $props): array
    {
        $this->assertArrayHasKey('fonts', $props, 'Appearance index must expose a fonts catalog.');
        $raw = $props['fonts'];

        foreach ($raw as $entry) {
            $this->assertSame(['key', 'label', 'family'], array_keys($entry), 'Each fonts entry must carry exactly key+label+family.');
        }

        $keys = array_column($raw, 'key');
        $this->assertSame(ThemeRegistry::fontKeys(), $keys, 'Fonts catalog must be the theme default plus the three locked fonts plus the twelve family fonts.');

        return $keys;
    }

    /**
     * The color allowlist is discovered from the server catalog only:
     * #RRGGBB entries with non-empty labels and an is_theme_default flag.
     * The six legacy values are asserted exactly (never silently dropped);
     * the ten theme-specified defaults must be flagged true. Values are
     * never hardcoded beyond the legacy six — the palette evolves without
     * test edits.
     *
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private function catalogColors(array $props): array
    {
        $this->assertArrayHasKey('colors', $props, 'Appearance index must expose a colors catalog.');
        $raw = $props['colors'];

        foreach ($raw as $entry) {
            $this->assertSame(['value', 'label', 'is_theme_default'], array_keys($entry), 'Each colors entry must carry exactly value+label+is_theme_default.');
            $this->assertMatchesRegularExpression(
                '/^#[0-9A-Fa-f]{6}$/',
                (string) ($entry['value'] ?? ''),
                'Each allowlisted color must be a #RRGGBB hex value.'
            );
            $this->assertIsString($entry['label']);
            $this->assertNotSame('', trim($entry['label']));
            $this->assertIsBool($entry['is_theme_default']);
        }

        $colors = array_column($raw, 'value');
        $this->assertCount(16, $colors, 'Colors allowlist must hold the six legacy plus ten theme-default entries.');
        $this->assertSame($colors, array_values(array_unique($colors)), 'Colors allowlist must not repeat entries.');

        $legacy = array_slice($colors, 0, 6);
        $this->assertSame(['#1F2937', '#92400E', '#047857', '#1D4ED8', '#BE123C', '#57534E'], $legacy, 'Legacy colors must be preserved in order.');
        foreach (array_slice($raw, 0, 6) as $entry) {
            $this->assertFalse($entry['is_theme_default']);
        }

        $flagged = array_column(array_filter($raw, fn ($c): bool => $c['is_theme_default']), 'value');
        $this->assertCount(10, $flagged, 'Exactly the ten theme defaults must be flagged.');

        return $colors;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    private function catalogCurrent(array $props): array
    {
        $this->assertArrayHasKey('current', $props, 'Appearance index must expose the resolved current triple.');
        $current = $props['current'];
        $this->assertSame(
            ['theme_key', 'primary_color', 'font_key'],
            array_keys($current),
            'current must carry exactly the resolved triple.'
        );

        return $current;
    }

    /**
     * @return array{props: array<string, mixed>, color: string, current: array{theme_key: string, primary_color: string, font_key: string}}
     */
    private function appearanceCatalog(Tenant $tenant, User $owner): array
    {
        $response = $this->actingAs($owner)->get($this->appearanceUrl($tenant->slug));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('themes/index'));

        $props = $this->themeProps($response);
        $colors = $this->catalogColors($props);

        return ['props' => $props, 'color' => $colors[0], 'current' => $this->catalogCurrent($props)];
    }

    /**
     * Locked $theme payload contract shared by the public menu, the owner
     * preview and public pages: exact keys, legacy key preserved,
     * explicit variant slug, shared trusted view, allowlisted font and
     * color, canonical raw color with an is_custom_color flag.
     *
     * @param  array<string, mixed>  $theme
     */
    private function assertThemePayload(array $theme, string $expectedKey, string $expectedVariant, bool $isPreview): void
    {
        $this->assertSame(
            ['key', 'label', 'variant', 'primary_color', 'font_key', 'font_stack', 'font_css', 'view', 'is_preview', 'is_custom_color'],
            array_keys($theme),
            '$theme must carry exactly the locked keys.'
        );
        $this->assertSame($expectedKey, $theme['key']);
        $this->assertSame($expectedVariant, $theme['variant']);
        $this->assertSame('themes.menu', $theme['view']);
        $this->assertIsString($theme['label']);
        $this->assertNotSame('', trim($theme['label']));
        $this->assertContains($theme['font_key'], ThemeRegistry::fontKeys());
        $this->assertIsString($theme['font_stack']);
        $this->assertNotSame('', trim($theme['font_stack']));
        $this->assertSame(ThemeRegistry::fontCssFor($theme['font_key']), $theme['font_css']);
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', (string) ($theme['primary_color'] ?? ''));
        $this->assertIsBool($theme['is_custom_color']);
        $this->assertSame($isPreview, $theme['is_preview']);
    }

    // ------------------------------------------------------------------
    // Rich menu fixture + snapshots.
    // ------------------------------------------------------------------

    /**
     * Seeds one visible category with available/unavailable/XSS/long/
     * imageless/real-image products plus hidden and empty categories.
     * Returns key strings for leak assertions and the stored image path.
     *
     * @return array<string, mixed>
     */
    private function seedRichMenu(Tenant $tenant): array
    {
        $evilName = '<img src=x onerror=alert("urun")>';
        $evilDesc = 'Açıklama <b>kalın</b> & "tırnak"';
        $longName = str_repeat('Çokuzunürünadı', 10);

        $visible = $this->makeCategory($tenant, ['name' => 'Kahvaltı', 'sort_order' => 0]);
        $this->makeProduct($tenant, $visible, [
            'name' => 'Menemen', 'description' => 'Lezzetli', 'price' => '1250.00', 'sort_order' => 0,
        ]);
        $this->makeProduct($tenant, $visible, [
            'name' => 'Tükenen Dürüm', 'price' => '99.90', 'is_available' => false, 'sort_order' => 1,
        ]);
        $this->makeProduct($tenant, $visible, [
            'name' => $longName, 'description' => null, 'price' => '5.00', 'sort_order' => 2,
        ]);
        $this->makeProduct($tenant, $visible, [
            'name' => $evilName, 'description' => $evilDesc, 'price' => '7.50', 'sort_order' => 3,
        ]);
        $imaged = $this->makeProduct($tenant, $visible, [
            'name' => 'Görsel Ürün', 'price' => '20.00', 'sort_order' => 4,
        ]);
        $this->makeProduct($tenant, $visible, [
            'name' => 'Saklı Ürün', 'is_visible' => false, 'sort_order' => 5,
        ]);

        $imagePath = 'tenants/'.$tenant->getKey().'/products/'.Str::uuid()->toString().'.png';
        Storage::disk('local')->put($imagePath, 'fake-bytes');
        $tenant->makeCurrent();

        try {
            $imaged->forceFill(['image_path' => $imagePath])->save();
        } finally {
            Tenant::forgetCurrent();
        }

        $hiddenCat = $this->makeCategory($tenant, ['name' => 'Gizli Kat', 'is_visible' => false, 'sort_order' => 6]);
        $this->makeProduct($tenant, $hiddenCat, ['name' => 'Gizli Kat Ürünü']);

        $this->makeCategory($tenant, ['name' => 'Boş Kat', 'sort_order' => 7]);

        return [
            'evilName' => $evilName,
            'evilDesc' => $evilDesc,
            'longName' => $longName,
            'imagePath' => $imagePath,
            'imageProductId' => $imaged->getKey(),
            'imageUrl' => '/medya/urun/'.$imaged->getKey().'?v='.sha1($imagePath),
        ];
    }

    private function uploadBranding(Tenant $tenant, User $owner): void
    {
        $this->actingAs($owner)->post($this->tenantHost($tenant->slug, '/yonetim/isletme-ayarlari'), [
            '_method' => 'PATCH',
            'name' => $tenant->name,
            'logo' => $this->png('logo.png'),
            'cover' => $this->png('cover.png'),
        ])->assertStatus(303);

        $fresh = $tenant->fresh();
        $this->assertNotNull($fresh->logo_path, 'Logo must be stored before theme assertions.');
        $this->assertNotNull($fresh->cover_path, 'Cover must be stored before theme assertions.');
    }

    /**
     * Full content snapshot: every tenant column (appearance updated_at
     * exempt — saving a theme legitimately touches it) plus every column
     * of every category, product, page and page_block row (ids, image
     * paths, visibility, sort orders, timestamps). Pages ride along only
     * when the Phase 06 tables exist. Proves save/preview never mutates
     * content.
     *
     * @return array<string, mixed>
     */
    private function snapshotContent(Tenant $tenant): array
    {
        $tenant->makeCurrent();

        try {
            $categories = Category::query()->orderBy('id')->get()->map(
                fn (Category $c): array => $c->getAttributes()
            )->all();

            $products = Product::query()->orderBy('id')->get()->map(
                fn (Product $p): array => $p->getAttributes()
            )->all();
        } finally {
            Tenant::forgetCurrent();
        }

        $profile = $tenant->fresh()->getAttributes();
        unset($profile['updated_at']);

        $snapshot = [
            'tenant' => $profile,
            'categories' => $categories,
            'products' => $products,
        ];

        if (Schema::hasTable('pages') && Schema::hasTable('page_blocks')) {
            $tenantId = (int) $tenant->getKey();
            $snapshot['pages'] = DB::table('pages')->where('tenant_id', $tenantId)->orderBy('id')->get()
                ->map(fn ($row): array => (array) $row)->all();
            $snapshot['blocks'] = DB::table('page_blocks')->where('tenant_id', $tenantId)->orderBy('id')->get()
                ->map(fn ($row): array => (array) $row)->all();
        }

        return $snapshot;
    }

    /**
     * Phase 06 guard + minimal page seed (HTTP only, no model coupling).
     */
    private function requirePageBackend(): void
    {
        $this->assertTrue(class_exists(Page::class), 'Page model is missing.');
        $this->assertTrue(class_exists(PageBlock::class), 'PageBlock model is missing.');
        $this->assertTrue(
            Schema::hasTable('pages') && Schema::hasTable('page_blocks'),
            'pages/page_blocks tables are not migrated.'
        );
    }

    /**
     * Seeds one published navigation page with heading + text blocks via
     * HTTP (exercises the real Phase 06 contract).
     */
    private function seedSimplePage(Tenant $tenant, User $owner): void
    {
        $this->actingAs($owner)->post($this->tenantHost($tenant->slug, '/yonetim/sayfalar'), [
            'title' => 'Hakkımızda',
            'slug' => 'hakkimizda',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ])->assertRedirect();

        $tenant->makeCurrent();

        try {
            $pageId = (int) DB::table('pages')->where('tenant_id', $tenant->getKey())->where('slug', 'hakkimizda')->value('id');
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertGreaterThan(0, $pageId, 'Seeded page must exist.');

        $this->actingAs($owner)->post($this->tenantHost($tenant->slug, '/yonetim/sayfalar/'.$pageId.'/bloklar'), [
            'type' => 'heading',
            'data' => ['text' => 'Hikayemiz', 'level' => 2],
        ])->assertRedirect();

        $this->actingAs($owner)->post($this->tenantHost($tenant->slug, '/yonetim/sayfalar/'.$pageId.'/bloklar'), [
            'type' => 'text',
            'data' => ['text' => '2010 yılından beri hizmet veriyoruz.'],
        ])->assertRedirect();
    }

    /**
     * @return array{business: array<string, mixed>, categories: array<int, array<string, mixed>>, is_empty: bool}
     */
    private function readerMenu(Tenant $tenant): array
    {
        $tenant->makeCurrent();

        try {
            return BusinessMenuReader::forCurrent()->toArray();
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @return TestResponse<SymfonyResponse>
     */
    private function publicMenuResponse(string $slug): TestResponse
    {
        return $this->get($this->tenantHost($slug, '/'));
    }
}
