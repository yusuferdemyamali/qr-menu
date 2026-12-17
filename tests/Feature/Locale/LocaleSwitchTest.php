<?php

namespace Tests\Feature\Locale;

use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * i18n Phase 01: explicit locale switch (locale.update) + resolution.
 *
 * Contract: default 'en'; POST/PUT /locale with in:en,tr persists the
 * host-only menuvilla_locale cookie (1y/Lax) and users.locale for authed
 * users; redirects back on the SAME host only; invalid input is a safe
 * validation failure (never 500); the session is never touched.
 */
class LocaleSwitchTest extends TestCase
{
    use MakesTenantRequests;

    public function test_default_locale_is_en_with_dynamic_html_lang(): void
    {
        $response = $this->get($this->baseHost().'/');

        $response->assertOk();
        $response->assertSee('lang="en"', false);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_guest_can_select_tr_and_it_persists_across_reload(): void
    {
        $switch = $this->from($this->baseHost().'/')
            ->post($this->baseHost().'/locale', ['locale' => 'tr']);

        $switch->assertRedirect($this->baseHost().'/');
        $switch->assertCookie('menuvilla_locale', 'tr');

        $landing = $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->baseHost().'/');

        $landing->assertOk();
        $landing->assertSee('lang="tr"', false);
        $this->assertSame('tr', app()->getLocale());

        // Second reload with the same cookie: still Turkish.
        $again = $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->baseHost().'/');

        $again->assertOk();
        $again->assertSee('lang="tr"', false);
    }

    public function test_locale_can_switch_back_to_en(): void
    {
        $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->baseHost().'/')
            ->assertSee('lang="tr"', false);

        $switch = $this->from($this->baseHost().'/')
            ->withCookie('menuvilla_locale', 'tr')
            ->post($this->baseHost().'/locale', ['locale' => 'en']);

        $switch->assertRedirect($this->baseHost().'/');
        $switch->assertCookie('menuvilla_locale', 'en');

        $this->withCookie('menuvilla_locale', 'en')
            ->get($this->baseHost().'/')
            ->assertSee('lang="en"', false);
    }

    public function test_put_verb_also_switches_locale(): void
    {
        $switch = $this->from($this->baseHost().'/')
            ->put($this->baseHost().'/locale', ['locale' => 'tr']);

        $switch->assertRedirect($this->baseHost().'/');
        $switch->assertCookie('menuvilla_locale', 'tr');
    }

    public function test_invalid_locale_is_a_safe_validation_failure(): void
    {
        $response = $this->from($this->baseHost().'/')
            ->post($this->baseHost().'/locale', ['locale' => 'xx']);

        $response->assertRedirect($this->baseHost().'/');
        $response->assertSessionHasErrors('locale');
        $response->assertCookieMissing('menuvilla_locale');
        $this->assertSame('en', app()->getLocale());
    }

    public function test_switch_on_tenant_host_redirects_back_on_the_same_host(): void
    {
        $this->makeBusiness('acme');

        $switch = $this->from($this->tenantHost('acme', '/'))
            ->post($this->tenantHost('acme', '/locale'), ['locale' => 'tr']);

        $switch->assertRedirect($this->tenantHost('acme', '/'));

        $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertSee('lang="tr"', false);
    }

    public function test_switch_never_redirects_across_tenants(): void
    {
        $this->makeBusiness('acme');
        $this->makeBusiness('evil');

        $switch = $this->from($this->tenantHost('evil', '/'))
            ->post($this->tenantHost('acme', '/locale'), ['locale' => 'tr']);

        $location = (string) $switch->headers->get('Location');
        $parts = parse_url($location);

        // Same host as the request that switched — never the evil host.
        $this->assertSame('acme.'.config('app.base_domain'), $parts['host'] ?? null);
        $this->assertNotSame('evil.'.config('app.base_domain'), $parts['host'] ?? null);
    }

    public function test_foreign_host_session_cannot_persist_users_locale(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->makeBusiness('baska');

        $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ])->assertRedirect($this->tenantHost('acme', '/yonetim'));

        $before = $made['owner']->fresh()->getAttribute('locale');

        // Replayed authenticated session on ANOTHER tenant's host: the
        // locale cookie may switch, the user's stored locale must not.
        $this->post($this->tenantHost('baska', '/locale'), ['locale' => 'tr'])
            ->assertRedirect($this->tenantHost('baska', '/'));

        $this->assertSame($before, $made['owner']->fresh()->getAttribute('locale'));
    }

    public function test_authenticated_switch_persists_users_locale_and_keeps_session(): void
    {
        $made = $this->businessWithPassword('acme');

        $login = $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ]);

        $login->assertRedirect($this->tenantHost('acme', '/yonetim'));

        $switch = $this->from($this->tenantHost('acme', '/yonetim'))
            ->post($this->tenantHost('acme', '/locale'), ['locale' => 'tr']);

        $switch->assertRedirect($this->tenantHost('acme', '/yonetim'));
        $switch->assertCookie('menuvilla_locale', 'tr');

        $this->assertSame('tr', $made['owner']->fresh()->getAttribute('locale'));

        // Session survives: still the owner dashboard, not the login page.
        $this->get($this->tenantHost('acme', '/yonetim'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('locale', 'tr'));
    }
}
