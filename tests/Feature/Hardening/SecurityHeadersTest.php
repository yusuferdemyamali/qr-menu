<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * SEC-001: security response headers (SecurityHeaders middleware).
 *
 * Management/auth surfaces deny framing entirely; the owner theme
 * preview stays frameable same-origin only (the panel embeds it);
 * public pages are same-origin frameable. HSTS appears only on
 * production HTTPS responses — never on plain HTTP test traffic.
 */
class SecurityHeadersTest extends TestCase
{
    use MakesTenantRequests;

    public function test_landing_page_carries_baseline_headers_without_hsts_over_http(): void
    {
        $response = $this->get($this->baseHost().'/');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeaderMissing('Strict-Transport-Security');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        // Public Blade pages ship no inline script.
        $this->assertStringContainsString("script-src 'self';", $csp);
    }

    public function test_tenant_public_menu_carries_same_origin_frame_policy(): void
    {
        $this->makeBusiness('acme');

        $response = $this->get($this->tenantHost('acme', '/'));

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString(
            "frame-ancestors 'self'",
            (string) $response->headers->get('Content-Security-Policy')
        );
    }

    public function test_tenant_login_page_denies_framing(): void
    {
        $this->makeBusiness('acme');

        $response = $this->get($this->tenantHost('acme', '/yonetim/giris'));

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            (string) $response->headers->get('Content-Security-Policy')
        );
        // The Inertia shell carries one inline appearance script.
        $this->assertStringContainsString(
            "script-src 'self' 'unsafe-inline'",
            (string) $response->headers->get('Content-Security-Policy')
        );
    }

    public function test_platform_admin_login_page_denies_framing(): void
    {
        $response = $this->get($this->baseHost().'/admin/giris');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            (string) $response->headers->get('Content-Security-Policy')
        );
    }

    public function test_controller_set_csp_on_qr_download_is_preserved(): void
    {
        $made = $this->businessWithPassword('acme');

        $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ])->assertRedirect($this->tenantHost('acme', '/yonetim'));

        $response = $this->get($this->tenantHost('acme', '/yonetim/qr-kod/indir/svg'));

        $response->assertOk();
        // The controller's own restrictive CSP wins; baseline headers join it.
        $response->assertHeader('Content-Security-Policy', "default-src 'none'");
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_route_binding_404_keeps_the_same_headers_as_a_controller_404(): void
    {
        $this->makeBusiness('acme');

        // Missing/foreign id: SubstituteBindings aborts before the controller.
        $this->get($this->tenantHost('acme', '/medya/urun/999999'))
            ->assertNotFound()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_hsts_is_emitted_only_for_production_https_requests(): void
    {
        $middleware = new SecurityHeaders;
        $next = fn (): SymfonyResponse => new SymfonyResponse('ok');

        $secure = $middleware->handle(
            Request::create('https://qrmenu.localhost/', 'GET'),
            $next,
        );
        $this->assertNull($secure->headers->get('Strict-Transport-Security'));

        $app = app();
        $original = $app->environment();

        try {
            // The application environment is the container 'env' binding.
            $app->instance('env', 'production');

            $production = $middleware->handle(
                Request::create('https://qrmenu.localhost/', 'GET'),
                $next,
            );

            $this->assertSame(
                'max-age=31536000',
                $production->headers->get('Strict-Transport-Security'),
            );
        } finally {
            $app->instance('env', $original);
        }
    }

    public function test_theme_preview_remains_frameable_by_the_owner_panel_only(): void
    {
        $made = $this->businessWithPassword('acme');

        $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ])->assertRedirect($this->tenantHost('acme', '/yonetim'));

        $response = $this->get($this->tenantHost('acme', '/yonetim/gorunum/onizleme'));

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString(
            "frame-ancestors 'self'",
            (string) $response->headers->get('Content-Security-Policy')
        );
    }
}
