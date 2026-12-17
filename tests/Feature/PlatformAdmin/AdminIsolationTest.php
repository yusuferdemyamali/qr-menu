<?php

declare(strict_types=1);

namespace Tests\Feature\PlatformAdmin;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/* Phase 08 admin isolation lane (TEST-ONLY).
 * Fixed backend contract under test:
 * - Root GET/POST /admin/giris (platform-admin login; no public registration).
 * - GET /admin renders admin/businesses/index (list: name, slug, created_at, status).
 * - GET /admin/isletmeler/{id} renders admin/businesses/show (detail + public URL).
 * - PATCH /admin/isletmeler/{id}/durum with explicit boolean is_active only -> 303 detail.
 * - POST /admin/cikis ends the admin session.
 * Role contract: platform_admin requires tenant_id null; tenant_owner requires
 * a tenant. The root guard preserves valid admins but destroys replayed owner
 * sessions; the tenant owner middleware still rejects admins on tenant hosts. */
class AdminIsolationTest extends TestCase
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

    private function adminDetailUrl(int|string $id): string
    {
        return $this->baseHost().'/admin/isletmeler/'.$id;
    }

    private function adminStatusUrl(int|string $id): string
    {
        return $this->baseHost().'/admin/isletmeler/'.$id.'/durum';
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

    public function test_admin_can_login_and_open_list_and_detail(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');
        $made = $this->makeAdmin();

        // Guest login page renders without leaking business data.
        $this->get($this->adminLoginUrl())
            ->assertOk()
            ->assertDontSee('owner@acme.test', false)
            ->assertDontSee($madeA['tenant']->name, false);

        // Real credential login through the root admin form.
        $this->post($this->adminLoginUrl(), [
            'email' => $made['admin']->email,
            'password' => $made['password'],
        ])->assertRedirect($this->adminListUrl());

        $this->assertAuthenticatedAs($made['admin']);

        // List renders the locked index contract with both businesses.
        $list = $this->get($this->adminListUrl())->assertOk();
        $list->assertInertia(fn ($page) => $page
            ->component('admin/businesses/index')
            ->where('businesses.0.slug', 'acme')
            ->where('businesses.1.slug', 'bcafe'));
        $list->assertSee('acme', false);
        $list->assertSee('bcafe', false);

        // Detail renders the locked show contract for a known numeric ID.
        $detail = $this->get($this->adminDetailUrl($madeA['tenant']->getKey()))->assertOk();
        $detail->assertInertia(fn ($page) => $page
            ->component('admin/businesses/show')
            ->where('business.slug', 'acme'));
        $detail->assertSee('acme', false);

        // Logout ends the admin session; the list is closed again.
        $this->post($this->adminLogoutUrl())->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();
        $this->get($this->adminListUrl())->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();

        $this->assertTrue($madeB['tenant']->fresh()->exists());
    }

    public function test_cross_role_login_is_rejected_both_directions(): void
    {
        $this->businessWithPassword('acme');
        $made = $this->makeAdmin('root-admin@test.invalid');

        // Tenant owner cannot authenticate through the root admin login.
        $this->post($this->adminLoginUrl(), [
            'email' => 'owner@acme.test',
            'password' => 'dogru-sifre-123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Platform admin cannot authenticate through the tenant owner login.
        $this->postTenant(
            $this->tenantHost('acme', '/yonetim/giris'),
            ['email' => $made['admin']->email, 'password' => $made['password']]
        )->assertSessionHasErrors('email');
        $this->assertGuest();

        // Neither side logged anyone in: both login pages stay guest-only.
        $this->get($this->adminListUrl())->assertRedirect($this->adminLoginUrl());
        $this->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
    }

    public function test_guest_and_owner_cannot_open_admin_routes_even_with_known_id(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->businessWithPassword('bcafe');
        $knownId = $madeA['tenant']->getKey();

        // Guests first: actingAs is sticky, so no authenticated request may
        // precede these assertions.
        $this->get($this->adminListUrl())->assertRedirect($this->adminLoginUrl());
        $this->get($this->adminDetailUrl($knownId))->assertRedirect($this->adminLoginUrl());
        $this->patch($this->adminStatusUrl($knownId), ['is_active' => false])
            ->assertRedirect($this->adminLoginUrl());
        $this->post($this->adminLogoutUrl())->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();

        // Tenant owner, both a plain session and a host-bound owner session:
        // every admin route bounces to the admin login with no business data.
        foreach ([$madeA['owner'], $madeB['owner']] as $owner) {
            $list = $this->actingAs($owner)->get($this->adminListUrl());
            $list->assertRedirect($this->adminLoginUrl());
            $list->assertDontSee('acme', false);
            $list->assertDontSee($madeA['tenant']->name, false);

            $detail = $this->actingAs($owner)->get($this->adminDetailUrl($knownId));
            $detail->assertRedirect($this->adminLoginUrl());
            $detail->assertDontSee('acme', false);
            $detail->assertDontSee($madeA['tenant']->name, false);

            $this->actingAs($owner)->patch($this->adminStatusUrl($knownId), ['is_active' => false])
                ->assertRedirect($this->adminLoginUrl());

            $this->actingAs($owner)->post($this->adminLogoutUrl())
                ->assertRedirect($this->adminLoginUrl());
        }

        // The rejected status writes changed nothing.
        $this->assertTrue($madeA['tenant']->fresh()->is_active);
        $this->assertGuest();
        Auth::guard('web')->logout();
    }

    public function test_replayed_sessions_are_destroyed_across_root_and_tenant_hosts(): void
    {
        $madeA = $this->businessWithPassword('acme');
        $made = $this->makeAdmin();

        // Real admin login cookie.
        $adminLogin = $this->post($this->adminLoginUrl(), [
            'email' => $made['admin']->email,
            'password' => $made['password'],
        ]);
        $adminLogin->assertRedirect($this->adminListUrl());

        $cookieName = (string) config('session.cookie');
        $adminCookie = $adminLogin->getCookie($cookieName, false);
        $this->assertNotNull($adminCookie, 'Admin login must issue a session cookie.');

        $this->app['auth']->forgetGuards();

        // Admin cookie replayed on a tenant owner route: rejected before any
        // content, session destroyed.
        $this->withUnencryptedCookie($cookieName, (string) $adminCookie->getValue())
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
        $this->assertGuest();

        // Real owner login cookie.
        $ownerLogin = $this->postTenant(
            $this->tenantHost('acme', '/yonetim/giris'),
            ['email' => $madeA['owner']->email, 'password' => 'dogru-sifre-123'],
        );
        $ownerLogin->assertRedirect();

        $ownerCookie = $ownerLogin->getCookie($cookieName, false);
        $this->assertNotNull($ownerCookie, 'Owner login must issue a session cookie.');

        $this->app['auth']->forgetGuards();

        // Owner cookie replayed on root admin routes: destroyed, no admin
        // access, no business data in the redirect target.
        $replayed = $this->withUnencryptedCookie($cookieName, (string) $ownerCookie->getValue())
            ->get($this->adminListUrl());
        $replayed->assertRedirect($this->adminLoginUrl());
        $replayed->assertDontSee('acme', false);
        $this->assertGuest();

        $this->app['auth']->forgetGuards();
        $this->withUnencryptedCookie($cookieName, (string) $ownerCookie->getValue())
            ->get($this->adminDetailUrl($madeA['tenant']->getKey()))
            ->assertRedirect($this->adminLoginUrl());
        $this->assertGuest();
    }

    public function test_admin_cannot_read_or_write_tenant_owner_routes(): void
    {
        $made = $this->businessWithPassword('acme');
        $admin = $this->makeAdmin()['admin'];
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        $before = $made['tenant']->fresh()->getAttributes();

        // Read surface: every owner management screen bounces an admin.
        foreach ([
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
            $this->actingAs($admin)->get($this->tenantHost('acme', $path))->assertRedirect($login);
        }
        $this->assertGuest();

        // Write surface: settings, menu, pages, appearance and QR writes all
        // bounce without mutating the tenant.
        $this->actingAs($admin)
            ->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), ['name' => 'Admin Yazısı'])
            ->assertRedirect($login);
        $this->actingAs($admin)
            ->post($this->tenantHost('acme', '/yonetim/menu/kategoriler'), ['name' => 'Admin Kat', 'sort_order' => 0])
            ->assertRedirect($login);
        $this->actingAs($admin)
            ->post($this->tenantHost('acme', '/yonetim/sayfalar'), ['title' => 'Admin Sayfa', 'slug' => 'admin-sayfa'])
            ->assertRedirect($login);
        $this->actingAs($admin)
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'premium',
                'primary_color' => '#1D4ED8',
                'font_key' => 'serif',
            ])->assertRedirect($login);

        $after = $made['tenant']->fresh()->getAttributes();
        $this->assertSame($before['name'], $after['name']);
        $this->assertSame($before['theme_key'], $after['theme_key']);
        $this->assertSame(0, Tenant::query()->where('slug', 'acme')->firstOrFail()
            ->categories()->count());
        $this->assertSame(0, Tenant::query()->where('slug', 'acme')->firstOrFail()
            ->pages()->count());
    }

    public function test_forged_role_or_tenant_mutation_cannot_change_content(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->loginOwner('acme', 'owner@acme.test', 'dogru-sifre-123');

        // Owner tries to escalate or retarget through the settings form.
        $this->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), [
            'name' => 'Kafe',
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => 999,
            'slug' => 'calinmis',
            'is_active' => false,
        ])->assertSessionHasErrors(['role', 'tenant_id', 'slug', 'is_active']);

        $fresh = $made['tenant']->fresh();
        $this->assertSame('acme', $fresh->slug);
        $this->assertSame(User::ROLE_TENANT_OWNER, $made['owner']->fresh()->role);
        $this->assertSame($made['tenant']->getKey(), $made['owner']->fresh()->tenant_id);
        $this->assertTrue($fresh->is_active);

        // Admin status endpoint accepts ONLY an explicit boolean is_active.
        // End the owner session first (SEC-003): AuthenticateSession now
        // revokes a session whose stored password hash belongs to a
        // different identity, so switching actingAs() mid-session would
        // be logged out — a real browser cannot switch identities
        // without logging out either.
        $this->post($this->tenantHost('acme', '/yonetim/cikis'));

        $admin = $this->makeAdmin('status-admin@test.invalid')['admin'];
        $id = $made['tenant']->getKey();

        $this->actingAs($admin)->patch($this->adminStatusUrl($id), [
            'is_active' => false,
            'name' => 'Hacked',
            'slug' => 'hacked',
            'role' => User::ROLE_TENANT_OWNER,
            'tenant_id' => 999,
        ])->assertStatus(422);

        $this->actingAs($admin)->patch($this->adminStatusUrl($id), ['is_active' => 'evet'])
            ->assertStatus(422);
        $this->actingAs($admin)->patch($this->adminStatusUrl($id), [])
            ->assertStatus(422);

        $untouched = $made['tenant']->fresh();
        $this->assertSame('acme', $untouched->slug);
        $this->assertTrue($untouched->is_active);
        $this->assertNotSame('Hacked', $untouched->name);
    }

    public function test_admin_status_toggle_needs_boolean_and_redirects_to_detail(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');
        $admin = $this->makeAdmin()['admin'];
        $idA = $madeA['tenant']->getKey();

        // Invalid IDs never touch the gate: non-numeric 404s, unknown numeric 404s.
        $this->actingAs($admin)->get($this->adminDetailUrl('abc'))->assertNotFound();
        $this->actingAs($admin)->get($this->adminDetailUrl(999999))->assertNotFound();
        $this->actingAs($admin)->patch($this->adminStatusUrl(999999), ['is_active' => false])->assertNotFound();

        // Explicit boolean false deactivates with a 303 back to the detail page.
        $this->actingAs($admin)->patch($this->adminStatusUrl($idA), ['is_active' => false])
            ->assertStatus(303)
            ->assertRedirect($this->adminDetailUrl($idA));

        $this->assertFalse($madeA['tenant']->fresh()->is_active);
        $this->assertTrue($madeB['tenant']->fresh()->is_active);

        $this->actingAs($admin)->get($this->adminDetailUrl($idA))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/businesses/show')
                ->where('business.slug', 'acme')
                ->where('business.is_active', false));

        // And back to active the same way.
        $this->actingAs($admin)->patch($this->adminStatusUrl($idA), ['is_active' => true])
            ->assertStatus(303)
            ->assertRedirect($this->adminDetailUrl($idA));

        $this->assertTrue($madeA['tenant']->fresh()->is_active);
        $this->assertTrue($madeB['tenant']->fresh()->is_active);
    }

    private function loginOwner(string $slug, string $email, string $password): void
    {
        $this->postTenant($this->tenantHost($slug, '/yonetim/giris'), [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect();
    }
}
