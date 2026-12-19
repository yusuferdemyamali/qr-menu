<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Contracts\StorageUsageProvider;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Exceptions\FeatureNotAvailableException;
use App\Modules\Subscriptions\Exceptions\QuotaExceededException;
use App\Modules\Subscriptions\Services\DbStorageUsage;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Quota counts and enforcement (Faz 10.2 CORE).
 *
 * Limits: standard 75 products / 10 categories / 0 pages / 250MB, plus
 * 300/30/10/1GB, premium unlimited/.../5GB. Every row counts (hidden,
 * unavailable, drafts); hard deletes free quota. Storage is metered
 * through the provider contract (mocked here, never R2).
 */
class QuotaServiceTest extends TestCase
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

    private function quotas(): QuotaService
    {
        return app(QuotaService::class);
    }

    /**
     * @param  array{tenant: Tenant}  $made
     */
    private function activate(array $made, string $planSlug): void
    {
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), $planSlug);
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function ownedProduct(Tenant $tenant, Category $category, array $overrides = []): Product
    {
        $tenant->makeCurrent();

        try {
            return Product::query()->create(array_merge([
                'category_id' => $category->getKey(),
                'name' => 'Ürün '.uniqid(),
                'price' => '9.99',
            ], $overrides));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function ownedPage(Tenant $tenant, string $slug, bool $published = true): Page
    {
        $tenant->makeCurrent();

        try {
            return Page::query()->create([
                'title' => 'Sayfa '.$slug,
                'slug' => $slug,
                'is_published' => $published,
            ]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_catalog_limits_are_exposed_per_package(): void
    {
        $standard = $this->makeBusiness('acme');
        $plus = $this->makeBusiness('bcafe');
        $premium = $this->makeBusiness('cdukk');
        $this->activate($standard, 'standard-monthly');
        $this->activate($plus, 'plus-monthly');
        $this->activate($premium, 'premium-monthly');

        $q = $this->quotas();
        $s = $standard['tenant']->fresh();
        $p = $plus['tenant']->fresh();
        $r = $premium['tenant']->fresh();

        $this->assertSame(75, $q->limit($s, ResourceKey::Products));
        $this->assertSame(10, $q->limit($s, ResourceKey::Categories));
        $this->assertSame(0, $q->limit($s, ResourceKey::Pages));
        $this->assertSame(250 * 1024 * 1024, $q->limit($s, ResourceKey::StorageBytes));

        $this->assertSame(300, $q->limit($p, ResourceKey::Products));
        $this->assertSame(30, $q->limit($p, ResourceKey::Categories));
        $this->assertSame(10, $q->limit($p, ResourceKey::Pages));
        $this->assertSame(1024 * 1024 * 1024, $q->limit($p, ResourceKey::StorageBytes));

        $this->assertNull($q->limit($r, ResourceKey::Products));
        $this->assertNull($q->limit($r, ResourceKey::Categories));
        $this->assertNull($q->limit($r, ResourceKey::Pages));
        $this->assertSame(5 * 1024 * 1024 * 1024, $q->limit($r, ResourceKey::StorageBytes));

        $this->assertTrue($q->unlimited($r, ResourceKey::Products));
        $this->assertFalse($q->unlimited($s, ResourceKey::Products));
        $this->assertNull($q->remaining($r, ResourceKey::Products));
    }

    public function test_standard_product_quota_75_then_denied(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $q = $this->quotas();

        $categories = [
            $this->ownedCategory($tenant, 'K1'),
            $this->ownedCategory($tenant, 'K2'),
            $this->ownedCategory($tenant, 'K3'),
        ];

        for ($i = 0; $i < 75; $i++) {
            $this->ownedProduct($tenant, $categories[$i % 3]);
        }

        $tenant = $tenant->fresh();

        $this->assertSame(75, $q->usage($tenant, ResourceKey::Products));
        $this->assertSame(0, $q->remaining($tenant, ResourceKey::Products));
        $this->assertFalse($q->canCreate($tenant, ResourceKey::Products));

        try {
            $q->assertCanCreate($tenant, ResourceKey::Products);
            $this->fail('Expected QuotaExceededException.');
        } catch (QuotaExceededException $e) {
            $this->assertSame('QUOTA_EXCEEDED', $e->errorCode());
            $this->assertSame(ResourceKey::Products, $e->resource);
            $this->assertSame(75, $e->currentUsage);
            $this->assertSame(75, $e->limit);
            $this->assertSame(0, $e->remaining());
            $this->assertSame('standard', $e->requiredPlan);
            $this->assertStringContainsString('75', $e->getMessage());
            $this->assertSame(
                ['resource', 'current_usage', 'limit', 'remaining', 'required_plan'],
                array_keys($e->payload())
            );
        }
    }

    public function test_eleventh_category_on_standard_is_denied(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $q = $this->quotas();

        for ($i = 1; $i <= 10; $i++) {
            $this->ownedCategory($tenant, 'K'.$i);
        }

        $tenant = $tenant->fresh();

        $this->assertSame(10, $q->usage($tenant, ResourceKey::Categories));
        $this->assertFalse($q->canCreate($tenant, ResourceKey::Categories));
        $this->assertTrue($q->canCreate($tenant, ResourceKey::Products));

        $this->expectException(QuotaExceededException::class);
        $q->assertCanCreate($tenant, ResourceKey::Categories);
    }

    public function test_delete_frees_quota(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $q = $this->quotas();

        $cats = [];
        for ($i = 1; $i <= 10; $i++) {
            $cats[] = $this->ownedCategory($tenant, 'K'.$i);
        }

        $tenant = $tenant->fresh();
        $this->assertFalse($q->canCreate($tenant, ResourceKey::Categories));

        $tenant->makeCurrent();
        try {
            $cats[0]->fresh()->delete();
        } finally {
            Tenant::forgetCurrent();
        }

        $tenant = $tenant->fresh();
        $this->assertSame(9, $q->usage($tenant, ResourceKey::Categories));
        $this->assertSame(1, $q->remaining($tenant, ResourceKey::Categories));
        $this->assertTrue($q->canCreate($tenant, ResourceKey::Categories));
        $q->assertCanCreate($tenant, ResourceKey::Categories);
    }

    public function test_hidden_and_unavailable_rows_still_count(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $q = $this->quotas();

        $cat = $this->ownedCategory($tenant, 'Gizli');
        $this->ownedProduct($tenant, $cat, ['is_visible' => false]);
        $this->ownedProduct($tenant, $cat, ['is_available' => false]);
        $this->ownedProduct($tenant, $cat, ['is_visible' => false, 'is_available' => false]);

        $tenant = $tenant->fresh();
        $this->assertSame(3, $q->usage($tenant, ResourceKey::Products));
        $this->assertSame(72, $q->remaining($tenant, ResourceKey::Products));
    }

    public function test_draft_pages_count_and_standard_has_zero(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');
        $tenant = $made['tenant']->fresh();
        $q = $this->quotas();

        $this->ownedPage($tenant, 'acik', true);
        $this->ownedPage($tenant, 'taslak', false);

        $tenant = $tenant->fresh();
        $this->assertSame(2, $q->usage($tenant, ResourceKey::Pages));
        $this->assertSame(8, $q->remaining($tenant, ResourceKey::Pages));

        $std = $this->makeBusiness('stdukk');
        $this->activate($std, 'standard-monthly');
        $stdTenant = $std['tenant']->fresh();

        $this->assertSame(0, $q->usage($stdTenant, ResourceKey::Pages));
        $this->assertFalse($q->canCreate($stdTenant, ResourceKey::Pages));
    }

    public function test_planless_tenant_is_denied_with_zero_limits(): void
    {
        $made = $this->makeBusiness('acme');
        $tenant = $made['tenant']->fresh();
        $q = $this->quotas();

        foreach ([ResourceKey::Products, ResourceKey::Categories, ResourceKey::Pages, ResourceKey::StorageBytes] as $resource) {
            $this->assertSame(0, $q->limit($tenant, $resource));
            $this->assertFalse($q->canCreate($tenant, $resource));
        }

        try {
            $q->assertCanCreate($tenant, ResourceKey::Products);
            $this->fail('Expected QuotaExceededException.');
        } catch (QuotaExceededException $e) {
            $this->assertNull($e->requiredPlan);
            $this->assertSame(0, $e->limit);
            $this->assertSame(0, $e->remaining());
        }
    }

    public function test_expired_subscription_loses_quota_rights(): void
    {
        $made = $this->makeBusiness('acme');

        $this->travelTo(Carbon::parse('2024-01-10 10:00:00'));
        $this->activate($made, 'premium-yearly');
        $this->travelBack();

        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));
        $tenant = $made['tenant']->fresh();
        $q = $this->quotas();

        $this->assertSame(0, $q->limit($tenant, ResourceKey::Products));
        $this->assertFalse($q->canCreate($tenant, ResourceKey::Products));
        $this->travelBack();
    }

    public function test_monthly_and_yearly_of_same_package_agree(): void
    {
        $monthly = $this->makeBusiness('acme');
        $yearly = $this->makeBusiness('bcafe');
        $this->activate($monthly, 'plus-monthly');
        $this->activate($yearly, 'plus-yearly');

        $q = $this->quotas();
        $m = $monthly['tenant']->fresh();
        $y = $yearly['tenant']->fresh();

        foreach (ResourceKey::cases() as $resource) {
            $this->assertSame($q->limit($m, $resource), $q->limit($y, $resource), $resource->value);
            $this->assertSame($q->usage($m, $resource), $q->usage($y, $resource), $resource->value);
        }
    }

    public function test_counts_are_per_tenant(): void
    {
        $a = $this->makeBusiness('acme');
        $b = $this->makeBusiness('bcafe');
        $this->activate($a, 'standard-monthly');
        $this->activate($b, 'standard-monthly');

        $tenantA = $a['tenant']->fresh();
        $tenantB = $b['tenant']->fresh();
        $q = $this->quotas();

        for ($i = 1; $i <= 10; $i++) {
            $this->ownedCategory($tenantA, 'A'.$i);
        }

        $tenantA = $tenantA->fresh();
        $tenantB = $tenantB->fresh();

        $this->assertSame(10, $q->usage($tenantA, ResourceKey::Categories));
        $this->assertSame(0, $q->usage($tenantB, ResourceKey::Categories));
        $this->assertFalse($q->canCreate($tenantA, ResourceKey::Categories));
        $this->assertTrue($q->canCreate($tenantB, ResourceKey::Categories));
    }

    public function test_storage_uses_the_bound_provider(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();

        $this->app->bind(StorageUsageProvider::class, fn (): StorageUsageProvider => new class implements StorageUsageProvider
        {
            public function bytesFor(Tenant $tenant): int
            {
                return 100;
            }
        });

        $q = $this->quotas();

        $this->assertSame(100, $q->usage($tenant, ResourceKey::StorageBytes));
        $this->assertSame(250 * 1024 * 1024 - 100, $q->remaining($tenant, ResourceKey::StorageBytes));
        $this->assertTrue($q->canCreate($tenant, ResourceKey::StorageBytes));
    }

    public function test_db_storage_usage_sums_tenant_media_ledger(): void
    {
        $a = $this->makeBusiness('acme');
        $b = $this->makeBusiness('bcafe');

        DB::table('tenant_media')->insert([
            ['tenant_id' => $a['tenant']->getKey(), 'path' => 'acme/a.jpg', 'bytes' => 1024],
            ['tenant_id' => $a['tenant']->getKey(), 'path' => 'acme/b.jpg', 'bytes' => 2048],
            ['tenant_id' => $b['tenant']->getKey(), 'path' => 'bcafe/a.jpg', 'bytes' => 512],
        ]);

        $meter = app(DbStorageUsage::class);

        $this->assertSame(3072, $meter->bytesFor($a['tenant']->fresh()));
        $this->assertSame(512, $meter->bytesFor($b['tenant']->fresh()));
    }

    public function test_quota_exception_renders_422_json(): void
    {
        $e = new QuotaExceededException(ResourceKey::Products, 75, 75, 'standard');
        $request = Request::create('/yonetim/menu/urunler', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $response = $e->render($request);

        $this->assertSame(422, $response->getStatusCode());

        /** @var array{message: string, code: string, errors: array<string, list<string>>, meta: array<string, mixed>} $json */
        $json = json_decode((string) $response->getContent(), true);

        $this->assertSame('QUOTA_EXCEEDED', $json['code']);
        $this->assertSame('products', $json['meta']['resource']);
        $this->assertSame(75, $json['meta']['current_usage']);
        $this->assertSame(75, $json['meta']['limit']);
        $this->assertSame(0, $json['meta']['remaining']);
        $this->assertSame('standard', $json['meta']['required_plan']);
        $this->assertArrayHasKey('products', $json['errors']);
    }

    public function test_quota_exception_redirects_back_with_errors_for_inertia(): void
    {
        $e = new QuotaExceededException(ResourceKey::Categories, 10, 10, 'standard');
        $request = Request::create(
            'http://acme.qrmenu.localhost/yonetim/menu/kategoriler',
            'POST',
            [],
            [],
            [],
            ['HTTP_REFERER' => 'http://acme.qrmenu.localhost/yonetim/menu']
        );
        $request->setLaravelSession($this->app['session']->driver());
        $this->app->instance('request', $request);

        $response = $e->render($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('/yonetim/menu', (string) $response->headers->get('Location'));
    }

    public function test_feature_denial_renders_403_json_with_reused_codes(): void
    {
        $required = FeatureNotAvailableException::subscriptionRequired('custom_fonts');
        $expired = FeatureNotAvailableException::subscriptionExpired('custom_fonts', 'plus');
        $denied = FeatureNotAvailableException::forFeature(FeatureKey::CustomFonts, 'plus');

        $this->assertSame('SUBSCRIPTION_REQUIRED', $required->errorCode);
        $this->assertSame('SUBSCRIPTION_EXPIRED', $expired->errorCode);
        $this->assertSame('FEATURE_NOT_AVAILABLE', $denied->errorCode);

        $request = Request::create('/yonetim/gorunum', 'PATCH', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $response = $denied->render($request);

        $this->assertSame(403, $response->getStatusCode());

        /** @var array{code: string, meta: array{feature: string, required_plan: string}} $json */
        $json = json_decode((string) $response->getContent(), true);

        $this->assertSame('FEATURE_NOT_AVAILABLE', $json['code']);
        $this->assertSame('custom_fonts', $json['meta']['feature']);
        $this->assertSame('plus', $json['meta']['required_plan']);
    }

    public function test_can_create_rejects_non_positive_counts(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'premium-monthly');
        $tenant = $made['tenant']->fresh();

        $this->expectException(\InvalidArgumentException::class);
        $this->quotas()->canCreate($tenant, ResourceKey::Products, 0);
    }
}
