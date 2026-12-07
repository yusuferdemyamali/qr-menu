<?php

declare(strict_types=1);

namespace Tests\Feature\Menu;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/*
 * Faz 10.2 MENU lane: category quota enforcement on the store endpoint.
 *
 * Standard allows 10 categories, plus 30, premium unlimited. Over-limit
 * stores are denied by QuotaExceededException (Turkish message, e.g.
 * "10 kategori"); update/reorder never consume quota; hard deletes free
 * quota immediately.
 */
class CategoryQuotaTest extends TestCase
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

    private function categoriesUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/menu/kategoriler');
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

    private function categoryCount(Tenant $tenant): int
    {
        $tenant->makeCurrent();

        try {
            return Category::query()->count();
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_standard_10th_store_ok_11th_denied(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();

        for ($i = 1; $i <= 9; $i++) {
            $this->ownedCategory($tenant, 'K'.$i);
        }

        $this->actingAs($made['owner'])
            ->post($this->categoriesUrl('acme'), ['name' => 'K10'])
            ->assertStatus(303);

        $this->assertSame(10, $this->categoryCount($tenant->fresh()));

        $response = $this->actingAs($made['owner'])
            ->postJson($this->categoriesUrl('acme'), ['name' => 'K11']);

        $response->assertStatus(422);
        $response->assertJsonPath('code', 'QUOTA_EXCEEDED');
        $response->assertJsonPath('meta.resource', 'categories');
        $response->assertJsonPath('meta.limit', 10);
        $this->assertStringContainsString('10 kategori', (string) $response->json('message'));

        $this->assertSame(10, $this->categoryCount($tenant->fresh()));

        // Inertia form posts get the redirect-back variant with errors.
        $this->actingAs($made['owner'])
            ->post($this->categoriesUrl('acme'), ['name' => 'K11'])
            ->assertSessionHasErrors(['categories']);
    }

    public function test_plus_30_ok_31st_denied(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');
        $tenant = $made['tenant']->fresh();

        for ($i = 1; $i <= 30; $i++) {
            $this->ownedCategory($tenant, 'K'.$i);
        }

        $response = $this->actingAs($made['owner'])
            ->postJson($this->categoriesUrl('acme'), ['name' => 'K31']);

        $response->assertStatus(422);
        $response->assertJsonPath('code', 'QUOTA_EXCEEDED');
        $this->assertStringContainsString('30 kategori', (string) $response->json('message'));
        $this->assertSame(30, $this->categoryCount($tenant->fresh()));
    }

    public function test_premium_categories_unlimited(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'premium-monthly');
        $tenant = $made['tenant']->fresh();

        // Past the standard ceiling; must still succeed on premium.
        for ($i = 1; $i <= 12; $i++) {
            $this->ownedCategory($tenant, 'K'.$i);
        }

        $this->actingAs($made['owner'])
            ->post($this->categoriesUrl('acme'), ['name' => 'K13'])
            ->assertStatus(303);

        $this->get($this->tenantHost('acme', '/yonetim/menu'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('quotas.categories.used', 13)
                ->where('quotas.categories.limit', null)
                ->where('quotas.categories.remaining', null)
                ->where('quotas.categories.unlimited', true)
                ->where('quotas.categories.canCreate', true));
    }

    public function test_delete_frees_category_quota(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();

        $first = $this->ownedCategory($tenant, 'K1');
        for ($i = 2; $i <= 10; $i++) {
            $this->ownedCategory($tenant, 'K'.$i);
        }

        $this->actingAs($made['owner'])
            ->postJson($this->categoriesUrl('acme'), ['name' => 'K11'])
            ->assertStatus(422);

        $this->actingAs($made['owner'])
            ->delete($this->tenantHost('acme', '/yonetim/menu/kategoriler/'.$first->getKey()))
            ->assertStatus(303);

        $this->assertSame(9, $this->categoryCount($tenant->fresh()));

        $this->actingAs($made['owner'])
            ->post($this->categoriesUrl('acme'), ['name' => 'K11'])
            ->assertStatus(303);

        $this->assertSame(10, $this->categoryCount($tenant->fresh()));
    }

    public function test_update_and_reorder_work_at_limit(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();

        $ids = [];
        for ($i = 1; $i <= 10; $i++) {
            $ids[] = (int) $this->ownedCategory($tenant, 'K'.$i)->getKey();
        }

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/menu/kategoriler/'.$ids[0]), ['name' => 'Güncellenmiş'])
            ->assertStatus(303);

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/menu/kategoriler/siralama'), [
                'ids' => array_reverse($ids),
            ])
            ->assertStatus(303);

        $this->assertSame(10, $this->categoryCount($tenant->fresh()));
    }

    public function test_cross_tenant_owner_cannot_store_category(): void
    {
        $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        $this->actingAs($madeB['owner'])
            ->post($this->categoriesUrl('acme'), ['name' => 'Sızma'])
            ->assertRedirect($login);

        $this->assertSame(0, $this->categoryCount(Tenant::query()->where('slug', 'acme')->firstOrFail()));
        $this->assertSame(0, $this->categoryCount(Tenant::query()->where('slug', 'bcafe')->firstOrFail()));
    }
}
