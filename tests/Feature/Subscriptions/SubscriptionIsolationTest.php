<?php

namespace Tests\Feature\Subscriptions;

use App\Models\User;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Laravelcm\Subscriptions\Models\Subscription;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Cross-tenant isolation for subscriptions (Faz 10.1).
 *
 * Every endpoint resolves the tenant from the trusted host only: a foreign
 * owner is bounced to login, a manipulated tenant_id is ignored, platform
 * admins stay on their own lane, and a passive tenant can never be opened
 * for activation.
 */
class SubscriptionIsolationTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    public function test_owner_cannot_read_or_activate_on_a_foreign_host(): void
    {
        $madeA = $this->makeBusiness('alpha');
        $madeB = $this->makeBusiness('beta');
        $loginB = 'http://beta.'.config('app.base_domain').'/yonetim/giris';

        $this->actingAs($madeA['owner'])
            ->get($this->tenantHost('beta', '/yonetim/abonelik'))
            ->assertRedirect($loginB);

        $this->actingAs($madeA['owner'])->postJson(
            $this->tenantHost('beta', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'standard-monthly']
        )->assertRedirect($loginB);

        $this->assertSame(0, Subscription::query()->count());
        $this->assertFalse(app(SubscriptionService::class)->hasActive($madeB['tenant']->fresh()));
    }

    public function test_manipulated_tenant_id_is_ignored(): void
    {
        $madeA = $this->makeBusiness('alpha');
        $madeB = $this->makeBusiness('beta');

        $this->actingAs($madeA['owner'])->postJson(
            $this->tenantHost('alpha', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'plus-monthly', 'tenant_id' => $madeB['tenant']->getKey()]
        )->assertCreated();

        /** @var Subscription $stored */
        $stored = Subscription::query()->firstOrFail();
        $this->assertSame((string) $madeA['tenant']->getKey(), (string) $stored->subscriber_id);

        $this->assertTrue(app(SubscriptionService::class)->hasActive($madeA['tenant']->fresh()));
        $this->assertFalse(app(SubscriptionService::class)->hasActive($madeB['tenant']->fresh()));
    }

    public function test_status_never_leaks_across_tenants(): void
    {
        $madeA = $this->makeBusiness('alpha');
        $madeB = $this->makeBusiness('beta');

        app(ActivateSubscription::class)->handle($madeB['tenant'], 'premium-yearly');

        // A's owner on A's host sees only A's (empty) state.
        $this->actingAs($madeA['owner'])
            ->getJson($this->tenantHost('alpha', '/yonetim/abonelik'))
            ->assertOk()
            ->assertJsonPath('active', false)
            ->assertJsonPath('subscription', null);

        // B's state is visible only from B's host.
        $this->actingAs($madeB['owner'])
            ->getJson($this->tenantHost('beta', '/yonetim/abonelik'))
            ->assertOk()
            ->assertJsonPath('active', true)
            ->assertJsonPath('subscription.plan', 'premium');
    }

    public function test_platform_admin_cannot_enter_the_tenant_lane(): void
    {
        $this->makeBusiness('acme');
        $admin = User::factory()->platformAdmin()->create();
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        $this->actingAs($admin)
            ->get($this->tenantHost('acme', '/yonetim/abonelik'))
            ->assertRedirect($login);

        $this->actingAs($admin)->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'standard-monthly']
        )->assertRedirect($login);

        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_passive_tenant_stays_closed(): void
    {
        $tenant = Tenant::factory()->inactive()->create(['slug' => 'acme']);
        $owner = User::factory()->create(['tenant_id' => $tenant->getKey()]);

        $this->actingAs($owner)
            ->get($this->tenantHost('acme', '/yonetim/abonelik'))
            ->assertStatus(503);

        $this->actingAs($owner)->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'standard-monthly']
        )->assertStatus(503);

        $this->assertSame(0, Subscription::query()->count());
    }
}
