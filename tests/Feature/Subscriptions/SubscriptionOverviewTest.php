<?php

declare(strict_types=1);

namespace Tests\Feature\Subscriptions;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Laravelcm\Subscriptions\Models\Subscription;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/*
 * Faz 10.3 overview page: GET /yonetim/abonelik renders the Inertia
 * subscription management page for browser requests while the JSON
 * contract stays byte-identical for the embedded dashboard component.
 *
 * Read-only: real QuotaService/EntitlementService numbers, accepted price
 * from the subscription's own slug (integer kuruş), legacy and expired
 * states represented honestly, no plan-change affordance anywhere.
 */
class SubscriptionOverviewTest extends TestCase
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
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function activate(array $made, string $planSlug): void
    {
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), $planSlug);
    }

    private function overviewUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/abonelik');
    }

    private function ownedCategory(Tenant $tenant, string $name): Category
    {
        $tenant->makeCurrent();

        try {
            return Category::query()->create(['name' => $name]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function ownedProduct(Tenant $tenant, Category $category, int $index): Product
    {
        $tenant->makeCurrent();

        try {
            return Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Vitrin Ürünü '.$index,
                'price' => '10.00',
            ]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_standard_overview_reports_real_usage_and_accepted_price(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();

        $category = $this->ownedCategory($tenant, 'Kahvaltı');
        $this->ownedCategory($tenant, 'Tatlı');
        for ($i = 1; $i <= 3; $i++) {
            $this->ownedProduct($tenant, $category, $i);
        }

        $this->actingAs($made['owner'])
            ->get($this->overviewUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('subscription/index')
                ->where('active', true)
                ->where('legacy', false)
                ->where('simulated', true)
                ->where('subscription.plan', 'standard')
                ->where('subscription.plan_slug', 'standard-monthly')
                ->where('subscription.cycle', 'monthly')
                ->where('subscription.price_kurus', 16900)
                ->where('subscription.price_tl', '169.00')
                ->where('last_subscription', null)
                ->where('quotas.products.used', 3)
                ->where('quotas.products.limit', 75)
                ->where('quotas.products.remaining', 72)
                ->where('quotas.products.unlimited', false)
                ->where('quotas.products.canCreate', true)
                ->where('quotas.categories.used', 2)
                ->where('quotas.categories.limit', 10)
                ->where('quotas.pages.used', 0)
                ->where('quotas.pages.limit', 0)
                ->where('pagesEnabled', false)
                ->where('entitlements.customFonts', false)
                ->where('entitlements.advancedColors', false)
                ->where('entitlements.removeBranding', false)
                ->where('entitlements.customThemeBuilder', false)
                ->where('entitlements.allowedThemes', ['minimal', 'cafe', 'premium'])
                ->where('storage.usedBytes', 0)
                ->where('storage.limitBytes', 250 * 1024 * 1024)
                ->has('plans', 6)
                ->has('subscription.starts_at')
                ->has('subscription.ends_at')
                ->has('subscription.remaining_days'));
    }

    public function test_plus_yearly_overview_marks_billing_cycle_and_theme_count(): void
    {
        $made = $this->makeBusiness('plusco');
        $this->activate($made, 'plus-yearly');

        $this->actingAs($made['owner'])
            ->get($this->overviewUrl('plusco'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('subscription/index')
                ->where('active', true)
                ->where('subscription.plan', 'plus')
                ->where('subscription.plan_slug', 'plus-yearly')
                ->where('subscription.cycle', 'yearly')
                ->where('subscription.price_kurus', 279000)
                ->where('subscription.price_tl', '2790.00')
                ->where('quotas.products.limit', 300)
                ->where('quotas.categories.limit', 30)
                ->where('quotas.pages.limit', 10)
                ->where('pagesEnabled', true)
                ->where('entitlements.customFonts', true)
                ->where('entitlements.advancedColors', true)
                ->where('entitlements.removeBranding', true)
                ->where('entitlements.customThemeBuilder', false)
                ->where('storage.limitBytes', 1024 * 1024 * 1024));
    }

    public function test_premium_overview_reports_unlimited_without_fake_caps(): void
    {
        $made = $this->makeBusiness('grand');
        $this->activate($made, 'premium-monthly');

        $this->actingAs($made['owner'])
            ->get($this->overviewUrl('grand'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('subscription/index')
                ->where('active', true)
                ->where('subscription.plan', 'premium')
                ->where('subscription.price_kurus', 49900)
                ->where('quotas.products.limit', null)
                ->where('quotas.products.remaining', null)
                ->where('quotas.products.unlimited', true)
                ->where('quotas.categories.limit', null)
                ->where('quotas.pages.limit', null)
                ->where('pagesEnabled', true)
                ->where('entitlements.customThemeBuilder', true)
                ->where('storage.limitBytes', 5 * 1024 * 1024 * 1024));
    }

    public function test_planless_overview_is_honest_about_missing_subscription(): void
    {
        $made = $this->makeBusiness('fresh');

        $this->actingAs($made['owner'])
            ->get($this->overviewUrl('fresh'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('subscription/index')
                ->where('active', false)
                ->where('legacy', false)
                ->where('subscription', null)
                ->where('last_subscription', null)
                ->where('quotas.products.limit', 0)
                ->where('quotas.categories.limit', 0)
                ->where('quotas.pages.limit', 0)
                ->where('pagesEnabled', false)
                ->where('entitlements.customFonts', false)
                ->where('entitlements.allowedThemes', [])
                ->where('storage.limitBytes', 0));
    }

    public function test_legacy_overview_grandfathers_without_assigning_a_plan(): void
    {
        config(['subscriptions.legacy_cutoff' => Carbon::now()->addDay()->toDateTimeString()]);

        $made = $this->makeBusiness('eski');

        $this->actingAs($made['owner'])
            ->get($this->overviewUrl('eski'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('subscription/index')
                ->where('active', false)
                ->where('legacy', true)
                ->where('subscription', null)
                ->where('quotas.products.limit', null)
                ->where('quotas.products.unlimited', true)
                ->where('entitlements.customFonts', true));
    }

    public function test_expired_overview_shows_history_without_renewal_affordance(): void
    {
        $made = $this->makeBusiness('suresi');
        $this->activate($made, 'plus-monthly');

        Subscription::query()
            ->where('subscriber_type', Tenant::class)
            ->where('subscriber_id', $made['tenant']->getKey())
            ->update(['ends_at' => Carbon::now()->subDay()]);

        $this->actingAs($made['owner'])
            ->get($this->overviewUrl('suresi'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('subscription/index')
                ->where('active', false)
                ->where('subscription', null)
                ->where('last_subscription.plan', 'plus')
                ->where('last_subscription.plan_slug', 'plus-monthly')
                ->where('last_subscription.cycle', 'monthly')
                ->has('last_subscription.starts_at')
                ->has('last_subscription.ends_at'));
    }

    public function test_json_contract_stays_unchanged_for_existing_consumers(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');

        $response = $this->actingAs($made['owner'])
            ->getJson($this->overviewUrl('acme'));

        $response->assertOk()
            ->assertJsonPath('active', true)
            ->assertJsonPath('subscription.plan', 'plus')
            ->assertJsonPath('subscription.plan_slug', 'plus-monthly')
            ->assertJsonMissingPath('quotas')
            ->assertJsonMissingPath('entitlements')
            ->assertJsonMissingPath('storage')
            ->assertJsonMissingPath('legacy')
            ->assertJsonMissingPath('last_subscription');
    }

    public function test_tenant_and_cycle_are_resolved_server_side_only(): void
    {
        $madeA = $this->makeBusiness('alpha');
        $madeB = $this->makeBusiness('beta');
        $this->activate($madeA, 'premium-yearly');

        // Foreign owner on beta's host is bounced to beta's login.
        $this->actingAs($madeA['owner'])
            ->get($this->overviewUrl('beta'))
            ->assertRedirect('http://beta.'.config('app.base_domain').'/yonetim/giris');

        // B's owner on B's host sees only B's (empty) state.
        $this->actingAs($madeB['owner'])
            ->get($this->overviewUrl('beta'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('subscription/index')
                ->where('active', false)
                ->where('subscription', null));
    }

    public function test_plan_change_is_not_available_through_first_activation(): void
    {
        config(['subscription.activation_mode' => 'simulated']);

        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');

        // The active subscription cannot be replaced via the
        // first-activation endpoint: no upgrade path exists here (Faz 10.4).
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'plus-monthly']
        )->assertStatus(422);

        $this->assertSame(1, Subscription::query()->count());
    }
}
