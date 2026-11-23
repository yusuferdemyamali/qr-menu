<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Tenancy\Http\Middleware\ResolveTenantHost;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class RootSessionIsolationTest extends TestCase
{
    use MakesTenantRequests;

    public function test_tenant_session_replayed_to_root_exposes_no_owner_and_dies(): void
    {
        $this->businessWithPassword('acme');

        $login = $this->postTenant(
            $this->tenantHost('acme', '/yonetim/giris'),
            ['email' => 'owner@acme.test', 'password' => 'dogru-sifre-123'],
        );
        $login->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim');

        $cookieName = (string) config('session.cookie');
        $cookie = $login->getCookie($cookieName, false);
        $this->assertNotNull($cookie, 'Login must issue a session cookie to replay.');

        // Manual replay of the tenant session cookie onto BASE_DOMAIN.
        $root = $this->withCookie($cookieName, (string) $cookie->getValue())->get($this->baseHost().'/');

        $root->assertOk();
        $root->assertInertia(fn ($page) => $page
            ->component('welcome')
            ->where('auth.user', null));
        $this->assertGuest();

        // The replayed session was destroyed server-side: even the tenant
        // host no longer accepts it.
        $this->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
    }

    public function test_session_cookie_is_host_only_despite_unsafe_domain_config(): void
    {
        // Simulate an operator trying an unsafe parent-domain cookie scope:
        // code must force session.domain back to null on every request.
        config(['session.domain' => '.'.config('app.base_domain')]);

        $this->businessWithPassword('acme');

        $login = $this->postTenant(
            $this->tenantHost('acme', '/yonetim/giris'),
            ['email' => 'owner@acme.test', 'password' => 'dogru-sifre-123'],
        );
        $login->assertRedirect();

        $cookie = $login->getCookie((string) config('session.cookie'), false);
        $this->assertNotNull($cookie, 'Login must issue a session cookie.');
        $this->assertEmpty(
            $cookie->getDomain(),
            'Session cookie must be host-only (no Domain attribute); got ['.$cookie->getDomain().'].'
        );

        foreach ($login->headers->all('Set-Cookie') as $header) {
            $this->assertStringNotContainsStringIgnoringCase(
                'domain=',
                (string) $header,
                'No Set-Cookie header may carry a Domain attribute.'
            );
        }
    }

    public function test_tenant_context_is_clean_after_unknown_and_inactive_hosts(): void
    {
        $made = $this->makeBusiness('acme');

        $this->get('http://unknown.'.config('app.base_domain').'/yonetim/giris')->assertNotFound();
        $this->assertNull(Tenant::current());

        $made['tenant']->update(['is_active' => false]);

        $this->get($this->tenantHost('acme', '/yonetim/giris'))->assertServiceUnavailable();
        $this->assertNull(Tenant::current());

        // The process is still usable for a healthy tenant afterwards.
        $this->makeBusiness('bcafe');
        $this->get($this->tenantHost('bcafe', '/yonetim/giris'))->assertOk();
        $this->assertNull(Tenant::current());
    }

    public function test_middleware_clears_context_when_downstream_throws(): void
    {
        $this->makeBusiness('acme');

        $middleware = new ResolveTenantHost;
        $request = Request::create($this->tenantHost('acme', '/yonetim/giris'), 'GET');

        try {
            $middleware->handle($request, function (): void {
                $this->assertNotNull(Tenant::current(), 'Tenant must be current inside the request.');

                throw new RuntimeException('boom');
            });
            $this->fail('Downstream exception must propagate.');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertNull(Tenant::current(), 'Stale tenant must never survive an errored request.');
    }
}
