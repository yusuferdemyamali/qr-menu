<?php

declare(strict_types=1);

namespace Tests\Feature\PlatformAdmin;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantUrl;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

class AdminBusinessTest extends TestCase
{
    use MakesTenantRequests;

    private function adminListUrl(): string
    {
        return $this->baseHost().'/admin';
    }

    private function adminDetailUrl(int|string $id): string
    {
        return $this->baseHost().'/admin/isletmeler/'.$id;
    }

    private function adminStatusUrl(int|string $id): string
    {
        return $this->baseHost().'/admin/isletmeler/'.$id.'/durum';
    }

    /**
     * @return array{admin: User, password: string}
     */
    private function makeAdmin(string $email = 'admin@test.invalid'): array
    {
        $admin = User::factory()->platformAdmin()->create(['email' => $email]);
        $admin->update(['password' => 'yonetici-sifre-123']);

        return ['admin' => $admin->fresh(), 'password' => 'yonetici-sifre-123'];
    }

    public function test_empty_list_renders_index_with_empty_businesses(): void
    {
        $admin = $this->makeAdmin()['admin'];

        $list = $this->actingAs($admin)->get($this->adminListUrl())->assertOk();
        $list->assertInertia(fn ($page) => $page
            ->component('admin/businesses/index')
            ->where('admin.email', 'admin@test.invalid')
            ->where('businesses', []));
        $list->assertDontSee('owner@', false);
    }

    public function test_list_renders_locked_index_contract_in_id_order(): void
    {
        $this->makeBusiness('acme');
        $this->makeBusiness('bcafe');
        $admin = $this->makeAdmin()['admin'];

        $list = $this->actingAs($admin)->get($this->adminListUrl())->assertOk();
        $list->assertInertia(fn ($page) => $page
            ->component('admin/businesses/index')
            ->where('admin.email', 'admin@test.invalid')
            ->has('admin.name')
            ->where('businesses.0.slug', 'acme')
            ->where('businesses.1.slug', 'bcafe')
            ->where('businesses.0.is_active', true)
            ->has('businesses.0.id')
            ->has('businesses.0.name')
            ->has('businesses.0.created_at'));
    }

    public function test_detail_renders_locked_show_contract_with_public_url(): void
    {
        $made = $this->makeBusiness('acme');
        $admin = $this->makeAdmin()['admin'];
        $id = $made['tenant']->getKey();

        $expectedUrl = TenantUrl::to($made['tenant'], '/');

        $detail = $this->actingAs($admin)->get($this->adminDetailUrl($id))->assertOk();
        $detail->assertInertia(fn ($page) => $page
            ->component('admin/businesses/show')
            ->where('business.slug', 'acme')
            ->where('business.id', $id)
            ->where('business.public_url', $expectedUrl)
            ->where('business.is_active', true)
            ->has('admin.email'));
    }

    public function test_unknown_and_non_numeric_ids_404_for_admins(): void
    {
        $admin = $this->makeAdmin()['admin'];

        $this->actingAs($admin)->get($this->adminDetailUrl('abc'))->assertNotFound();
        $this->actingAs($admin)->get($this->adminDetailUrl(999999))->assertNotFound();
        $this->actingAs($admin)->patch($this->adminStatusUrl(999999), ['is_active' => false])->assertNotFound();
    }

    public function test_status_toggle_deactivates_and_reactivates_with_303_and_flash(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');
        $admin = $this->makeAdmin()['admin'];
        $idA = $madeA['tenant']->getKey();

        $this->actingAs($admin)->patch($this->adminStatusUrl($idA), ['is_active' => false])
            ->assertStatus(303)
            ->assertRedirect($this->adminDetailUrl($idA));

        $this->assertFalse($madeA['tenant']->fresh()->is_active);
        $this->assertTrue($madeB['tenant']->fresh()->is_active);

        $follow = $this->actingAs($admin)->get($this->adminDetailUrl($idA))->assertOk();
        $follow->assertInertia(fn ($page) => $page
            ->where('business.is_active', false));

        $this->actingAs($admin)->patch($this->adminStatusUrl($idA), ['is_active' => true])
            ->assertStatus(303)
            ->assertRedirect($this->adminDetailUrl($idA));

        $this->assertTrue($madeA['tenant']->fresh()->is_active);
    }

    public function test_status_rejects_missing_non_boolean_and_extra_fields_with_422(): void
    {
        $made = $this->makeBusiness('acme');
        $admin = $this->makeAdmin('status-admin@test.invalid')['admin'];
        $id = $made['tenant']->getKey();
        $beforeName = $made['tenant']->fresh()->name;

        $this->actingAs($admin)->patch($this->adminStatusUrl($id), [
            'is_active' => false,
            'name' => 'Hacked',
            'slug' => 'hacked',
        ])->assertStatus(422);

        $this->actingAs($admin)->patch($this->adminStatusUrl($id), ['is_active' => 'evet'])
            ->assertStatus(422);

        $this->actingAs($admin)->patch($this->adminStatusUrl($id), [])
            ->assertStatus(422);

        $fresh = $made['tenant']->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertSame($beforeName, $fresh->name);
        $this->assertSame('acme', $fresh->slug);
    }

    public function test_reactivation_preserves_content_and_sibling_is_untouched(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');
        $admin = $this->makeAdmin()['admin'];
        $idA = $madeA['tenant']->getKey();

        $madeA['tenant']->makeCurrent();

        try {
            $category = Category::query()->create([
                'name' => 'Kahvaltı',
                'sort_order' => 0,
                'is_visible' => true,
            ]);
            Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Menemen',
                'price' => '99.99',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ]);
        } finally {
            Tenant::forgetCurrent();
        }

        $this->actingAs($admin)->patch($this->adminStatusUrl($idA), ['is_active' => false])
            ->assertStatus(303);
        $this->assertFalse($madeA['tenant']->fresh()->is_active);

        $this->actingAs($admin)->patch($this->adminStatusUrl($idA), ['is_active' => true])
            ->assertStatus(303);
        $this->assertTrue($madeA['tenant']->fresh()->is_active);

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertSame(1, $madeA['tenant']->categories()->count());
            $this->assertSame(1, $madeA['tenant']->products()->count());
        } finally {
            Tenant::forgetCurrent();
        }
        $this->assertTrue($madeB['tenant']->fresh()->is_active);
    }
}
