<?php

declare(strict_types=1);

namespace Tests\Feature\PlatformAdmin;

use App\Models\User;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use MakesTenantRequests;

    private function adminLoginUrl(): string
    {
        return $this->baseHost().'/admin/giris';
    }

    private function adminListUrl(): string
    {
        return $this->baseHost().'/admin';
    }

    private function adminLogoutUrl(): string
    {
        return $this->baseHost().'/admin/cikis';
    }

    /**
     * @return array{admin: User, password: string}
     */
    private function makeAdmin(string $email = 'admin@test.invalid'): array
    {
        $admin = User::factory()->platformAdmin()->create(['email' => $email]);
        $admin->update(['password' => 'yonetici-sifre-123']);

        return ['admin' => $admin->fresh(), 'password' => 'yonetici-sifre-123'];
    }

    public function test_admin_login_page_renders_locked_component_without_business_data(): void
    {
        $this->makeBusiness('acme');

        $this->get($this->adminLoginUrl())
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/login')
                ->where('status', null))
            ->assertDontSee('owner@acme.test', false);
    }

    public function test_admin_can_login_with_normalized_email_and_markers_are_clean(): void
    {
        $made = $this->makeAdmin();

        $this->post($this->adminLoginUrl(), [
            'email' => '  ADMIN@test.invalid  ',
            'password' => 'yonetici-sifre-123',
        ])->assertRedirect($this->adminListUrl());

        $this->assertAuthenticatedAs($made['admin']);
        $this->assertFalse(session()->has('tenant_id'));
        $this->assertFalse(session()->has('tenant_host'));
    }

    public function test_admin_login_rejects_wrong_password_generically(): void
    {
        $this->makeAdmin();

        $this->post($this->adminLoginUrl(), [
            'email' => 'admin@test.invalid',
            'password' => 'yanlis-sifre-123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_admin_password_with_edge_spaces_is_used_exactly(): void
    {
        $exact = '  guclu-sifre-1234  ';
        $admin = User::factory()->platformAdmin()->create(['email' => 'space-admin@test.invalid']);
        $admin->update(['password' => $exact]);

        $this->post($this->adminLoginUrl(), [
            'email' => 'space-admin@test.invalid',
            'password' => $exact,
        ])->assertRedirect($this->adminListUrl());
        $this->assertAuthenticatedAs($admin->fresh());

        $this->post($this->adminLogoutUrl())->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();

        $this->post($this->adminLoginUrl(), [
            'email' => 'space-admin@test.invalid',
            'password' => trim($exact),
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cross_role_login_is_rejected(): void
    {
        $this->businessWithPassword('acme');
        $made = $this->makeAdmin('root-admin@test.invalid');

        $this->post($this->adminLoginUrl(), [
            'email' => 'owner@acme.test',
            'password' => 'dogru-sifre-123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->postTenant(
            $this->tenantHost('acme', '/yonetim/giris'),
            ['email' => $made['admin']->email, 'password' => $made['password']]
        )->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_login_throttle_allows_five_then_blocks_sixth_and_array_email_does_not_500(): void
    {
        $this->makeAdmin('limit-admin@test.invalid');

        $this->post($this->adminLoginUrl(), ['email' => ['not-a-string'], 'password' => 'x'])
            ->assertStatus(302);
        $this->assertGuest();

        for ($i = 0; $i < 5; $i++) {
            $this->post($this->adminLoginUrl(), [
                'email' => 'limit-admin@test.invalid',
                'password' => 'yanlis-sifre-123',
            ])->assertSessionHasErrors('email');
        }

        $this->post($this->adminLoginUrl(), [
            'email' => 'limit-admin@test.invalid',
            'password' => 'yanlis-sifre-123',
        ])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_no_public_admin_registration_on_root_admin_paths(): void
    {
        foreach (['/admin/kayit', '/admin/register'] as $path) {
            $this->get($this->baseHost().$path)->assertNotFound();
            $this->post($this->baseHost().$path, [])->assertNotFound();
        }

        $this->assertSame(0, User::query()->where('role', User::ROLE_PLATFORM_ADMIN)->count());
    }

    public function test_root_registration_forged_role_never_creates_admin(): void
    {
        $response = $this->post($this->baseHost().'/kayit', [
            'business_name' => 'Sızma Kafe',
            'slug' => 'sizma-kafe',
            'name' => 'Sızma',
            'email' => 'sizma@test.invalid',
            'password' => 'guclu-sifre-1234',
            'password_confirmation' => 'guclu-sifre-1234',
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
            'is_active' => false,
        ]);

        if ($response->status() === 302) {
            $response->assertSessionHasNoErrors();
        } else {
            $response->assertStatus(422);
        }

        $this->assertSame(0, User::query()->where('role', User::ROLE_PLATFORM_ADMIN)->count());

        $owner = User::query()->where('email', 'sizma@test.invalid')->first();
        $this->assertNotNull($owner);
        $this->assertSame(User::ROLE_TENANT_OWNER, $owner->role);
        $this->assertNotNull($owner->tenant_id);
    }

    public function test_guest_cannot_open_protected_admin_routes(): void
    {
        $made = $this->makeBusiness('acme');
        $id = $made['tenant']->getKey();

        $this->get($this->adminListUrl())->assertRedirect($this->adminLoginUrl());
        $this->get($this->baseHost().'/admin/isletmeler/'.$id)->assertRedirect($this->adminLoginUrl());
        $this->patch($this->baseHost().'/admin/isletmeler/'.$id.'/durum', ['is_active' => false])
            ->assertRedirect($this->adminLoginUrl());
        $this->post($this->adminLogoutUrl())->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();
    }

    public function test_admin_logout_ends_session_and_closes_list(): void
    {
        $made = $this->makeAdmin();
        $this->actingAs($made['admin']);

        $this->post($this->adminLogoutUrl())->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();
        $this->get($this->adminListUrl())->assertRedirect($this->adminLoginUrl());
    }

    public function test_owner_session_replayed_on_root_is_destroyed_and_admin_survives(): void
    {
        $madeOwner = $this->businessWithPassword('acme');
        $madeAdmin = $this->makeAdmin('guard-admin@test.invalid');

        $ownerLogin = $this->postTenant(
            $this->tenantHost('acme', '/yonetim/giris'),
            ['email' => $madeOwner['owner']->email, 'password' => 'dogru-sifre-123'],
        );
        $ownerLogin->assertRedirect();

        $cookieName = (string) config('session.cookie');
        $ownerCookie = $ownerLogin->getCookie($cookieName, false);
        $this->assertNotNull($ownerCookie);

        $this->app['auth']->forgetGuards();
        $this->withUnencryptedCookie($cookieName, (string) $ownerCookie->getValue())
            ->get($this->adminListUrl())
            ->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();

        // A valid admin session on root is preserved with markers cleaned.
        $this->actingAs($madeAdmin['admin']);
        session()->put('tenant_id', 999);
        session()->put('tenant_host', 'acme.'.config('app.base_domain'));

        $this->get($this->adminListUrl())->assertOk();
        $this->assertAuthenticatedAs($madeAdmin['admin']);
        $this->assertFalse(session()->has('tenant_id'));
        $this->assertFalse(session()->has('tenant_host'));
    }
}
