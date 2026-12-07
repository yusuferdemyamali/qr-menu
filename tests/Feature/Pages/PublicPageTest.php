<?php

declare(strict_types=1);

namespace Tests\Feature\Pages;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 06 public page lane (TEST-ONLY). Drafts 404 even for the owner;
 * corrupt blocks are skipped, never raw-rendered; / stays the menu. */
class PublicPageTest extends TestCase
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

    /**
     * @return array{color: string, colors: list<string>}
     */
    private function appearanceColor(Tenant $tenant, User $owner): array
    {
        $response = $this->actingAs($owner)->get($this->tenantHost($tenant->slug, '/yonetim/gorunum'));
        $response->assertOk();
        /** @var mixed $page */
        $page = $response->viewData('page');
        $this->assertIsArray($page);
        /** @var array<string, mixed> $props */
        $props = $page['props'];
        $colors = array_column($props['colors'], 'value');
        $this->assertNotEmpty($colors);

        return ['color' => $colors[0], 'colors' => $colors];
    }

    private function saveTheme(Tenant $tenant, User $owner, string $themeKey): void
    {
        ['color' => $color] = $this->appearanceColor($tenant, $owner);

        $this->actingAs($owner)->patch($this->tenantHost($tenant->slug, '/yonetim/gorunum'), [
            'theme_key' => $themeKey,
            'primary_color' => $color,
            'font_key' => 'sans',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_draft_page_is_closed_even_for_the_owner(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], [
            'slug' => 'taslak',
            'is_published' => false,
            'show_in_navigation' => true,
        ]);
        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Gizli içerik']);

        // Anonymous and owner alike: drafts are not publicly routable.
        $this->get($this->publicPageUrl('acme', 'taslak'))->assertNotFound();
        $this->actingAs($made['owner'])->get($this->publicPageUrl('acme', 'taslak'))->assertNotFound();

        // Navigation exposes only published + visible pages.
        $nav = $this->viewNavigation($this->get($this->tenantHost('acme', '/'))->assertOk());
        $this->assertSame([], $nav);

        // Publishing flips the same URL live immediately (no cache layer).
        $this->actingAs($made['owner'])->patch($this->pagesUrl('acme', '/'.$page->getKey()), [
            'title' => 'Hakkımızda',
            'slug' => 'taslak',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ])->assertRedirect();

        $this->get($this->publicPageUrl('acme', 'taslak'))
            ->assertOk()
            ->assertViewIs('public.page')
            ->assertSee('Gizli içerik', false);
    }

    public function test_published_page_renders_locked_public_page_contract(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], [
            'title' => 'Hakkımızda',
            'slug' => 'hakkimizda',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ]);
        $heading = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'heading', ['text' => 'Hikayemiz', 'level' => 2]);
        $text = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Merhaba dünya.']);
        $image = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'Vitrin', 'caption' => 'Mağaza önü'], ['image' => $this->pngUpload()]);

        $response = $this->get($this->publicPageUrl('acme', 'hakkimizda'));
        $response->assertOk();
        $response->assertViewIs('public.page');
        $this->assertFalse($response->headers->has('X-Inertia'), 'Public pages must render without React.');

        $payload = $this->viewPagePayload($response);
        $this->assertIsArray($payload);
        foreach (['id', 'title', 'slug', 'blocks'] as $key) {
            $this->assertArrayHasKey($key, $payload, "\$page must carry {$key}.");
        }
        $this->assertSame((int) $page->getKey(), (int) $payload['id']);
        $this->assertSame('hakkimizda', $payload['slug']);
        $this->assertIsArray($payload['blocks']);
        $this->assertCount(3, $payload['blocks']);

        $byId = [];
        foreach ($payload['blocks'] as $block) {
            foreach (['id', 'type', 'data', 'sort_order', 'image_urls'] as $key) {
                $this->assertArrayHasKey($key, $block, "Each block must carry {$key}.");
            }
            $this->assertIsArray($block['image_urls']);
            $byId[(int) $block['id']] = $block;
        }

        $this->assertSame('heading', $byId[(int) $heading->getKey()]['type']);
        $this->assertSame([], $byId[(int) $heading->getKey()]['image_urls']);
        $this->assertSame('text', $byId[(int) $text->getKey()]['type']);
        $this->assertSame('image', $byId[(int) $image->getKey()]['type']);
        $this->assertCount(1, $byId[(int) $image->getKey()]['image_urls']);
        $this->assertStringStartsWith('/medya/sayfa/', (string) $byId[(int) $image->getKey()]['image_urls'][0]);

        $response->assertViewHas('business', function (array $business) use ($made): bool {
            $this->assertSame($made['tenant']->fresh()->name, $business['name'] ?? null);

            return true;
        });

        $response->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame(
                ['key', 'label', 'variant', 'primary_color', 'font_key', 'font_stack', 'font_css', 'view', 'is_preview', 'is_custom_color'],
                array_keys($theme),
                '$theme must carry the documented shared renderer keys.'
            );
            $this->assertFalse($theme['is_preview']);

            return true;
        });

        $pageView = $response->viewData('pageView');
        $this->assertIsString($pageView, 'A separate trusted $pageView must be exposed.');
        $this->assertStringStartsWith('themes.', $pageView);

        $nav = $this->viewNavigation($response);
        $this->assertCount(1, $nav);
        $this->assertSame(['title', 'slug', 'url'], array_keys($nav[0]));
        $this->assertSame('Hakkımızda', $nav[0]['title']);
        $this->assertSame('hakkimizda', $nav[0]['slug']);
        $this->assertSame('/hakkimizda', $nav[0]['url']);
    }

    public function test_all_four_block_types_render_in_all_ten_themes(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'turlar']);

        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'heading', ['text' => 'Günün Başlığı', 'level' => 3]);
        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Gövde metni burada.']);
        $image = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => 'Tek görsel', 'caption' => 'Alt yazı'], ['image' => $this->pngUpload('tek.png')]);
        $gallery = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'gallery',
            ['items' => [['alt' => 'Birinci', 'caption' => ''], ['alt' => 'İkinci', 'caption' => '2']]],
            ['images' => [$this->pngUpload('g1.png'), $this->pngUpload('g2.png')]]);

        $imageUrls = $this->blockData($made['tenant'], $image)['path'] ?? null;
        $this->assertIsString($imageUrls);

        foreach (ThemeRegistry::themeKeys() as $themeKey) {
            $this->saveTheme($made['tenant'], $made['owner'], $themeKey);

            $response = $this->get($this->publicPageUrl('acme', 'turlar'))->assertOk();
            $response->assertViewIs('public.page');

            $html = (string) $response->getContent();
            $this->assertStringContainsString('data-theme="'.$themeKey.'"', $html, "Theme {$themeKey} must stamp its marker.");
            $this->assertStringContainsString('data-variant="'.ThemeRegistry::variantFor($themeKey).'"', $html);
            $this->assertStringContainsString('Günün Başlığı', $html, "Theme {$themeKey} must render the heading.");
            $this->assertStringContainsString('Gövde metni burada.', $html, "Theme {$themeKey} must render the text block.");
            $this->assertStringContainsString('/medya/sayfa/'.$image->getKey().'/0', $html);
            $this->assertStringContainsString('/medya/sayfa/'.$gallery->getKey().'/0', $html);
            $this->assertStringContainsString('/medya/sayfa/'.$gallery->getKey().'/1', $html);

            $payload = $this->viewPagePayload($response);
            $this->assertCount(4, $payload['blocks'] ?? []);
        }
    }

    public function test_hostile_markup_is_escaped_and_never_executed(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'kotuluk']);

        $evilHeading = '<script>alert("sayfa")</script>';
        $evilText = '<img src=x onerror=alert(2)>';
        $evilAlt = '" onmouseover="alert(3)';

        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'heading', ['text' => $evilHeading, 'level' => 2]);
        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => $evilText]);
        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'image',
            ['alt' => $evilAlt, 'caption' => '<b>koyu</b>'], ['image' => $this->pngUpload()]);

        foreach (['minimal', 'premium', 'cafe'] as $themeKey) {
            $this->saveTheme($made['tenant'], $made['owner'], $themeKey);

            $html = (string) $this->get($this->publicPageUrl('acme', 'kotuluk'))->assertOk()->getContent();

            $this->assertStringNotContainsString('<script>alert("sayfa")</script>', $html, "Theme {$themeKey} must not emit raw scripts.");
            $this->assertStringNotContainsString('<img src=x', $html, "Theme {$themeKey} must not emit raw event handlers.");
            $this->assertStringNotContainsString('<b>koyu</b>', $html);
            $this->assertStringContainsString(e($evilHeading), $html);
            $this->assertStringContainsString(e($evilText), $html);
            $this->assertStringContainsString(e($evilAlt), $html);
        }
    }

    public function test_navigation_lists_only_sorted_published_visible_pages(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->createPageViaHttp($made['tenant'], $made['owner'], ['title' => 'Z Son', 'slug' => 'z-son', 'sort_order' => 1]);
        $this->createPageViaHttp($made['tenant'], $made['owner'], ['title' => 'A İlk', 'slug' => 'a-ilk', 'sort_order' => 0]);
        $this->createPageViaHttp($made['tenant'], $made['owner'], ['title' => 'Gizli', 'slug' => 'gizli', 'show_in_navigation' => false, 'sort_order' => 0]);
        $this->createPageViaHttp($made['tenant'], $made['owner'], ['title' => 'Taslak', 'slug' => 'taslak', 'is_published' => false, 'sort_order' => 0]);

        $nav = $this->viewNavigation($this->get($this->publicPageUrl('acme', 'a-ilk'))->assertOk());

        $this->assertSame(['a-ilk', 'z-son'], array_column($nav, 'slug'), 'Navigation must be sorted and filtered.');
        $this->assertSame(['/a-ilk', '/z-son'], array_column($nav, 'url'));
        $this->assertSame(['A İlk', 'Z Son'], array_column($nav, 'title'));
    }

    public function test_navigation_also_ships_with_menu_and_preview(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPageViaHttp($made['tenant'], $made['owner'], ['title' => 'İletişim', 'slug' => 'iletisim', 'sort_order' => 0]);
        ['color' => $color] = $this->appearanceColor($made['tenant'], $made['owner']);

        $menuNav = $this->viewNavigation($this->get($this->tenantHost('acme', '/'))->assertOk());
        $this->assertSame(['iletisim'], array_column($menuNav, 'slug'));
        $this->assertSame(['/iletisim'], array_column($menuNav, 'url'));

        $preview = $this->actingAs($made['owner'])->get(
            $this->tenantHost('acme', '/yonetim/gorunum/onizleme?theme_key=minimal&primary_color='.urlencode($color).'&font_key=sans')
        )->assertOk();
        $previewNav = $this->viewNavigation($preview);
        $this->assertSame(['iletisim'], array_column($previewNav, 'slug'));
    }

    public function test_slug_update_moves_the_public_url(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'eski-ad']);

        $this->actingAs($made['owner'])->patch($this->pagesUrl('acme', '/'.$page->getKey()), [
            'title' => 'Hakkımızda',
            'slug' => 'yeni-ad',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ])->assertRedirect();

        $this->get($this->publicPageUrl('acme', 'eski-ad'))->assertNotFound();
        $this->get($this->publicPageUrl('acme', 'yeni-ad'))->assertOk()->assertViewIs('public.page');
    }

    public function test_root_stays_the_menu_and_catchall_does_not_swallow_system_paths(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'hakkimizda']);

        $this->get($this->tenantHost('acme', '/'))->assertOk()->assertViewIs('public.menu');
        $this->get($this->publicPageUrl('acme', 'bilinmeyen-sayfa'))->assertNotFound();

        // Management and login routes keep working with pages present. The
        // login page is guest-only, so log out first: an authenticated
        // session would redirect to /yonetim instead of 200.
        $this->actingAs($made['owner'])->get($this->pagesUrl('acme'))->assertOk();

        Auth::guard('web')->logout();
        $this->get($this->tenantHost('acme', '/yonetim/giris'))->assertOk();
    }

    public function test_corrupt_persisted_blocks_are_skipped_without_raw_render(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'bozuk']);
        $good = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Sağlam içerik']);

        // Bypass controller validation: empty data and wrong-shaped data.
        $this->forceBlock($made['tenant'], $page, ['type' => 'heading', 'data' => [], 'sort_order' => 5]);
        $this->forceBlock($made['tenant'], $page, ['type' => 'text', 'data' => ['text' => 12345], 'sort_order' => 6]);

        $response = $this->get($this->publicPageUrl('acme', 'bozuk'))->assertOk();
        $payload = $this->viewPagePayload($response);
        $this->assertIsArray($payload);

        $ids = array_column($payload['blocks'] ?? [], 'id');
        $this->assertContains((int) $good->getKey(), $ids, 'Valid blocks must still render.');
        $this->assertCount(1, $payload['blocks'] ?? [], 'Corrupt blocks must be skipped by the reader.');

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Sağlam içerik', $html);
        $this->assertStringNotContainsString('12345', $html, 'Corrupt data must never leak raw.');
    }

    public function test_inactive_tenant_hides_pages_and_keeps_content_on_reactivation(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'hakkimizda']);
        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Selam']);

        $made['tenant']->update(['is_active' => false]);

        $this->get($this->publicPageUrl('acme', 'hakkimizda'))->assertServiceUnavailable();
        $this->get($this->tenantHost('acme', '/'))->assertServiceUnavailable();
        $this->actingAs($made['owner'])->get($this->pagesUrl('acme'))->assertServiceUnavailable();

        $made['tenant']->update(['is_active' => true]);

        $this->get($this->publicPageUrl('acme', 'hakkimizda'))->assertOk()->assertSee('Selam', false);
    }

    public function test_management_list_and_edit_use_inertia_pages(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'hakkimizda']);

        $this->actingAs($made['owner'])->get($this->pagesUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($inertia) => $inertia
                ->component('pages/index')
                ->where('tenant.slug', 'acme')
                ->has('pages'));

        $this->actingAs($made['owner'])->get($this->pagesUrl('acme', '/'.$page->getKey()))
            ->assertOk()
            ->assertInertia(fn ($inertia) => $inertia
                ->component('pages/edit')
                ->where('tenant.slug', 'acme')
                ->where('page.id', (int) $page->getKey())
                ->where('page.slug', 'hakkimizda')
                ->has('page.blocks'));
    }
}
