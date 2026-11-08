<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use MakesTenantRequests;

    /**
     * @return array<string, mixed>
     */
    private function validPayload(string $slug = 'acme', string $email = 'owner@acme.test'): array
    {
        return [
            'business_name' => 'Acme Cafe',
            'slug' => $slug,
            'name' => 'Ayşe Yılmaz',
            'email' => $email,
            'password' => 'gizli-sifre-123',
            'password_confirmation' => 'gizli-sifre-123',
        ];
    }

    public function test_registration_page_renders_with_base_domain_prop(): void
    {
        $response = $this->get($this->baseHost().'/kayit');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('auth/register')
            ->where('baseDomain', config('app.base_domain')));
    }

    public function test_successful_registration_creates_active_tenant_and_single_owner(): void
    {
        $response = $this->postTenant(
            $this->baseHost().'/kayit',
            $this->validPayload(),
        );

        $response->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');

        $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();

        $this->assertTrue($tenant->is_active);
        $this->assertSame('minimal', $tenant->theme_key);
        $this->assertSame([], $tenant->theme_settings);
        $this->assertSame('Acme Cafe', $tenant->name);

        $owner = $tenant->owner;
        $this->assertNotNull($owner);
        $this->assertSame('owner@acme.test', $owner->email);
        $this->assertSame(User::ROLE_TENANT_OWNER, $owner->role);
        $this->assertSame(1, User::query()->where('tenant_id', $tenant->getKey())->count());

        // No session is created on the root domain: owner must log in on the tenant host.
        $this->assertGuest();
    }

    public function test_duplicate_slug_is_rejected_without_orphan_records(): void
    {
        $this->makeBusiness('acme', 'first@acme.test');

        $response = $this->postTenant(
            $this->baseHost().'/kayit',
            $this->validPayload('acme', 'second@acme.test'),
        );

        $response->assertSessionHasErrors('slug');
        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame(1, User::query()->count());
    }

    public function test_duplicate_email_is_rejected_and_second_tenant_is_rolled_back(): void
    {
        $this->makeBusiness('acme', 'owner@shared.test');

        $response = $this->postTenant(
            $this->baseHost().'/kayit',
            $this->validPayload('other-shop', 'OWNER@shared.test'),
        );

        $response->assertSessionHasErrors('email');
        $this->assertSame(1, Tenant::query()->count());
        $this->assertNull(Tenant::query()->where('slug', 'other-shop')->first());
        $this->assertSame(1, User::query()->count());
    }

    public function test_reserved_slug_is_rejected(): void
    {
        foreach (['admin', 'yonetim', 'login', 'register'] as $slug) {
            $response = $this->postTenant(
                $this->baseHost().'/kayit',
                $this->validPayload($slug, "owner-{$slug}@test.invalid"),
            );

            $response->assertSessionHasErrors('slug');
        }

        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_malformed_slugs_are_rejected(): void
    {
        foreach (['-ab', 'ab-', 'ab', str_repeat('a', 41), 'AC ME', 'kaf\u{00e9}'] as $slug) {
            $response = $this->postTenant(
                $this->baseHost().'/kayit',
                $this->validPayload($slug, 'owner-'.md5($slug).'@test.invalid'),
            );

            $response->assertSessionHasErrors('slug');
        }

        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_forged_tenant_fields_are_ignored_not_applied(): void
    {
        $other = $this->makeBusiness('other', 'other@test.invalid');

        $payload = $this->validPayload('forged', 'forged@test.invalid') + [
            'tenant_id' => $other['tenant']->getKey(),
            'role' => User::ROLE_PLATFORM_ADMIN,
            'theme_key' => 'premium',
            'is_active' => false,
        ];

        $response = $this->postTenant($this->baseHost().'/kayit', $payload);

        $response->assertRedirect('http://forged.'.config('app.base_domain').'/yonetim/giris');

        $tenant = Tenant::query()->where('slug', 'forged')->firstOrFail();
        $this->assertSame('minimal', $tenant->theme_key);
        $this->assertTrue($tenant->is_active);
        $this->assertSame(User::ROLE_TENANT_OWNER, $tenant->owner->role);
        $this->assertSame($tenant->getKey(), $tenant->owner->tenant_id);
    }

    public function test_registration_is_not_available_on_tenant_hosts(): void
    {
        $this->makeBusiness('acme');

        $this->post($this->tenantHost('acme', '/kayit'), $this->validPayload('x', 'x@test.invalid'))
            ->assertNotFound();
    }
}
