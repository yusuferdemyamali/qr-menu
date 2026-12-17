<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Themes\MakesThemeFixtures;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 08 inactive-tenant gate lane (TEST-ONLY).
 * Contract: the tenant host resolves its row fresh per request; an inactive
 * tenant answers 503 with the generic public.unavailable view BEFORE any
 * session, controller, binding, preview or media handling. The 503 carries
 * no-store/private cache directives plus noindex, exposes no tenant content
 * and leaves no tenant context behind. Unknown hosts/tenants still 404.
 * No new migrations, cache or packages. */
class InactiveTenantGateTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        MakesTenantRequests::setUp as private setUpTenantRequests;
    }
    use MakesThemeFixtures;

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    private function makeAdmin(string $email): User
    {
        $admin = User::factory()->platformAdmin()->create(['email' => $email]);
        $admin->update(['password' => 'yonetici-sifre-123']);

        return $admin->fresh();
    }

    private function adminLogin(string $email): void
    {
        $this->post($this->baseHost().'/admin/giris', [
            'email' => $email,
            'password' => 'yonetici-sifre-123',
        ])->assertRedirect($this->baseHost().'/admin');
    }

    private function adminDeactivate(Tenant $tenant, User $admin, bool $active): void
    {
        $this->actingAs($admin)
            ->patch($this->baseHost().'/admin/isletmeler/'.$tenant->getKey().'/durum', ['is_active' => $active])
            ->assertStatus(303);
    }

    /**
     * @param  array<string, mixed>  $seed
     */
    private function assertGenericUnavailable(string $html, array $seed): void
    {
        foreach (['Menemen', 'Hikayemiz', '2010 yılından beri'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringNotContainsString((string) ($seed['longName'] ?? 'Çokuzunürünadı'), $html);
        $this->assertStringNotContainsString('owner@acme.test', $html);
        $this->assertStringNotContainsString('Tükendi', $html);
    }

    private function assertUnavailableHeaders(): void
    {
        $this->get($this->tenantHost('acme', '/'))->assertServiceUnavailable();
    }

    public function test_inactive_menu_is_generic_503_without_context_and_unknown_stays_404(): void
    {
        $this->requireThemeBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $seed = $this->seedRichMenu($madeA['tenant']);
        $this->uploadBranding($madeA['tenant'], $madeA['owner']);

        // uploadBranding authenticates via actingAs; drop that test-only
        // identity so the generic-503 assertions below run as a true guest.
        Auth::guard('web')->logout();
        $this->app['auth']->forgetGuards();

        // Healthy first: the public menu renders with content.
        $this->get($this->tenantHost('acme', '/'))->assertOk()->assertSee('Menemen', false);

        $madeA['tenant']->update(['is_active' => false]);

        $response = $this->get($this->tenantHost('acme', '/'));
        $response->assertServiceUnavailable();
        $response->assertViewIs('public.unavailable');

        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringContainsString('private', $cache);

        $robots = (string) $response->headers->get('X-Robots-Tag');
        $html = (string) $response->getContent();
        $this->assertTrue(
            str_contains(strtolower($robots), 'noindex') || str_contains(strtolower($html), 'noindex'),
            'Inactive response must signal noindex via header or meta.'
        );

        $this->assertGenericUnavailable($html, $seed);
        $this->assertGuest();
        $this->assertNull(Tenant::current(), 'No tenant context may survive an inactive gate.');

        // Unknown hosts/tenants are still 404, never 503.
        $this->get('http://unknown.'.config('app.base_domain').'/')->assertNotFound();
        $this->get($this->tenantHost('bilinmeyen', '/'))->assertNotFound();

        // Sibling tenant B is unaffected and leaks nothing from A.
        $htmlB = (string) $this->get($this->tenantHost('bcafe', '/'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Menemen', $htmlB);
    }

    public function test_inactive_blocks_public_preview_media_and_qr_with_owner_session(): void
    {
        $this->requireThemeBackend();
        $this->requirePageBackend();
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');

        // Real preauthenticated owner session, proven while ACTIVE before
        // any actingAs call: the login redirects and the raw cookie alone
        // opens the dashboard. actingAs history poisons later cookie
        // replays in the same process, so the proof comes first.
        $login = $this->postTenant($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email, 'password' => 'dogru-sifre-123',
        ]);
        $login->assertRedirect($this->tenantHost('acme', '/yonetim'));
        $this->assertAuthenticatedAs($made['owner']);

        $cookieName = (string) config('session.cookie');
        $cookie = $login->getCookie($cookieName, false);
        $this->assertNotNull($cookie, 'Owner login must issue a session cookie.');
        $cookieValue = (string) $cookie->getValue();

        $this->app['auth']->forgetGuards();
        $this->withUnencryptedCookie($cookieName, $cookieValue)
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertOk();

        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $product = $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);
        $this->seedSimplePage($made['tenant'], $made['owner']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        // Product image through the real owner endpoint.
        $this->actingAs($made['owner'])->patch(
            $this->tenantHost('acme', '/yonetim/menu/urunler/'.$product->getKey()),
            [
                'category_id' => $category->getKey(),
                'name' => 'Menemen',
                'price' => '125.00',
                'image' => $this->png('urun.png'),
            ]
        )->assertStatus(303);
        $productImageUrl = $this->tenantHost('acme', '/medya/urun/'.$product->getKey());
        $this->get($productImageUrl)->assertOk();

        // Page image block through the real owner endpoint.
        $tenantId = (int) $made['tenant']->getKey();
        $made['tenant']->makeCurrent();
        try {
            $pageId = (int) DB::table('pages')
                ->where('tenant_id', $tenantId)->where('slug', 'hakkimizda')->value('id');
        } finally {
            Tenant::forgetCurrent();
        }
        $blockResponse = $this->actingAs($made['owner'])->post(
            $this->tenantHost('acme', '/yonetim/sayfalar/'.$pageId.'/bloklar'),
            ['type' => 'image', 'data' => ['alt' => 'Vitrin', 'caption' => ''], 'image' => $this->png('sayfa.png')]
        );
        $this->assertLessThan(400, $blockResponse->status());
        $made['tenant']->makeCurrent();
        try {
            $blockId = (int) PageBlock::query()->orderBy('id', 'desc')->value('id');
        } finally {
            Tenant::forgetCurrent();
        }
        $pageImageUrl = $this->tenantHost('acme', '/medya/sayfa/'.$blockId.'/0');

        // Sanity while active: every surface is reachable, and all three
        // media types serve private, ETag-revalidated media (max-age=0):
        // never public/immutable, and the browser must revalidate.
        $this->get($this->tenantHost('acme', '/'))->assertOk();
        $this->get($this->tenantHost('acme', '/hakkimizda'))->assertOk();
        $this->get($pageImageUrl)->assertOk();

        foreach ([$this->tenantHost('acme', '/medya/logo'), $productImageUrl, $pageImageUrl] as $mediaUrl) {
            $media = $this->get($mediaUrl)->assertOk();
            $mediaCache = (string) $media->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $mediaCache, $mediaUrl.' must be private.');
            $this->assertStringContainsString('max-age=0', $mediaCache, $mediaUrl.' must revalidate.');
            $this->assertStringContainsString('must-revalidate', $mediaCache, $mediaUrl.' must revalidate.');
            $this->assertStringNotContainsString('no-store', $mediaCache, $mediaUrl.' should be revalidation-cacheable.');
            $this->assertStringNotContainsString('immutable', $mediaCache, $mediaUrl.' must not be immutable.');
            $this->assertNotEmpty($media->headers->get('ETag'), $mediaUrl.' must carry an ETag.');
        }

        // THEN deactivate: the exact same cookie is replayed with no fallback.
        $made['tenant']->update(['is_active' => false]);

        Auth::guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $session = $this->withUnencryptedCookie($cookieName, $cookieValue);

        foreach ([
            '/',
            '/hakkimizda',
            '/medya/logo',
            '/medya/cover',
            '/medya/urun/'.$product->getKey(),
            '/medya/sayfa/'.$blockId.'/0',
            '/yonetim',
            '/yonetim/isletme-ayarlari',
            '/yonetim/menu',
            '/yonetim/sayfalar',
            '/yonetim/gorunum',
            '/yonetim/gorunum/onizleme',
            '/yonetim/qr-kod',
            '/yonetim/qr-kod/onizleme',
            '/yonetim/qr-kod/indir/png',
            '/yonetim/qr-kod/indir/svg',
        ] as $path) {
            $hit = $session->get($this->tenantHost('acme', $path));
            $hit->assertServiceUnavailable();
            $hit->assertDontSee('Menemen', false);
            $hit->assertDontSee('Hikayemiz', false);
            $hit->assertDontSee('owner@acme.test', false);
        }
        $this->assertNull(Tenant::current());
        $this->assertGuest();

        // Inactive conditional requests gate 503, never 304; nonexistent
        // owner IDs gate 503 before route binding resolves them.
        $session->get($this->tenantHost('acme', '/'), [
            'If-None-Match' => '*',
            'If-Modified-Since' => 'Wed, 21 Oct 2015 07:28:00 GMT',
        ])->assertServiceUnavailable();
        $session->get($productImageUrl, ['If-None-Match' => '*'])
            ->assertServiceUnavailable();
        $session->get($this->tenantHost('acme', '/yonetim/menu/urunler/999999'))
            ->assertServiceUnavailable();
        $session->get($this->tenantHost('acme', '/yonetim/menu/kategoriler/999999'))
            ->assertServiceUnavailable();
        $session->get($this->tenantHost('acme', '/yonetim/sayfalar/999999'))
            ->assertServiceUnavailable();
    }

    public function test_inactive_blocks_owner_writes_and_json_without_mutation(): void
    {
        $this->requireThemeBackend();
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $product = $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);
        $this->seedSimplePage($made['tenant'], $made['owner']);
        $before = $this->snapshotContent($made['tenant']);

        $made['tenant']->update(['is_active' => false]);

        // Pre-authenticated owner session: reads and writes all hit the gate.
        $owner = $made['owner'];
        $this->actingAs($owner)->get($this->tenantHost('acme', '/yonetim/menu'))->assertServiceUnavailable();
        $this->actingAs($owner)->get($this->tenantHost('acme', '/yonetim/sayfalar'), ['Accept' => 'application/json'])
            ->assertServiceUnavailable();
        $this->actingAs($owner)->post($this->tenantHost('acme', '/yonetim/menu/kategoriler'), [
            'name' => 'Sızma', 'sort_order' => 9,
        ])->assertServiceUnavailable();
        $this->actingAs($owner)->patch(
            $this->tenantHost('acme', '/yonetim/menu/urunler/'.$product->getKey()),
            ['category_id' => $category->getKey(), 'name' => 'Sızma Ürün', 'price' => '1.00']
        )->assertServiceUnavailable();
        $this->actingAs($owner)
            ->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), ['name' => 'Sızma Kafe'])
            ->assertServiceUnavailable();
        $this->actingAs($owner)
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'premium', 'primary_color' => '#1D4ED8', 'font_key' => 'serif',
            ])->assertServiceUnavailable();

        // JSON write variant carries no product names either.
        $json = $this->actingAs($owner)->post(
            $this->tenantHost('acme', '/yonetim/menu/urunler'),
            ['category_id' => $category->getKey(), 'name' => 'Sızma', 'price' => '1.00'],
            ['Accept' => 'application/json']
        );
        $json->assertServiceUnavailable();
        $json->assertDontSee('Menemen', false);

        $after = $this->snapshotContent($made['tenant']);
        $this->assertEquals($before['categories'], $after['categories']);
        $this->assertEquals($before['products'], $after['products']);
        $this->assertEquals($before['pages'] ?? [], $after['pages'] ?? []);
        $this->assertEquals($before['blocks'] ?? [], $after['blocks'] ?? []);
        $this->assertSame($before['tenant']['name'], $after['tenant']['name']);
    }

    public function test_admin_reactivation_restores_exact_content_media_and_theme(): void
    {
        $this->requireThemeBackend();
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $this->seedRichMenu($madeA['tenant']);
        $this->seedSimplePage($madeA['tenant'], $madeA['owner']);
        $this->uploadBranding($madeA['tenant'], $madeA['owner']);
        $seedB = $this->seedRichMenu($madeB['tenant']);

        ['color' => $color] = $this->appearanceCatalog($madeA['tenant'], $madeA['owner']);
        $this->actingAs($madeA['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'cafe', 'primary_color' => $color, 'font_key' => 'rounded',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Real product image bytes through the owner endpoint.
        $mediaCat = $this->makeCategory($madeA['tenant'], ['name' => 'Medya']);
        $mediaProduct = $this->makeProduct($madeA['tenant'], $mediaCat, ['name' => 'Medya Ürün']);
        $this->actingAs($madeA['owner'])->patch(
            $this->tenantHost('acme', '/yonetim/menu/urunler/'.$mediaProduct->getKey()),
            [
                'category_id' => $mediaCat->getKey(),
                'name' => 'Medya Ürün',
                'price' => '50.00',
                'image' => $this->png('medya-urun.png'),
            ]
        )->assertStatus(303);
        $productPath = (string) $mediaProduct->fresh()->getAttribute('image_path');
        $this->assertNotSame('', $productPath, 'Product image path must be stored.');
        $productBytes = Storage::disk('local')->get($productPath);
        $this->assertNotFalse($productBytes, 'Product image bytes must be stored.');
        $productResponse = $this->get($this->tenantHost('acme', '/medya/urun/'.$mediaProduct->getKey()))->assertOk();
        $productPublic = (string) $productResponse->streamedContent();
        $this->assertSame($productBytes, $productPublic, 'Public product bytes must equal stored bytes.');

        // Real page image block bytes through the owner endpoint.
        $tenantAId = (int) $madeA['tenant']->getKey();
        $madeA['tenant']->makeCurrent();
        try {
            $hakPageId = (int) DB::table('pages')
                ->where('tenant_id', $tenantAId)->where('slug', 'hakkimizda')->value('id');
        } finally {
            Tenant::forgetCurrent();
        }
        $blockCreated = $this->actingAs($madeA['owner'])->post(
            $this->tenantHost('acme', '/yonetim/sayfalar/'.$hakPageId.'/bloklar'),
            ['type' => 'image', 'data' => ['alt' => 'Vitrin', 'caption' => 'Mağaza'], 'image' => $this->png('magaza.png')]
        );
        $this->assertLessThan(400, $blockCreated->status(), 'Page image block must be created.');
        $madeA['tenant']->makeCurrent();
        try {
            /** @var PageBlock $imgBlock */
            $imgBlock = PageBlock::query()->orderBy('id', 'desc')->firstOrFail();
        } finally {
            Tenant::forgetCurrent();
        }
        $blockData = $imgBlock->getAttribute('data');
        $pageImagePath = is_array($blockData) ? (string) ($blockData['path'] ?? '') : '';
        $this->assertNotSame('', $pageImagePath, 'Page image path must be stored.');
        $pageImageBytes = Storage::disk('local')->get($pageImagePath);
        $this->assertNotFalse($pageImageBytes, 'Page image bytes must be stored.');
        $pageImageResponse = $this->get(
            $this->tenantHost('acme', '/medya/sayfa/'.$imgBlock->getKey().'/0')
        )->assertOk();
        $pageImagePublic = (string) $pageImageResponse->streamedContent();
        $this->assertSame($pageImageBytes, $pageImagePublic, 'Public page bytes must equal stored bytes.');

        $snapshotA = $this->snapshotContent($madeA['tenant']);
        $snapshotB = $this->snapshotContent($madeB['tenant']);
        $logoBytes = Storage::disk('local')->get((string) $madeA['tenant']->fresh()->logo_path);
        $coverBytes = Storage::disk('local')->get((string) $madeA['tenant']->fresh()->cover_path);
        $slugBefore = $madeA['tenant']->fresh()->slug;

        $admin = $this->makeAdmin('reactivate@test.invalid');
        $this->adminLogin($admin->email);
        $this->adminDeactivate($madeA['tenant'], $admin, false);

        $this->assertFalse($madeA['tenant']->fresh()->is_active);
        $this->get($this->tenantHost('acme', '/'))->assertServiceUnavailable();

        // No file was deleted by the deactivation itself.
        $this->assertNotFalse($logoBytes);
        Storage::disk('local')->assertExists((string) $madeA['tenant']->fresh()->logo_path);
        Storage::disk('local')->assertExists((string) $madeA['tenant']->fresh()->cover_path);

        // B never flinched: still active, still serving only its own rows.
        $htmlB = (string) $this->get($this->tenantHost('bcafe', '/'))->assertOk()->getContent();
        foreach ([$seedB['evilName'], $seedB['longName']] as $marker) {
            $this->assertStringContainsString(e((string) $marker), $htmlB);
        }

        // Reactivate through the same root admin path.
        $this->adminDeactivate($madeA['tenant'], $admin, true);
        $this->assertTrue($madeA['tenant']->fresh()->is_active);

        $restored = $this->snapshotContent($madeA['tenant']);
        $this->assertEquals($snapshotA['categories'], $restored['categories']);
        $this->assertEquals($snapshotA['products'], $restored['products']);
        $this->assertEquals($snapshotA['pages'] ?? [], $restored['pages'] ?? []);
        $this->assertEquals($snapshotA['blocks'] ?? [], $restored['blocks'] ?? []);
        $this->assertSame($slugBefore, $madeA['tenant']->fresh()->slug);
        $this->assertSame('cafe', $madeA['tenant']->fresh()->theme_key);
        $this->assertSame(
            Storage::disk('local')->get((string) $madeA['tenant']->fresh()->logo_path),
            $logoBytes
        );
        $this->assertSame(
            Storage::disk('local')->get((string) $madeA['tenant']->fresh()->cover_path),
            $coverBytes
        );

        // Product + page media: same reference paths, same stored bytes,
        // same public pixel bytes after reactivation.
        $this->assertSame($productPath, (string) $mediaProduct->fresh()->getAttribute('image_path'));
        $this->assertSame($productBytes, Storage::disk('local')->get($productPath));
        $restoredProduct = $this->get(
            $this->tenantHost('acme', '/medya/urun/'.$mediaProduct->getKey())
        )->assertOk();
        $this->assertSame($productPublic, (string) $restoredProduct->streamedContent());
        $freshBlockData = $imgBlock->fresh()->getAttribute('data');
        $this->assertSame($pageImagePath, is_array($freshBlockData) ? (string) ($freshBlockData['path'] ?? '') : '');
        $this->assertSame($pageImageBytes, Storage::disk('local')->get($pageImagePath));
        $restoredPageImage = $this->get(
            $this->tenantHost('acme', '/medya/sayfa/'.$imgBlock->getKey().'/0')
        )->assertOk();
        $this->assertSame($pageImagePublic, (string) $restoredPageImage->streamedContent());

        // Content is live again on the real surfaces; B is byte-identical.
        $this->get($this->tenantHost('acme', '/'))->assertOk()->assertSee('Menemen', false);
        $this->get($this->tenantHost('acme', '/hakkimizda'))->assertOk()->assertSee('Hikayemiz', false);
        $this->assertEquals($snapshotB, $this->snapshotContent($madeB['tenant']));

        // Conditional requests cannot hide the restored publication behind a stale 304.
        $this->get($this->tenantHost('acme', '/'), ['If-None-Match' => '*'])
            ->assertOk()->assertSee('Menemen', false);
    }

    public function test_same_process_active_then_inactive_and_invalid_id_precedence(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);
        $admin = $this->makeAdmin('gate@test.invalid');

        // Same process: active serves, then inactive gates, with no stale context.
        $this->get($this->tenantHost('acme', '/'))->assertOk();
        $this->assertNull(Tenant::current());

        $made['tenant']->update(['is_active' => false]);
        $this->assertUnavailableHeaders();
        $this->assertNull(Tenant::current());

        // Invalid IDs on the admin surface stay 404 even while A is inactive:
        // the tenant gate never outranks admin routing.
        $this->actingAs($admin)->get($this->baseHost().'/admin/isletmeler/abc')->assertNotFound();
        $this->actingAs($admin)->get($this->baseHost().'/admin/isletmeler/999999')->assertNotFound();
        $this->actingAs($admin)->patch($this->baseHost().'/admin/isletmeler/999999/durum', ['is_active' => true])
            ->assertNotFound();

        // Unknown tenant hosts are still 404, not 503.
        $this->get($this->tenantHost('bilinmeyen', '/'))->assertNotFound();

        // The admin detail for the real (inactive) tenant still opens: the
        // root panel keeps working while the tenant host is gated.
        $this->actingAs($admin)->get($this->baseHost().'/admin/isletmeler/'.$made['tenant']->getKey())
            ->assertOk();
    }
}
