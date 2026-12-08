<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\ProcessSubscriptionExpiration;
use App\Modules\Subscriptions\Models\SubscriptionAudit;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Expiration gate: scheduler-late safety + neutral public 503 (Faz 10.4 §12).
 */
final class SubscriptionExpirationTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    public function test_expired_subscription_blocks_paid_mutations_but_keeps_management(): void
    {
        $made = $this->makeBusiness('expadm');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');
        $active = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->travelTo($active->ends_at->copy()->addMinute());

        // Paid mutation blocked request-time (no scheduler needed).
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/menu/kategoriler'),
            ['name' => 'Yeni', 'is_visible' => true]
        )->assertStatus(422);

        // Management stays reachable: subscription page renders.
        $this->actingAs($made['owner'])->get(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik')
        )->assertOk();

        $this->assertNull(app(SubscriptionService::class)->activeFor($made['tenant']->fresh()));
        $this->assertSame('expired', app(SubscriptionService::class)->status($made['tenant']->fresh(), app(LegacyAccess::class)));
    }

    public function test_public_menu_restored_after_renew(): void
    {
        $expired = $this->makeBusiness('exprenew');
        app(ActivateSubscription::class)->handle($expired['tenant']->fresh(), 'standard-monthly');
        $active = app(SubscriptionService::class)->activeFor($expired['tenant']->fresh());
        $this->travelTo($active->ends_at->copy()->addMinute());

        $this->get($this->tenantHost($expired['tenant'], '/'))->assertStatus(503);

        $this->actingAs($expired['owner'])->postJson(
            $this->tenantHost($expired['tenant'], '/yonetim/abonelik/yenile'), []
        )->assertOk();

        $this->get($this->tenantHost($expired['tenant'], '/'))->assertOk();

        // Never-subscribed tenant keeps MVP behavior (menu stays).
        $fresh = $this->makeBusiness('expnever2');
        $this->get($this->tenantHost($fresh['tenant'], '/'))->assertOk();
    }

    public function test_scheduler_is_idempotent_and_marks_expiry_once(): void
    {
        $made = $this->makeBusiness('expsched');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'standard-monthly');
        $active = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->travelTo($active->ends_at->copy()->addMinutes(5));

        $first = app(ProcessSubscriptionExpiration::class)->handleTenant($made['tenant']->fresh());
        $second = app(ProcessSubscriptionExpiration::class)->handleTenant($made['tenant']->fresh());

        $this->assertContains('expired', $first);
        $this->assertSame([], $second);
        $this->assertSame(1, SubscriptionAudit::query()
            ->where('tenant_id', $made['tenant']->getKey())->where('event', 'expired')->count());
    }

    public function test_passive_tenant_stays_passive_after_renew_attempt(): void
    {
        $made = $this->makeBusiness('exppass');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'standard-monthly');
        $made['tenant']->forceFill(['is_active' => false])->save();

        // Passive tenants are gated at the host layer (503) before any
        // mutation runs; renew must not auto-activate.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'), []
        )->assertStatus(503);

        $this->assertFalse($made['tenant']->fresh()->is_active);
    }
}
