<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\MenuvillaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Demo seed lane (TEST-ONLY, no app/config/db/routes changes).
 *
 * Covers ONLY the menuvilla:demo contract:
 *   1. Idempotency: running the seeder twice creates no duplicates and
 *      converges to the same counts.
 *   2. Scoping: a pre-existing real tenant is never touched.
 *   3. Production guard: APP_ENV=production refuses without --force and
 *      proceeds with --force.
 *
 * Safety: everything runs against qrmenu_test only (Tests\TestCase guards).
 */
class MenuvillaDemoSeedTest extends TestCase
{
    use RefreshDatabase;

    private function counts(): array
    {
        return [
            'tenants' => Tenant::query()->count(),
            'categories' => Category::query()->count(),
            'products' => Product::query()->count(),
            'pages' => Page::query()->count(),
            'blocks' => PageBlock::query()->count(),
        ];
    }

    public function test_demo_command_seeds_and_is_idempotent(): void
    {
        $this->artisan('menuvilla:demo')->assertSuccessful();

        $tenant = Tenant::query()->where('slug', MenuvillaDemoSeeder::DEMO_SLUG)->first();
        $this->assertNotNull($tenant);
        $this->assertSame('cafe', $tenant->getAttribute('theme_key'));
        $this->assertTrue((bool) $tenant->getAttribute('is_active'));

        $tenantId = (int) $tenant->getKey();
        $tenant->makeCurrent();

        try {
            $this->assertSame(3, Category::query()->where('tenant_id', $tenantId)->count());
            $this->assertSame(6, Product::query()->where('tenant_id', $tenantId)->count());
            $this->assertSame(2, Page::query()->where('tenant_id', $tenantId)->count());
            $this->assertSame(4, PageBlock::query()->where('tenant_id', $tenantId)->count());

            // Every product carries a bilingual description; no user was created.
            $this->assertSame(0, Product::query()->where('tenant_id', $tenantId)->whereNull('description')->count());
            $this->assertSame(
                0,
                User::query()->where('tenant_id', $tenantId)->count()
            );
        } finally {
            TenantContext::forget();
        }

        $first = $this->counts();

        $this->artisan('menuvilla:demo')->assertSuccessful();

        $this->assertSame($first, $this->counts());
        $this->assertSame(1, Tenant::query()->where('slug', MenuvillaDemoSeeder::DEMO_SLUG)->count());
    }

    public function test_demo_seed_never_touches_real_tenants(): void
    {
        $real = Tenant::factory()->create(['slug' => 'real-kebapcisi', 'name' => 'Real Kebapçısı']);
        $real->makeCurrent();
        $realCategory = Category::factory()->create([
            'tenant_id' => $real->getKey(),
            'name' => 'Kebaplar',
        ]);
        TenantContext::forget();
        $before = [
            'name' => $real->getAttribute('name'),
            'category' => $realCategory->getAttribute('name'),
            'categoryCount' => Category::query()->where('tenant_id', $real->getKey())->count(),
        ];

        $this->artisan('menuvilla:demo')->assertSuccessful();
        $this->artisan('menuvilla:demo')->assertSuccessful();

        $real->refresh();
        $this->assertSame($before['name'], $real->getAttribute('name'));
        $this->assertSame($before['categoryCount'], Category::query()->where('tenant_id', $real->getKey())->count());
        $this->assertSame($before['category'], $realCategory->fresh()->getAttribute('name'));
        $this->assertSame(0, Product::query()->where('tenant_id', $real->getKey())->count());
    }

    public function test_demo_command_refuses_production_without_force(): void
    {
        $previous = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('menuvilla:demo')->assertFailed();
            $this->assertSame(0, Tenant::query()->where('slug', MenuvillaDemoSeeder::DEMO_SLUG)->count());

            $this->artisan('menuvilla:demo', ['--force' => true])->assertSuccessful();
            $this->assertSame(1, Tenant::query()->where('slug', MenuvillaDemoSeeder::DEMO_SLUG)->count());
        } finally {
            $this->app['env'] = $previous;
        }
    }
}
