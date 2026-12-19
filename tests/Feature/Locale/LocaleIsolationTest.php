<?php

namespace Tests\Feature\Locale;

use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * i18n Phase 01: tenant isolation of locale state + untouched QR/public.
 *
 * Tenant A's locale (user row or cookie presented on A's host) never
 * affects tenant B. Public menu/QR behavior is unchanged apart from the
 * dynamic <html lang> attribute.
 */
class LocaleIsolationTest extends TestCase
{
    use MakesTenantRequests;

    public function test_tenant_a_user_locale_does_not_affect_tenant_b(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $madeA['owner']->forceFill(['locale' => 'tr'])->save();

        // Owner B (unset locale) on B's host resolves English...
        $this->actingAs($madeB['owner'])
            ->get($this->tenantHost('bcafe', '/yonetim'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('locale', 'en'));

        // ...while owner A on A's host resolves Turkish.
        $this->actingAs($madeA['owner'])
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('locale', 'tr'));
    }

    public function test_guest_cookie_on_one_host_does_not_change_default_on_another(): void
    {
        $this->makeBusiness('acme');
        $this->makeBusiness('bcafe');

        // No cookie presented on B's host: default English. (Runs first:
        // withCookie defaults persist on the client for later calls.)
        $this->get($this->tenantHost('bcafe', '/'))
            ->assertOk()
            ->assertSee('lang="en"', false);

        $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertSee('lang="tr"', false);
    }

    public function test_qr_and_public_tenant_subdomains_still_work(): void
    {
        $made = $this->makeBusiness('acme');

        // Public menu root: unchanged behavior + dynamic lang.
        $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertSee('lang="tr"', false);

        // QR management stays behind owner auth and keeps working.
        $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/qr-kod'))
            ->assertOk();
    }

    public function test_unknown_host_still_404s_without_session_impact(): void
    {
        $response = $this->get('http://no-such-tenant.'.config('app.base_domain').'/');

        $response->assertNotFound();

        // Cookie locale still applies to the pre-middleware 404 page.
        $this->withCookie('menuvilla_locale', 'tr')
            ->get('http://no-such-tenant.'.config('app.base_domain').'/')
            ->assertNotFound()
            ->assertSee('lang="tr"', false);
    }
}
