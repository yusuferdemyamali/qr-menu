<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Read-only entitlement matrix (Faz 10.1: no enforcement, only reading).
 *
 * No subscription (or an expired one) means no entitlement: allows() false,
 * limit() 0 (never null — null means unlimited and is only returned when
 * entitled), allowedThemes() []. Unknown keys are denied.
 */
class EntitlementServiceTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    private function entitlements(): EntitlementService
    {
        return app(EntitlementService::class);
    }

    /**
     * @param  array{tenant: Tenant}  $made
     */
    private function activate(array $made, string $planSlug): void
    {
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), $planSlug);
    }

    public function test_without_subscription_everything_is_denied(): void
    {
        $made = $this->makeBusiness('acme');
        $tenant = $made['tenant']->fresh();

        foreach (FeatureKey::cases() as $key) {
            $this->assertFalse($this->entitlements()->allows($tenant, $key), $key->value);
        }

        foreach (FeatureKey::limits() as $key) {
            $this->assertSame(0, $this->entitlements()->limit($tenant, $key), $key->value);
        }

        $this->assertSame([], $this->entitlements()->allowedThemes($tenant));

        // Unknown keys are denied, never granted; unknown strings, too.
        $this->assertFalse($this->entitlements()->allows($tenant, 'no-such-feature'));
        $this->assertFalse($this->entitlements()->allows($tenant, ''));
    }

    public function test_expired_subscription_loses_all_entitlements(): void
    {
        $made = $this->makeBusiness('acme');

        $this->travelTo(Carbon::parse('2024-01-10 10:00:00'));
        $this->activate($made, 'premium-yearly');
        $this->travelBack();

        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));
        $tenant = $made['tenant']->fresh();

        foreach (FeatureKey::cases() as $key) {
            $this->assertFalse($this->entitlements()->allows($tenant, $key), $key->value);
        }

        foreach (FeatureKey::limits() as $key) {
            $this->assertSame(0, $this->entitlements()->limit($tenant, $key), $key->value);
        }

        $this->assertSame([], $this->entitlements()->allowedThemes($tenant));
        $this->travelBack();
    }

    public function test_standard_entitlements(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $svc = $this->entitlements();

        $this->assertSame(75, $svc->limit($tenant, FeatureKey::ProductsLimit));
        $this->assertSame(10, $svc->limit($tenant, FeatureKey::CategoriesLimit));
        $this->assertSame(0, $svc->limit($tenant, FeatureKey::PagesLimit));
        $this->assertSame(250 * 1024 * 1024, $svc->limit($tenant, FeatureKey::StorageLimitBytes));

        $this->assertSame(['minimal', 'cafe', 'premium'], $svc->allowedThemes($tenant));

        $this->assertFalse($svc->allows($tenant, FeatureKey::CustomFonts));
        $this->assertFalse($svc->allows($tenant, FeatureKey::AdvancedColors));
        $this->assertFalse($svc->allows($tenant, FeatureKey::CustomThemeBuilder));
        $this->assertFalse($svc->allows($tenant, FeatureKey::RemoveBranding));
        $this->assertFalse($svc->allows($tenant, FeatureKey::PagesEnabled));
        $this->assertFalse($svc->allows($tenant, FeatureKey::PrioritySupport));

        foreach ([
            FeatureKey::ThemePreview,
            FeatureKey::ProductImages,
            FeatureKey::Allergens,
            FeatureKey::Calories,
            FeatureKey::Ingredients,
            FeatureKey::BusinessLogo,
            FeatureKey::BusinessCover,
            FeatureKey::BusinessSubdomain,
            FeatureKey::QrPngDownload,
            FeatureKey::QrSvgDownload,
            FeatureKey::UnlimitedQrScans,
            FeatureKey::PermanentQrUrl,
        ] as $key) {
            $this->assertTrue($svc->allows($tenant, $key), $key->value);
        }
    }

    public function test_plus_entitlements(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');
        $tenant = $made['tenant']->fresh();
        $svc = $this->entitlements();

        $this->assertSame(300, $svc->limit($tenant, FeatureKey::ProductsLimit));
        $this->assertSame(30, $svc->limit($tenant, FeatureKey::CategoriesLimit));
        $this->assertSame(10, $svc->limit($tenant, FeatureKey::PagesLimit));
        $this->assertSame(1024 * 1024 * 1024, $svc->limit($tenant, FeatureKey::StorageLimitBytes));

        $this->assertCount(10, $svc->allowedThemes($tenant));

        $this->assertTrue($svc->allows($tenant, FeatureKey::PagesEnabled));
        $this->assertTrue($svc->allows($tenant, FeatureKey::CustomFonts));
        $this->assertTrue($svc->allows($tenant, FeatureKey::AdvancedColors));
        $this->assertTrue($svc->allows($tenant, FeatureKey::RemoveBranding));

        $this->assertFalse($svc->allows($tenant, FeatureKey::CustomThemeBuilder));
        $this->assertFalse($svc->allows($tenant, FeatureKey::PrioritySupport));
    }

    public function test_premium_entitlements(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'premium-yearly');
        $tenant = $made['tenant']->fresh();
        $svc = $this->entitlements();

        $this->assertNull($svc->limit($tenant, FeatureKey::ProductsLimit));
        $this->assertNull($svc->limit($tenant, FeatureKey::CategoriesLimit));
        $this->assertNull($svc->limit($tenant, FeatureKey::PagesLimit));
        $this->assertSame(5 * 1024 * 1024 * 1024, $svc->limit($tenant, FeatureKey::StorageLimitBytes));

        $this->assertCount(10, $svc->allowedThemes($tenant));

        $this->assertTrue($svc->allows($tenant, FeatureKey::PagesEnabled));
        $this->assertTrue($svc->allows($tenant, FeatureKey::CustomFonts));
        $this->assertTrue($svc->allows($tenant, FeatureKey::CustomThemeBuilder));
        $this->assertTrue($svc->allows($tenant, FeatureKey::RemoveBranding));
        $this->assertTrue($svc->allows($tenant, FeatureKey::PrioritySupport));
        $this->assertTrue($svc->allows($tenant, FeatureKey::ProductsLimit));
    }

    public function test_monthly_and_yearly_of_the_same_package_agree(): void
    {
        $monthly = $this->makeBusiness('acme');
        $yearly = $this->makeBusiness('bcafe');
        $this->activate($monthly, 'plus-monthly');
        $this->activate($yearly, 'plus-yearly');

        $svc = $this->entitlements();
        $m = $monthly['tenant']->fresh();
        $y = $yearly['tenant']->fresh();

        foreach (FeatureKey::cases() as $key) {
            $this->assertSame($svc->allows($m, $key), $svc->allows($y, $key), $key->value);
        }

        foreach (FeatureKey::limits() as $key) {
            $this->assertSame($svc->limit($m, $key), $svc->limit($y, $key), $key->value);
        }

        $this->assertSame($svc->allowedThemes($m), $svc->allowedThemes($y));
    }

    public function test_limit_rejects_non_limit_keys(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'premium-yearly');

        $this->expectException(InvalidArgumentException::class);
        $this->entitlements()->limit($made['tenant']->fresh(), FeatureKey::CustomFonts);
    }
}
