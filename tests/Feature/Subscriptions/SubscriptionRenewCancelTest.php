<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Models\SubscriptionAudit;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Illuminate\Support\Carbon;
use Laravelcm\Subscriptions\Models\Subscription;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Renewal + cancellation lifecycle (Faz 10.4 §10-11).
 */
final class SubscriptionRenewCancelTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    public function test_early_renewal_keeps_remaining_time(): void
    {
        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
        $made = $this->makeBusiness('rnwearly');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');
        $before = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $oldEnds = $before->ends_at->copy();

        $this->travelTo(Carbon::parse('2027-04-01 09:00:00'));

        $response = $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'), []
        );

        $response->assertOk();
        $after = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());

        $this->assertSame($before->getKey(), $after->getKey());
        $this->assertTrue($after->ends_at->equalTo($oldEnds->copy()->addMonthNoOverflow()));
        $this->assertTrue($after->ends_at->equalTo(Carbon::parse('2027-05-15 10:00:00')));
    }

    public function test_expired_renewal_starts_new_period_and_preserves_content(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 10:00:00'));
        $made = $this->makeBusiness('rnwexp');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'standard-monthly');
        $made['tenant']->fresh()->makeCurrent();
        $category = $made['tenant']->fresh()->categories()->create(['name' => 'K', 'sort_order' => 0, 'is_visible' => true]);
        $made['tenant']->fresh()->products()->create([
            'category_id' => $category->getKey(),
            'name' => 'Ürün', 'price' => '100.00', 'sort_order' => 0, 'is_visible' => true, 'is_available' => true,
        ]);

        $active = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->travelTo($active->ends_at->copy()->addDay());

        $tenant = $made['tenant']->fresh();
        $this->assertNull(app(SubscriptionService::class)->activeFor($tenant));

        $this->travelTo(Carbon::parse('2027-02-10 10:00:00'));

        $response = $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'), []
        );

        $response->assertOk()->assertJsonPath('subscription.plan_slug', 'standard-monthly');
        $renewed = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->assertTrue($renewed instanceof Subscription);

        $this->assertTrue($renewed->starts_at->equalTo(Carbon::parse('2027-02-10 10:00:00')));
        $this->assertSame(1, app(QuotaService::class)->usage($made['tenant']->fresh(), ResourceKey::Products));
    }

    public function test_renewal_idempotency_and_month_end_math(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 10:00:00'));
        $made = $this->makeBusiness('rnwidem');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'standard-monthly');
        $first = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        // Jan 31 + 1 month no-overflow = Feb 28.
        $this->assertSame('2027-02-28', $first->ends_at->format('Y-m-d'));

        $key = 'idem-'.uniqid();

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'),
            ['idempotency_key' => $key]
        )->assertOk();

        $afterFirst = app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->ends_at->copy();

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'),
            ['idempotency_key' => $key]
        )->assertOk();

        $afterSecond = app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->ends_at;

        $this->assertTrue($afterSecond->equalTo($afterFirst));
        $this->assertSame(1, SubscriptionAudit::query()
            ->where('tenant_id', $made['tenant']->getKey())
            ->where('event', 'renewed')->where('idempotency_key', $key)->count());
    }

    public function test_cancel_schedules_and_revokes_without_new_period(): void
    {
        $made = $this->makeBusiness('rncancel');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');
        $active = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $id = $active->getKey();
        $ends = $active->ends_at->copy();

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/iptal-planla'), []
        )->assertOk();

        $scheduled = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->assertNotNull($scheduled);
        $this->assertSame($id, $scheduled->getKey());
        $this->assertNotNull($scheduled->canceled_at);
        $this->assertTrue($scheduled->ends_at->equalTo($ends));

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/iptal-geri-al'), []
        )->assertOk();

        $revoked = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->assertNotNull($revoked);
        $this->assertSame($id, $revoked->getKey());
        $this->assertNull($revoked->canceled_at);
        $this->assertTrue($revoked->ends_at->equalTo($ends));
    }

    public function test_renew_blocked_with_pending_or_cancel_until_confirmed(): void
    {
        $made = $this->makeBusiness('rnwconf');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly']
        )->assertCreated();

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'), []
        )->assertUnprocessable();

        // Confirmed renew moves the pending effective date, never drops it.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'),
            ['confirm_pending' => true]
        )->assertOk();

        $this->assertNotNull(app(SubscriptionLifecycleService::class)->pendingChange($made['tenant']->fresh()));
    }

    public function test_owner_activation_writes_audit_and_json_lifecycle_state(): void
    {
        $made = $this->makeBusiness('actaudit');

        $response = $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'plus-monthly']
        );

        $response->assertCreated()->assertJsonPath('subscription.canceled_at', null);

        $tenant = $made['tenant']->fresh();
        $this->assertTrue(SubscriptionAudit::query()
            ->where('tenant_id', $tenant->getKey())->where('event', 'activated')->exists());

        $status = $this->actingAs($made['owner'])->getJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik')
        );

        $status->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('cancellation_scheduled', false)
            ->assertJsonPath('pending_change', null);
    }
}
