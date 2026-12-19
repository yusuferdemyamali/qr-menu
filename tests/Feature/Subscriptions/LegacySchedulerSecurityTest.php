<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\RenewSubscription;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Legacy migration + scheduler command + adversarial security (Faz 10.4).
 */
final class LegacySchedulerSecurityTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
        config(['subscriptions.legacy_cutoff' => null]);
    }

    public function test_legacy_migration_command_dry_run_and_single_assign(): void
    {
        config(['subscriptions.legacy_cutoff' => '2026-01-01 00:00:00']);
        $made = $this->makeBusiness('legmig');
        $made['tenant']->forceFill(['created_at' => '2025-06-01 10:00:00'])->save();
        $this->assertTrue(app(LegacyAccess::class)->isLegacy($made['tenant']->fresh()));

        $this->assertSame(0, Artisan::call('subscriptions:migrate-legacy', ['--dry-run' => true]));
        $this->assertTrue(app(LegacyAccess::class)->isLegacy($made['tenant']->fresh()));

        $this->assertSame(0, Artisan::call('subscriptions:migrate-legacy', [
            '--tenant' => $made['tenant']->getKey(),
            '--plan' => 'plus-monthly',
        ]));

        $tenant = $made['tenant']->fresh();
        $this->assertNotNull(app(SubscriptionService::class)->activeFor($tenant));
        $this->assertFalse(app(LegacyAccess::class)->isLegacy($tenant));

        // Expiry never resurrects legacy.
        $active = app(SubscriptionService::class)->activeFor($tenant);
        $this->travelTo($active->ends_at->copy()->addDay());
        $this->assertFalse(app(LegacyAccess::class)->isLegacy($tenant->fresh()));
        $this->assertSame('expired', app(SubscriptionService::class)->status($tenant->fresh(), app(LegacyAccess::class)));

        // New tenants never gain legacy.
        $fresh = $this->makeBusiness('legnew');
        $this->assertFalse(app(LegacyAccess::class)->isLegacy($fresh['tenant']->fresh()));
    }

    public function test_bulk_migration_refused_without_explicit_tenant(): void
    {
        config(['subscriptions.legacy_cutoff' => '2026-01-01 00:00:00']);
        $made = $this->makeBusiness('legbulk');
        $made['tenant']->forceFill(['created_at' => '2025-06-01 10:00:00'])->save();

        $this->assertNotSame(0, Artisan::call('subscriptions:migrate-legacy'));
        $this->assertTrue(app(LegacyAccess::class)->isLegacy($made['tenant']->fresh()));
    }

    public function test_lifecycle_command_applies_due_and_is_idempotent(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 10:00:00'));
        $made = $this->makeBusiness('schedcmd');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly']
        )->assertCreated();

        $active = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->travelTo($active->ends_at->copy()->addMinutes(2));

        $this->assertSame(0, Artisan::call('subscriptions:process-lifecycle'));
        $downgraded = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->assertNotNull($downgraded);
        $this->assertSame('standard-monthly', (string) $downgraded->plan->slug);

        $this->assertSame(0, Artisan::call('subscriptions:process-lifecycle'));
        $still = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->assertNotNull($still);
        $this->assertSame('standard-monthly', (string) $still->plan->slug);
    }

    public function test_cross_tenant_subscription_access_blocked(): void
    {
        $a = $this->makeBusiness('secana');
        $b = $this->makeBusiness('secbnb');
        app(ActivateSubscription::class)->handle($a['tenant']->fresh(), 'plus-monthly');

        // B's owner hits B's host: sees only B (planless), never A's data.
        $response = $this->actingAs($b['owner'])->getJson(
            $this->tenantHost($b['tenant'], '/yonetim/abonelik')
        );
        $response->assertOk()->assertJsonPath('active', false);

        // B on A's host is rejected at the owner gate (session revoked +
        // redirect to the tenant login); A's subscription is untouched.
        $this->actingAs($b['owner'])->postJson(
            $this->tenantHost($a['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'premium-monthly']
        )->assertRedirect();

        $this->assertSame('plus-monthly', (string) app(SubscriptionService::class)->activeFor($a['tenant']->fresh())->plan->slug);
    }

    public function test_forged_plan_and_simulation_off_rejected(): void
    {
        $made = $this->makeBusiness('secfrg');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'standard-monthly');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'premium-monthly; DROP TABLE tenants;--']
        )->assertStatus(422);

        config(['subscription.activation_mode' => 'disabled']);

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yenile'), []
        )->assertUnprocessable();

        // Expiry still visible without simulation (read-only truth).
        $this->actingAs($made['owner'])->get(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik')
        )->assertOk();
    }

    public function test_second_concurrent_renew_keeps_single_extension(): void
    {
        $made = $this->makeBusiness('secrenew');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');
        $before = app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->ends_at->copy();

        $key = 'conc-'.uniqid();
        app(RenewSubscription::class)->handle($made['tenant']->fresh(), null, 'owner', null, 'simulated', null, $key);
        $mid = app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->ends_at->copy();

        app(RenewSubscription::class)->handle($made['tenant']->fresh(), null, 'owner', null, 'simulated', null, $key);
        $after = app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->ends_at;

        $this->assertTrue($mid->gt($before));
        $this->assertTrue($after->equalTo($mid));
    }
}
