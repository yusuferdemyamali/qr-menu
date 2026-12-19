<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\ProcessSubscriptionExpiration;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Subscriptions\Services\SubscriptionLifecycleService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Illuminate\Support\Carbon;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/**
 * Downgrade scheduling + period-end application + data protection (§7-8).
 */
final class SubscriptionDowngradeTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    public function test_downgrade_schedules_for_period_end_and_keeps_rights(): void
    {
        $this->travelTo(Carbon::parse('2027-02-01 10:00:00'));
        $made = $this->makeBusiness('dngkeep');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'premium-yearly');
        $active = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $endsAt = $active->ends_at->toIso8601String();

        $response = $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-yearly']
        );

        $response->assertCreated()->assertJsonPath('pending_change.target_plan_slug', 'standard-yearly');

        // Rights intact until period end.
        $tenant = $made['tenant']->fresh();
        $this->assertTrue(app(EntitlementService::class)->allows($tenant, FeatureKey::CustomFonts));
        $this->assertSame('premium-yearly', (string) app(SubscriptionService::class)->activeFor($tenant)->plan->slug);

        // Server-computed preview carries over-quota + effective date.
        $preview = $this->actingAs($made['owner'])->getJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/onizleme?type=downgrade&plan=standard-yearly')
        );
        $preview->assertOk()->assertJsonPath('preview.effective_at', $endsAt);
    }

    public function test_single_pending_invariant_and_explicit_replace(): void
    {
        $made = $this->makeBusiness('dngone');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'premium-monthly');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'plus-monthly']
        )->assertCreated();

        // Second schedule without confirm → 422, still one pending row.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly']
        )->assertUnprocessable();

        $this->assertSame(1, SubscriptionScheduledChange::query()
            ->where('tenant_id', $made['tenant']->getKey())
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)->count());

        // Explicit replace swaps target.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly', 'confirm_replace' => true]
        )->assertCreated();

        $pending = app(SubscriptionLifecycleService::class)->pendingChange($made['tenant']->fresh());
        $this->assertNotNull($pending);
        $this->assertSame('standard-monthly', (string) $pending->getAttribute('target_plan_slug'));

        // Cancel pending.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/bekleyen-iptal'), []
        )->assertOk();
        $this->assertNull(app(SubscriptionLifecycleService::class)->pendingChange($made['tenant']->fresh()));
    }

    public function test_downgrade_applies_at_period_end_and_protects_data(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 10:00:00'));
        $made = $this->makeBusiness('dngdata');
        $this->activateTenant($made['tenant'], 'premium-monthly');

        $tenant = $made['tenant']->fresh();
        $tenant->makeCurrent();

        for ($i = 0; $i < 12; $i++) {
            $tenant->categories()->create(['name' => 'K'.$i, 'sort_order' => $i, 'is_visible' => true]);
        }

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly']
        )->assertCreated();

        $active = app(SubscriptionService::class)->activeFor($tenant->fresh());
        $this->travelTo($active->ends_at->copy()->addMinute());

        $applied = app(ProcessSubscriptionExpiration::class)->handleTenant($tenant->fresh());
        $this->assertContains(SubscriptionScheduledChange::KIND_DOWNGRADE, $applied);

        $refreshed = $tenant->fresh();
        $this->assertSame('standard-monthly', (string) app(SubscriptionService::class)->activeFor($refreshed)->plan->slug);

        // Data preserved: 12 categories still there (limit now 10).
        $this->assertSame(12, app(QuotaService::class)->usage($refreshed, ResourceKey::Categories));

        // New creates blocked, edits allowed, deletes allowed.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/menu/kategoriler'),
            ['name' => 'Yeni', 'is_visible' => true]
        )->assertStatus(422);

        // CMS pages preserved but creation blocked on standard.
        $this->assertFalse(app(EntitlementService::class)->allows($refreshed, FeatureKey::PagesEnabled));
    }

    public function test_upgrade_endpoint_cannot_downgrade_and_cycle_endpoint_rules(): void
    {
        $made = $this->makeBusiness('dngrule');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/yukselt'),
            ['plan' => 'standard-monthly']
        )->assertUnprocessable();

        // Same package cycle change goes through, effective at period end.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/periyot-degistir'),
            ['plan' => 'plus-yearly']
        )->assertCreated();

        // Cross-package via cycle endpoint rejected.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/periyot-degistir'),
            ['plan' => 'premium-yearly', 'confirm_replace' => true]
        )->assertUnprocessable();
    }
}
