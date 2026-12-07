<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Grandfather policy (Faz 10.2): a tenant with NO active subscription whose
 * created_at is at/before config('subscriptions.legacy_cutoff') keeps full
 * access; cutoff null (default) disables legacy so planless tenants get
 * nothing. Active subscriptions always win over legacy; expired ones do not
 * block it (grandfathered, not subscribed).
 */
class LegacyAccessTest extends TestCase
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

    /**
     * @param  array{tenant: Tenant}  $made
     */
    private function activate(array $made, string $planSlug): void
    {
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), $planSlug);
    }

    private function entitlements(): EntitlementService
    {
        return app(EntitlementService::class);
    }

    private function legacy(): LegacyAccess
    {
        return app(LegacyAccess::class);
    }

    public function test_cutoff_null_means_no_legacy_planless_is_denied(): void
    {
        config(['subscriptions.legacy_cutoff' => null]);

        $made = $this->makeBusiness('acme');
        $tenant = $made['tenant']->fresh();

        $this->assertFalse($this->legacy()->isLegacy($tenant));
        $this->assertFalse($this->entitlements()->allows($tenant, FeatureKey::CustomFonts));
        $this->assertSame(0, $this->entitlements()->limit($tenant, FeatureKey::ProductsLimit));
        $this->assertSame([], $this->entitlements()->allowedThemes($tenant));
        $this->assertFalse(app(QuotaService::class)->canCreate($tenant, ResourceKey::Products));
    }

    public function test_legacy_tenant_gets_full_access(): void
    {
        config(['subscriptions.legacy_cutoff' => Carbon::now()->addDay()->toDateTimeString()]);

        $made = $this->makeBusiness('acme');
        $tenant = $made['tenant']->fresh();

        $this->assertTrue($this->legacy()->isLegacy($tenant));

        $svc = $this->entitlements();

        foreach (FeatureKey::cases() as $key) {
            $this->assertTrue($svc->allows($tenant, $key), $key->value);
        }

        foreach (FeatureKey::limits() as $key) {
            $this->assertNull($svc->limit($tenant, $key), $key->value);
        }

        $this->assertCount(10, $svc->allowedThemes($tenant));

        $q = app(QuotaService::class);
        $this->assertTrue($q->unlimited($tenant, ResourceKey::Products));
        $this->assertTrue($q->canCreate($tenant, ResourceKey::Products));
        $this->assertNull($q->remaining($tenant, ResourceKey::Products));
    }

    public function test_tenant_created_after_cutoff_is_not_legacy(): void
    {
        config(['subscriptions.legacy_cutoff' => Carbon::now()->subDay()->toDateTimeString()]);

        $made = $this->makeBusiness('acme');
        $tenant = $made['tenant']->fresh();

        $this->assertFalse($this->legacy()->isLegacy($tenant));
        $this->assertFalse($this->entitlements()->allows($tenant, FeatureKey::CustomFonts));
        $this->assertSame(0, $this->entitlements()->limit($tenant, FeatureKey::ProductsLimit));
        $this->assertSame([], $this->entitlements()->allowedThemes($tenant));
    }

    public function test_unparseable_cutoff_is_treated_as_null(): void
    {
        config(['subscriptions.legacy_cutoff' => 'not-a-date']);

        $made = $this->makeBusiness('acme');
        $tenant = $made['tenant']->fresh();

        $this->assertNull($this->legacy()->cutoff());
        $this->assertFalse($this->legacy()->isLegacy($tenant));
        $this->assertFalse($this->entitlements()->allows($tenant, FeatureKey::PagesEnabled));
    }

    public function test_active_subscription_wins_over_legacy(): void
    {
        config(['subscriptions.legacy_cutoff' => Carbon::now()->addDay()->toDateTimeString()]);

        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();

        $this->assertFalse($this->legacy()->isLegacy($tenant));

        $svc = $this->entitlements();
        $this->assertSame(75, $svc->limit($tenant, FeatureKey::ProductsLimit));
        $this->assertSame(['minimal', 'cafe', 'premium'], $svc->allowedThemes($tenant));
        $this->assertFalse($svc->allows($tenant, FeatureKey::CustomFonts));
    }

    public function test_expired_subscription_without_cutoff_is_denied(): void
    {
        config(['subscriptions.legacy_cutoff' => null]);

        $made = $this->makeBusiness('acme');

        $this->travelTo(Carbon::parse('2024-01-10 10:00:00'));
        $this->activate($made, 'premium-yearly');
        $this->travelBack();

        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));
        $tenant = $made['tenant']->fresh();

        $this->assertFalse($this->legacy()->isLegacy($tenant));
        $this->assertFalse($this->entitlements()->allows($tenant, FeatureKey::CustomFonts));
        $this->assertSame(0, $this->entitlements()->limit($tenant, FeatureKey::ProductsLimit));
        $this->travelBack();
    }

    public function test_expired_subscription_of_old_tenant_stays_grandfathered(): void
    {
        $made = $this->makeBusiness('acme');

        $this->travelTo(Carbon::parse('2024-01-10 10:00:00'));
        $this->activate($made, 'plus-monthly');
        $this->travelBack();

        // Cutoff after creation but the subscription has lapsed: no active
        // subscription, created before the line — still legacy. The cutoff
        // is pinned to real now BEFORE time-travel, so it stays after the
        // factory created_at while the subscription reads as expired.
        config(['subscriptions.legacy_cutoff' => Carbon::now()->addDay()->toDateTimeString()]);

        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));
        $tenant = $made['tenant']->fresh();

        $this->assertTrue($this->legacy()->isLegacy($tenant));
        $this->assertTrue($this->entitlements()->allows($tenant, FeatureKey::CustomFonts));
        $this->assertNull($this->entitlements()->limit($tenant, FeatureKey::ProductsLimit));
        $this->travelBack();
    }
}
