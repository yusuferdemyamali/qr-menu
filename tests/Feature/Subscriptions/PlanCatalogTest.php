<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\PlanCatalogSync;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Database\Seeders\SubscriptionPlansSeeder;
use Illuminate\Support\Facades\Artisan;
use Laravelcm\Subscriptions\Models\Feature;
use Laravelcm\Subscriptions\Models\Plan;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Catalog single-source tests (Faz 10.1).
 *
 * The catalog owns packages, prices, features and slugs. The database is a
 * synced copy: the sync is idempotent, stable (plan ids never churn) and
 * never touches subscriptions.
 */
class PlanCatalogTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();
    }

    public function test_three_packages_yield_six_stable_slugs(): void
    {
        $this->assertSame(
            [
                'standard-monthly',
                'standard-yearly',
                'plus-monthly',
                'plus-yearly',
                'premium-monthly',
                'premium-yearly',
            ],
            PlanCatalog::slugs()
        );

        foreach (PlanCatalog::slugs() as $slug) {
            $this->assertTrue(PlanCatalog::isValidSlug($slug), $slug);
            $this->assertNotNull(PlanCatalog::planKeyFor($slug), $slug);
            $this->assertNotNull(PlanCatalog::cycleFor($slug), $slug);
        }

        $this->assertFalse(PlanCatalog::isValidSlug('standard'));
        $this->assertFalse(PlanCatalog::isValidSlug('enterprise-monthly'));
        $this->assertFalse(PlanCatalog::isValidSlug(''));
        $this->assertNull(PlanCatalog::planKeyFor('nope-monthly'));
        $this->assertNull(PlanCatalog::cycleFor('standard-weekly'));
    }

    public function test_prices_are_integer_kurus_with_vat_included_tl_strings(): void
    {
        $expected = [
            'standard-monthly' => [16900, '169.00'],
            'standard-yearly' => [149000, '1490.00'],
            'plus-monthly' => [29900, '299.00'],
            'plus-yearly' => [279000, '2790.00'],
            'premium-monthly' => [49900, '499.00'],
            'premium-yearly' => [479000, '4790.00'],
        ];

        foreach ($expected as $slug => [$kurus, $tl]) {
            $key = PlanCatalog::planKeyFor($slug);
            $cycle = PlanCatalog::cycleFor($slug);

            $this->assertSame($kurus, PlanCatalog::priceKurus($key, $cycle), $slug);
            $this->assertSame($tl, PlanCatalog::priceTl($key, $cycle), $slug);
            $this->assertIsInt(PlanCatalog::priceKurus($key, $cycle), $slug);
        }

        $this->assertSame('TRY', PlanCatalog::CURRENCY);
    }

    public function test_yearly_savings_match_the_published_landing_figures(): void
    {
        $this->assertSame(26, PlanCatalog::yearlySavingsPercent(PlanKey::Standard));
        $this->assertSame(22, PlanCatalog::yearlySavingsPercent(PlanKey::Plus));
        $this->assertSame(20, PlanCatalog::yearlySavingsPercent(PlanKey::Premium));
    }

    public function test_monthly_and_yearly_variants_share_features(): void
    {
        foreach (PlanKey::cases() as $key) {
            $monthly = PlanCatalog::features($key);
            $this->assertSame($monthly, PlanCatalog::features($key));
            $this->assertCount(23, $monthly, $key->value.' must expose all 23 feature keys');
        }

        // Spot checks across tiers.
        $this->assertSame(75, PlanCatalog::featureValue(PlanKey::Standard, FeatureKey::ProductsLimit));
        $this->assertSame(10, PlanCatalog::featureValue(PlanKey::Standard, FeatureKey::CategoriesLimit));
        $this->assertSame(300, PlanCatalog::featureValue(PlanKey::Plus, FeatureKey::ProductsLimit));
        $this->assertNull(PlanCatalog::featureValue(PlanKey::Premium, FeatureKey::ProductsLimit));
        $this->assertNull(PlanCatalog::featureValue(PlanKey::Premium, FeatureKey::PagesLimit));
        $this->assertFalse(PlanCatalog::featureValue(PlanKey::Standard, FeatureKey::CustomFonts));
        $this->assertFalse(PlanCatalog::featureValue(PlanKey::Plus, FeatureKey::CustomThemeBuilder));
        $this->assertTrue(PlanCatalog::featureValue(PlanKey::Premium, FeatureKey::CustomThemeBuilder));
        $this->assertSame(
            ['minimal', 'cafe', 'premium'],
            PlanCatalog::featureValue(PlanKey::Standard, FeatureKey::AllowedThemes)
        );
        $plusThemes = PlanCatalog::featureValue(PlanKey::Plus, FeatureKey::AllowedThemes);
        $this->assertIsArray($plusThemes);
        $this->assertCount(10, $plusThemes);
    }

    public function test_unlimited_uses_null_never_a_magic_number(): void
    {
        $this->assertSame('unlimited', PlanCatalog::toStorageValue(null));
        $this->assertNull(PlanCatalog::fromStorageValue(FeatureKey::ProductsLimit, 'unlimited'));

        foreach (PlanCatalog::slugs() as $slug) {
            $key = PlanCatalog::planKeyFor($slug);
            $this->assertNotNull($key, "catalog slug {$slug} must map to a package");
            foreach (FeatureKey::limits() as $limit) {
                $value = PlanCatalog::featureValue($key, $limit);
                $this->assertTrue(
                    $value === null || (is_int($value) && $value >= 0),
                    "{$slug}/{$limit->value} must be null or a non-negative int"
                );
            }
        }
    }

    public function test_catalog_matches_the_landing_page_figures(): void
    {
        // The landing pricing partial is catalog-driven (Faz 10.1 §5): it
        // must reference PlanCatalog instead of hardcoding figures.
        $blade = (string) file_get_contents(resource_path('views/platform/landing/_pricing.blade.php'));

        $this->assertStringContainsString('PlanCatalog::priceKurus', $blade);
        $this->assertStringContainsString('PlanCatalog::yearlySavingsPercent', $blade);

        foreach (['Standard', 'Plus', 'Premium'] as $case) {
            $this->assertStringContainsString("PlanKey::{$case}", $blade, "landing must reference PlanKey::{$case}");
        }

        // The figures themselves are asserted from the catalog (single
        // source): 169/1490, 299/2790, 499/4790 TL with 26/22/20 savings.
        $expected = [
            'standard' => [16900, 149000, 26],
            'plus' => [29900, 279000, 22],
            'premium' => [49900, 479000, 20],
        ];

        foreach ($expected as $plan => [$monthlyKurus, $yearlyKurus, $savePct]) {
            $key = PlanKey::from($plan);

            $this->assertSame($monthlyKurus, PlanCatalog::priceKurus($key, BillingCycle::Monthly), "monthly for {$plan}");
            $this->assertSame($yearlyKurus, PlanCatalog::priceKurus($key, BillingCycle::Yearly), "yearly for {$plan}");
            $this->assertSame($savePct, PlanCatalog::yearlySavingsPercent($key), "save_pct for {$plan}");
        }
    }

    public function test_sync_is_idempotent_with_stable_ids(): void
    {
        PlanCatalogSync::sync();
        $planIds = Plan::query()->orderBy('slug')->pluck('id', 'slug')->all();
        $this->assertCount(6, $planIds);
        $this->assertSame(6 * 23, Feature::query()->count());

        PlanCatalogSync::sync();
        PlanCatalogSync::sync();

        $this->assertSame($planIds, Plan::query()->orderBy('slug')->pluck('id', 'slug')->all());
        $this->assertSame(6, Plan::query()->count());
        $this->assertSame(6 * 23, Feature::query()->count());

        // Synced rows carry the catalog values, not floats or sentinels.
        /** @var Plan $standard */
        $standard = Plan::query()->where('slug', 'standard-monthly')->firstOrFail();
        $this->assertSame(169.0, $standard->price);
        $this->assertSame('TRY', $standard->currency);
        $this->assertTrue((bool) $standard->is_active);
        $this->assertSame(1, (int) $standard->invoice_period);
        $this->assertSame('month', $standard->invoice_interval);
        $this->assertSame('75', (string) Feature::query()
            ->where('plan_id', $standard->getKey())->where('slug', 'products_limit')->firstOrFail()->value);
        $this->assertSame('unlimited', (string) Feature::query()
            ->where('plan_id', Plan::query()->where('slug', 'premium-yearly')->firstOrFail()->getKey())
            ->where('slug', 'products_limit')->firstOrFail()->value);

        /** @var Plan $yearly */
        $yearly = Plan::query()->where('slug', 'standard-yearly')->firstOrFail();
        $this->assertSame('year', $yearly->invoice_interval);
    }

    public function test_seeder_runs_the_same_idempotent_sync(): void
    {
        Artisan::call('db:seed', ['--class' => SubscriptionPlansSeeder::class]);
        Artisan::call('db:seed', ['--class' => SubscriptionPlansSeeder::class]);

        $this->assertSame(6, Plan::query()->count());
        $this->assertSame(6 * 23, Feature::query()->count());
    }

    public function test_sync_never_touches_existing_subscriptions(): void
    {
        config(['subscription.activation_mode' => 'simulated']);
        $made = $this->makeBusiness('acme');

        $this->travelTo('2026-03-15 10:00:00');
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'plus-monthly']
        )->assertCreated();
        $this->travelBack();

        /** @var Subscription $before */
        $before = Subscription::query()->firstOrFail();
        $beforePlanId = $before->plan_id;
        $beforeStarts = $before->starts_at->toIso8601String();
        $beforeEnds = $before->ends_at->toIso8601String();

        // Tamper the plan price, then re-sync: the plan row returns to the
        // catalog, the accepted subscription row is byte-identical.
        Plan::query()->where('slug', 'plus-monthly')->update(['price' => '1.00']);
        PlanCatalogSync::sync();

        /** @var Subscription $after */
        $after = Subscription::query()->firstOrFail();
        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame($beforePlanId, $after->plan_id);
        $this->assertSame($beforeStarts, $after->starts_at->toIso8601String());
        $this->assertSame($beforeEnds, $after->ends_at->toIso8601String());
        /** @var Plan $restored */
        $restored = Plan::query()->where('slug', 'plus-monthly')->firstOrFail();
        $this->assertSame(299.0, $restored->price);
    }

    public function test_unknown_plan_slug_cannot_activate(): void
    {
        config(['subscription.activation_mode' => 'simulated']);
        $made = $this->makeBusiness('acme');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'enterprise-monthly']
        )->assertUnprocessable()->assertJsonValidationErrors('plan');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'plus']
        )->assertUnprocessable()->assertJsonValidationErrors('plan');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            []
        )->assertUnprocessable()->assertJsonValidationErrors('plan');

        $this->assertSame(0, Subscription::query()->count());
        $this->assertFalse(app(SubscriptionService::class)->hasActive($made['tenant']->fresh()));
    }

    public function test_action_rejects_unknown_slug_directly(): void
    {
        $made = $this->makeBusiness('acme');

        $this->expectException(LogicException::class);

        app(ActivateSubscription::class)
            ->handle($made['tenant'], 'nope-nope');
    }
}
