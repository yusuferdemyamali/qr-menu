<?php

namespace Tests\Feature\QrCode;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 07 backend lane (TEST-ONLY, no UI assertions beyond the Inertia
 * contract): GET /yonetim/qr-kod renders Inertia 'qr-code/index' with
 * tenant{name,slug}, owner{name,email} and qrCode{public_url,preview_url,
 * png_url,svg_url}; GET /yonetim/qr-kod/onizleme streams an inline PNG;
 * GET /yonetim/qr-kod/indir/{png|svg} downloads an attachment. The QR
 * target is always the exact canonical HTTPS tenant root — never the
 * local APP_URL, request host, query string or forwarded headers.
 * Generation is local-only (BaconQrCode); nothing is fetched, stored or
 * tracked. Physical phone scanning stays NOT_VERIFIED here: the parent
 * lane decodes the real downloads with zbarimg/rsvg-convert. */
class QrCodeTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests;

    private function makeCategory(Tenant $tenant, string $name = 'Kahvaltı'): Category
    {
        $tenant->makeCurrent();

        try {
            /** @var Category $category */
            $category = Category::query()->create([
                'name' => $name,
                'sort_order' => 0,
                'is_visible' => true,
            ]);

            return $category;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function makeProduct(Tenant $tenant, Category $category): Product
    {
        $tenant->makeCurrent();

        try {
            /** @var Product $product */
            $product = Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Menemen',
                'description' => null,
                'price' => '125.00',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ]);

            return $product;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function expectedUrl(string $slug): string
    {
        return 'https://'.$slug.'.'.config('app.base_domain').'/';
    }

    public function test_index_renders_contract_props(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('qr-code/index')
                ->where('tenant.name', $made['tenant']->name)
                ->where('tenant.slug', 'acme')
                ->where('owner.email', $made['owner']->email)
                ->where('qrCode.public_url', $this->expectedUrl('acme'))
                ->where('qrCode.preview_url', '/yonetim/qr-kod/onizleme')
                ->where('qrCode.png_url', '/yonetim/qr-kod/indir/png')
                ->where('qrCode.svg_url', '/yonetim/qr-kod/indir/svg'));
    }

    public function test_each_tenant_gets_own_exact_url(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        foreach (['acme' => $madeA, 'bcafe' => $madeB] as $slug => $made) {
            $this->actingAs($made['owner'])
                ->get($this->tenantHost($slug, '/yonetim/qr-kod'))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('qrCode.public_url', $this->expectedUrl($slug)));
        }
    }

    public function test_target_ignores_app_url_port_and_hostile_request_input(): void
    {
        // Local APP_URL is plain HTTP with a non-default port: it must NOT
        // leak into the fixed QR target.
        config(['app.url' => 'http://'.config('app.base_domain').':8080']);

        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $response = $this->actingAs($made['owner'])->get(
            $this->tenantHost('acme', '/yonetim/qr-kod?target=https://evil.test/&public_url=https://evil.test/'),
            ['X-Forwarded-Host' => 'evil.test'],
        );

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('qrCode.public_url', $this->expectedUrl('acme')));

        // Same for the raw PNG bytes path: query input changes nothing.
        $preview = $this->actingAs($made['owner'])->get(
            $this->tenantHost('acme', '/yonetim/qr-kod/onizleme?target=https://evil.test/')
        );
        $preview->assertOk();
        $this->assertStringStartsWith("\x89PNG", (string) $preview->getContent());
    }

    public function test_preview_returns_inline_png_with_safe_headers(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $response = $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/onizleme'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('Content-Disposition', 'inline');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);

        $bytes = (string) $response->getContent();
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $bytes);

        $size = getimagesizefromstring($bytes);
        $this->assertNotFalse($size);
        // Crisp ~1024px square output with room for the quiet zone.
        $this->assertSame(1024, $size[0]);
        $this->assertSame(1024, $size[1]);
        $this->assertSame('image/png', $size['mime']);
    }

    public function test_png_download_is_attachment_with_safe_filename(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $response = $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/png'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('Content-Disposition', 'attachment; filename="qr-acme.png"');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);

        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $response->getContent());
    }

    public function test_svg_download_is_static_safe_attachment(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $response = $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/svg'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/svg+xml');
        $response->assertHeader('Content-Disposition', 'attachment; filename="qr-acme.svg"');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Security-Policy', "default-src 'none'");

        $svg = (string) $response->getContent();

        $xml = simplexml_load_string($svg);
        $this->assertNotFalse($xml, 'SVG download must be parseable XML');

        $lower = strtolower($svg);
        $this->assertStringNotContainsString('<script', $lower);
        $this->assertStringNotContainsString('javascript:', $lower);
        $this->assertStringNotContainsString('<a ', $lower);
        $this->assertStringNotContainsString('<foreignobject', $lower);
        $this->assertStringNotContainsString('onload=', $lower);
        $this->assertStringNotContainsString('onclick=', $lower);
        // No external fetches/tracking: the only URI is the XML namespace.
        $withoutNs = str_replace('http://www.w3.org/2000/svg', '', $svg);
        $this->assertStringNotContainsString('http', $withoutNs);
        $this->assertStringContainsString('<svg', $svg);
    }

    public function test_same_payload_produces_stable_bytes(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $first = (string) $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/png'))
            ->getContent();
        $second = (string) $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/png'))
            ->getContent();

        $this->assertSame(sha1($first), sha1($second));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidFormats(): iterable
    {
        yield 'pdf' => ['pdf'];
        yield 'uppercase PNG' => ['PNG'];
        yield 'jpg' => ['jpg'];
        yield 'html' => ['html'];
    }

    #[DataProvider('invalidFormats')]
    public function test_invalid_formats_404(string $format): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/'.$format))
            ->assertNotFound();
    }

    public function test_guest_admin_and_foreign_owner_are_blocked_both_directions(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $admin = User::factory()->platformAdmin()->create(['email' => 'admin@test.invalid']);

        $paths = ['/yonetim/qr-kod', '/yonetim/qr-kod/onizleme', '/yonetim/qr-kod/indir/png', '/yonetim/qr-kod/indir/svg'];

        // Guests first: actingAs is sticky within a test, so no
        // authenticated request may precede these.
        foreach (['acme', 'bcafe'] as $slug) {
            $login = 'http://'.$slug.'.'.config('app.base_domain').'/yonetim/giris';

            foreach ($paths as $path) {
                $this->get($this->tenantHost($slug, $path))->assertRedirect($login);
            }
        }

        // Foreign owners, both directions: A on B's host, B on A's host.
        foreach ($paths as $path) {
            $this->actingAs($madeB['owner'])
                ->get($this->tenantHost('acme', $path))
                ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
            $this->actingAs($madeA['owner'])
                ->get($this->tenantHost('bcafe', $path))
                ->assertRedirect('http://bcafe.'.config('app.base_domain').'/yonetim/giris');
        }

        // Platform admin enters no tenant panel.
        foreach (['acme', 'bcafe'] as $slug) {
            foreach ($paths as $path) {
                $this->actingAs($admin)
                    ->get($this->tenantHost($slug, $path))
                    ->assertRedirect('http://'.$slug.'.'.config('app.base_domain').'/yonetim/giris');
            }
        }
    }

    public function test_replayed_session_cookie_is_rejected_on_foreign_host(): void
    {
        $madeA = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->businessWithPassword('bcafe');
        $this->activateTenant('bcafe');

        $login = $this->postTenant(
            $this->tenantHost('acme', '/yonetim/giris'),
            ['email' => 'owner@acme.test', 'password' => 'dogru-sifre-123'],
        );
        $login->assertRedirect();

        $cookieName = (string) config('session.cookie');
        $cookie = $login->getCookie($cookieName, false);
        $this->assertNotNull($cookie);

        $this->app['auth']->forgetGuards();

        // Real session cookie replayed on the foreign host: rejected.
        $this->withUnencryptedCookie($cookieName, (string) $cookie->getValue())
            ->get($this->tenantHost('bcafe', '/yonetim/qr-kod'))
            ->assertRedirect('http://bcafe.'.config('app.base_domain').'/yonetim/giris');

        $this->assertGuest();
    }

    public function test_unknown_base_hosts_404_and_inactive_hosts_503_including_preview(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        // Unknown tenant host.
        $this->actingAs($made['owner'])
            ->get($this->tenantHost('nope', '/yonetim/qr-kod'))
            ->assertNotFound();

        // Base domain serves no tenant QR routes.
        $this->actingAs($made['owner'])
            ->get($this->baseHost().'/yonetim/qr-kod')
            ->assertNotFound();

        // Inactive tenant is gated 503 everywhere (not 404 like unknown).
        $made['tenant']->update(['is_active' => false]);

        foreach (['/yonetim/qr-kod', '/yonetim/qr-kod/onizleme', '/yonetim/qr-kod/indir/png', '/yonetim/qr-kod/indir/svg'] as $path) {
            $this->actingAs($made['owner'])->get($this->tenantHost('acme', $path))->assertServiceUnavailable();
        }
    }

    public function test_public_menu_stays_guest_reachable(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->get($this->tenantHost('acme', '/'))->assertOk();
    }

    public function test_theme_product_and_page_updates_leave_target_and_bytes_unchanged(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant']);
        $product = $this->makeProduct($made['tenant'], $category);

        $beforeUrl = $this->expectedUrl('acme');
        $pngBefore = (string) $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/png'))
            ->getContent();
        $svgBefore = (string) $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/svg'))
            ->getContent();

        // Real theme update through the existing endpoint.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'bistro',
                'primary_color' => '#792D3F',
                'font_key' => 'theme',
            ])
            ->assertStatus(303);

        // Real product update through the existing endpoint.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/menu/urunler/'.$product->getKey()), [
                'category_id' => $category->getKey(),
                'name' => 'Menemen (Acılı)',
                'price' => '150,00',
            ])
            ->assertStatus(303);

        // Real page creation through the existing endpoint (Phase 06
        // sources untouched): QR target must not move.
        $this->actingAs($made['owner'])
            ->post($this->tenantHost('acme', '/yonetim/sayfalar'), [
                'title' => 'Hakkımızda',
                'slug' => 'hakkimizda',
                'is_published' => true,
                'show_in_navigation' => true,
            ])
            ->assertStatus(303);

        $after = $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('qrCode.public_url', $beforeUrl));

        $html = (string) $after->getContent();
        // Inertia JSON-escapes slashes in the rendered page payload.
        $this->assertStringContainsString(str_replace('/', '\\/', $beforeUrl), $html);

        $pngAfter = (string) $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/png'))
            ->getContent();
        $svgAfter = (string) $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/svg'))
            ->getContent();

        $this->assertSame(sha1($pngBefore), sha1($pngAfter));
        $this->assertSame(sha1($svgBefore), sha1($svgAfter));

        // Slug itself is immutable: the persisted slug never changed.
        $this->assertSame('acme', $made['tenant']->fresh()->slug);
        $this->get($this->tenantHost('acme', '/'))->assertOk()
            ->assertSee('data-variant="bistro"', false)
            ->assertSee('Menemen (Acılı)');
    }
}
