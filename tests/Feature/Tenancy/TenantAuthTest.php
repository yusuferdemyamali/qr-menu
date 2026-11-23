<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\TestCase;

class TenantAuthTest extends TestCase
{
    use MakesTenantRequests;

    /**
     * @return TestResponse<SymfonyResponse>
     */
    private function login(string $slug, string $email, string $password): TestResponse
    {
        return $this->postTenant($this->tenantHost($slug, '/yonetim/giris'),
            ['email' => $email, 'password' => $password],
        );
    }

    public function test_login_page_renders_with_tenant_props(): void
    {
        $this->makeBusiness('acme');

        $response = $this->get($this->tenantHost('acme', '/yonetim/giris'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('auth/login')
            ->where('tenant.slug', 'acme'));
    }

    public function test_owner_can_login_and_reach_dashboard(): void
    {
        $made = $this->businessWithPassword('acme');

        $this->login('acme', 'owner@acme.test', 'dogru-sifre-123')
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim');

        $this->assertAuthenticatedAs($made['owner']);

        $dashboard = $this->get($this->tenantHost('acme', '/yonetim'));
        $dashboard->assertOk();
        $dashboard->assertInertia(fn ($page) => $page
            ->component('dashboard')
            ->where('tenant.slug', 'acme')
            ->where('owner.email', 'owner@acme.test'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->businessWithPassword('acme');

        $this->login('acme', 'owner@acme.test', 'yanlis-sifre-123')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_owner_cannot_login_on_another_tenants_host(): void
    {
        $this->businessWithPassword('acme');
        $this->businessWithPassword('bcafe');

        $this->login('bcafe', 'owner@acme.test', 'dogru-sifre-123')
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        // And the foreign dashboard stays closed.
        $this->actingAs(User::query()->where('email', 'owner@acme.test')->first())
            ->get($this->tenantHost('bcafe', '/yonetim'))
            ->assertRedirect('http://bcafe.'.config('app.base_domain').'/yonetim/giris');
    }

    public function test_platform_admin_cannot_enter_tenant_panel(): void
    {
        $this->makeBusiness('acme');
        $admin = User::factory()->platformAdmin()->create(['email' => 'admin@test.invalid']);

        $this->actingAs($admin)
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');

        $this->login('acme', 'admin@test.invalid', 'password')
            ->assertSessionHasErrors('email');
    }

    public function test_inactive_tenant_denies_login_pages_and_dashboard(): void
    {
        $made = $this->makeBusiness('acme');
        $made['tenant']->update(['is_active' => false]);

        $this->get($this->tenantHost('acme', '/yonetim/giris'))->assertServiceUnavailable();
        $this->get($this->tenantHost('acme', '/yonetim'))->assertServiceUnavailable();
        $this->assertGuest();
    }

    public function test_session_replayed_on_another_host_is_rejected_and_logged_out(): void
    {
        $madeA = $this->businessWithPassword('acme');
        $this->businessWithPassword('bcafe');

        $this->login('acme', 'owner@acme.test', 'dogru-sifre-123')->assertRedirect();

        // The browser would not even send a host-only cookie cross-host, but a
        // manually replayed session must still be rejected server-side.
        $this->actingAs($madeA['owner'])
            ->get($this->tenantHost('bcafe', '/yonetim'))
            ->assertRedirect('http://bcafe.'.config('app.base_domain').'/yonetim/giris');

        $this->assertGuest();
    }

    public function test_already_authenticated_wrong_identity_is_logged_out_on_guest_pages(): void
    {
        $madeA = $this->businessWithPassword('acme');
        $this->businessWithPassword('bcafe');
        $ownerB = User::query()->where('email', 'owner@bcafe.test')->firstOrFail();

        $response = $this->actingAs($ownerB)->get($this->tenantHost('acme', '/yonetim/giris'));

        $response->assertOk();
        $this->assertGuest();
        $this->assertTrue($madeA['owner']->fresh() !== null);
    }

    public function test_logout_ends_session_and_leaves_login(): void
    {
        $this->businessWithPassword('acme');
        $this->login('acme', 'owner@acme.test', 'dogru-sifre-123')->assertRedirect();

        $response = $this->post($this->tenantHost('acme', '/yonetim/cikis'));

        $response->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
        $this->assertGuest();
        $this->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function guestPageResponses(): iterable
    {
        foreach ([
            '/yonetim/giris' => 'auth/login',
            '/yonetim/sifremi-unuttum' => 'auth/forgot-password',
            '/yonetim/sifre-sifirla/replay-token' => 'auth/reset-password',
        ] as $path => $component) {
            foreach ([false, true] as $inertia) {
                yield $component.($inertia ? ' Inertia' : ' HTML') => [$path, $component, $inertia];
            }
        }
    }

    #[DataProvider('guestPageResponses')]
    public function test_foreign_session_replay_exposes_no_owner_on_guest_pages(string $path, string $component, bool $inertia): void
    {
        $madeA = $this->businessWithPassword('acme');
        $this->businessWithPassword('bcafe');
        $url = $this->tenantHost('bcafe', $path);

        // Obtain the current asset version before login so the JSON request
        // exercises page props rather than an asset-version reload response.
        $initial = $this->get($url);
        $initial->assertOk();
        $version = $initial->viewData('page')['version'];

        $login = $this->login('acme', $madeA['owner']->email, 'dogru-sifre-123');
        $login->assertRedirect();
        $cookieName = (string) config('session.cookie');
        $cookie = $login->getCookie($cookieName, false);
        $this->assertNotNull($cookie);

        // Forget the in-process guard cache; authenticate from the manually
        // replayed session cookie, not actingAs or a cached owner instance.
        $this->app['auth']->forgetGuards();
        // The response cookie is already encrypted: send it unchanged. First
        // prove it still authenticates A, so an invalid cookie cannot make
        // the subsequent cross-tenant guest assertions pass accidentally.
        $this->withUnencryptedCookie($cookieName, (string) $cookie->getValue())
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.id', $madeA['owner']->getKey()));

        $this->app['auth']->forgetGuards();
        $headers = $inertia ? ['X-Inertia' => 'true', 'X-Inertia-Version' => $version ?? ''] : [];
        $response = $this->get($url, $headers);

        $response->assertOk();
        if ($inertia) {
            $response->assertHeader('X-Inertia', 'true')
                ->assertJsonPath('component', $component)
                ->assertJsonPath('props.auth.user', null)
                ->assertJsonPath('props.tenant.slug', 'bcafe')
                ->assertJsonMissingPath('props.owner');
        } else {
            $response->assertHeader('Content-Type', 'text/html; charset=UTF-8')
                ->assertInertia(fn ($page) => $page
                    ->component($component)
                    ->where('auth.user', null)
                    ->where('tenant.slug', 'bcafe')
                    ->missing('owner'));
        }

        $response->assertDontSee($madeA['owner']->email, false);
        $response->assertDontSee($madeA['owner']->name, false);
        $this->assertGuest();
        $this->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
    }

    public function test_previous_tenant_user_does_not_survive_next_tenant_request(): void
    {
        $this->businessWithPassword('acme');
        $this->businessWithPassword('bcafe');

        $this->login('acme', 'owner@acme.test', 'dogru-sifre-123')->assertRedirect();

        // No actingAs, no manual cookie handling: whatever ambient process
        // state the login left behind (guard cache, session) must not
        // authenticate a different tenant's host. The mismatch is cleared.
        $this->get($this->tenantHost('bcafe', '/yonetim'))
            ->assertRedirect('http://bcafe.'.config('app.base_domain').'/yonetim/giris');

        $this->assertGuest();
    }

    public function test_tenant_context_is_cleaned_after_requests(): void
    {
        $this->makeBusiness('acme');

        $this->get($this->tenantHost('acme', '/yonetim/giris'))->assertOk();
        $this->assertNull(Tenant::current());

        $this->get($this->baseHost().'/')->assertOk();
        $this->assertNull(Tenant::current());
    }
}
