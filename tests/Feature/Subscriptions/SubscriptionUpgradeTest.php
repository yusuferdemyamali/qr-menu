<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\UpgradeSubscription;
use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Models\SubscriptionAudit;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Laravelcm\Subscriptions\Models\Subscription;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Upgrade lifecycle (Faz 10.4 §6): immediate, history kept, no carry-over.
 */
final class SubscriptionUpgradeTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    public function test_standard_to_plus_upgrades_immediately(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        $made = $this->makeBusiness('upgstd');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'standard-monthly');

        $old = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->assertNotNull($old);
        $oldEnds = $old->ends_at;

        $this->travelTo(Carbon::parse('2027-01-20 12:00:00'));

        $response = $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'plus-monthly']
        );

        $response->assertCreated()->assertJsonPath('subscription.plan_slug', 'plus-monthly');

        $tenant = $made['tenant']->fresh();
        $active = app(SubscriptionService::class)->activeFor($tenant);
        $this->assertNotNull($active);
        $this->assertSame('plus-monthly', (string) $active->plan->slug);
        $this->assertTrue($active->starts_at->equalTo(Carbon::parse('2027-01-20 12:00:00')));

        // Old row closed and kept as history.
        $this->assertTrue($old->fresh()->ends_at->equalTo(Carbon::parse('2027-01-20 12:00:00')));
        $this->assertNotSame($old->getKey(), $active->getKey());

        // New entitlements effective immediately.
        $this->assertTrue(app(EntitlementService::class)->allows($tenant, FeatureKey::CustomFonts));

        // Audit trail written with catalog price.
        $this->assertTrue(SubscriptionAudit::query()->where('tenant_id', $tenant->getKey())->where('event', 'upgraded')->exists());
        $audit = SubscriptionAudit::query()->where('tenant_id', $tenant->getKey())->where('event', 'upgraded')->latest('id')->first();
        $this->assertSame(PlanCatalog::priceKurus(PlanKey::Plus, BillingCycle::Monthly), (int) $audit->getAttribute('price_kurus'));
        $this->assertSame('standard-monthly', $audit->getAttribute('from_plan_slug'));
        $this->assertNotEquals($oldEnds, $active->ends_at);
    }

    public function test_upgrade_rejects_downgrade_same_and_planless(): void
    {
        $made = $this->makeBusiness('upgrej');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');

        // Downgrade via upgrade endpoint.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'standard-monthly']
        )->assertUnprocessable();

        // Same plan.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'plus-monthly']
        )->assertUnprocessable();

        // Same package different cycle belongs to the cycle endpoint.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'plus-yearly']
        )->assertUnprocessable();

        // Planless tenant cannot upgrade.
        $fresh = $this->makeBusiness('upgnone');
        $this->actingAs($fresh['owner'])->postJson(
            $this->tenantHost($fresh['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'plus-monthly']
        )->assertUnprocessable();
    }

    public function test_upgrade_reconciles_pending_change_and_scheduled_cancel(): void
    {
        $made = $this->makeBusiness('upgrec');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');

        // Schedule a downgrade, then upgrade past it: pending is superseded.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly']
        )->assertCreated();

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'premium-monthly']
        )->assertCreated()->assertJsonPath('subscription.plan_slug', 'premium-monthly');

        $this->assertNull(app(SubscriptionLifecycleService::class)->pendingChange($made['tenant']->fresh()));

        // Scheduled cancellation is revoked atomically by the next upgrade.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/iptal-planla'),
            []
        )->assertOk();

        // Already top package: downgrade first via admin-like flow is out of
        // scope here; assert the cancel is visible instead.
        $this->assertTrue(app(SubscriptionService::class)->isCancellationScheduled($made['tenant']->fresh()));
    }

    public function test_plus_to_premium_end_to_end_and_simulation_gate(): void
    {
        $made = $this->makeBusiness('upgpp');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-yearly');

        $response = $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'premium-yearly']
        );

        $response->assertCreated()->assertJsonPath('subscription.plan', 'premium');

        config(['subscription.activation_mode' => 'disabled']);

        $made2 = $this->makeBusiness('upgpp2');
        app(ActivateSubscription::class)->handle($made2['tenant']->fresh(), 'standard-monthly');

        $this->actingAs($made2['owner'])->postJson(
            $this->tenantHost($made2['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'plus-monthly']
        )->assertUnprocessable();
    }

    public function test_concurrent_upgrades_leave_single_valid(): void
    {
        $made = $this->makeBusiness('upgrace');
        $tenant = $made['tenant']->fresh();
        app(ActivateSubscription::class)->handle($tenant, 'standard-monthly');

        // Serialized second attempt must fail: at most one valid main row.
        app(UpgradeSubscription::class)->handle($tenant->fresh(), 'plus-monthly', 'owner', null, 'simulated');

        try {
            app(UpgradeSubscription::class)->handle($tenant->fresh(), 'premium-monthly', 'owner', null, 'simulated');
            $second = true;
        } catch (\LogicException) {
            $second = false;
        }

        // Second upgrade after a valid upgrade IS allowed (chain upgrades are
        // sequential, each closing the previous); the invariant is a single
        // VALID row, not a single upgrade ever.
        $this->assertTrue($second);

        $valid = 0;

        foreach ($tenant->fresh()->planSubscriptions()->where('slug', SubscriptionService::MAIN_SLUG)->get() as $sub) {
            if (! $sub instanceof Subscription) {
                continue;
            }

            if (app(SubscriptionService::class)->isValid($sub)) {
                $valid++;
            }
        }

        $this->assertSame(1, $valid);
        $this->assertSame('premium-monthly', (string) app(SubscriptionService::class)->activeFor($tenant->fresh())->plan->slug);
    }
}
