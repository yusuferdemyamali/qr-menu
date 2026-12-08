<?php

namespace Tests\Feature\Pages;

use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\ProcessSubscriptionExpiration;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Page feature gating (Faz 10.2 PAGES lane).
 *
 * Standard (pages_enabled=false) and planless tenants answer 403
 * FEATURE_NOT_AVAILABLE on page/block writes and 404 on published public
 * page URLs; existing rows are never deleted. The menu root at / is
 * unaffected. Plus/premium keep full public serving.
 */
class PageEntitlementTest extends TestCase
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

    private function insertPage(Tenant $tenant, string $slug, bool $published = true): Page
    {
        $tenant->makeCurrent();

        try {
            return Page::query()->create([
                'title' => 'Sayfa '.$slug,
                'slug' => $slug,
                'is_published' => $published,
                'show_in_navigation' => true,
            ]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_standard_plan_cannot_create_page(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');

        $response = $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/sayfalar'),
            ['title' => 'Hakkımızda', 'slug' => 'hakkimizda', 'is_published' => true]
        );

        $response->assertStatus(403);
        $response->assertJsonPath('code', 'FEATURE_NOT_AVAILABLE');

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Page::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_planless_tenant_cannot_create_page(): void
    {
        $made = $this->makeBusiness('acme');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/sayfalar'),
            ['title' => 'Hakkımızda', 'slug' => 'hakkimizda']
        )->assertStatus(403)->assertJsonPath('code', 'FEATURE_NOT_AVAILABLE');
    }

    public function test_standard_plan_cannot_create_or_update_block(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $page = $this->insertPage($made['tenant'], 'hakkimizda');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/sayfalar/'.$page->getKey().'/bloklar'),
            ['type' => 'heading', 'data' => ['text' => 'Merhaba', 'level' => 2]]
        )->assertStatus(403)->assertJsonPath('code', 'FEATURE_NOT_AVAILABLE');

        // A directly-inserted block still cannot be edited while standard:
        // the update path carries the same feature gate.
        $block = $this->insertBlock($made['tenant'], $page);

        $this->actingAs($made['owner'])->patchJson(
            $this->tenantHost('acme', '/yonetim/sayfalar/'.$page->getKey().'/bloklar/'.$block->getKey()),
            ['data' => ['text' => 'Yeni metin']]
        )->assertStatus(403)->assertJsonPath('code', 'FEATURE_NOT_AVAILABLE');
    }

    public function test_standard_public_page_answers_404_but_menu_root_renders(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $this->insertPage($made['tenant'], 'hakkimizda');

        // Published row exists, but without the feature it is not public.
        $this->get($this->tenantHost('acme', '/hakkimizda'))->assertStatus(404);

        // The main menu at / is never a CMS page and stays reachable.
        $menu = $this->get($this->tenantHost('acme', '/'));
        $menu->assertOk();

        $this->assertSame([], $menu->viewData('navigation'));
    }

    public function test_plus_plan_keeps_public_serving(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');
        $this->insertPage($made['tenant'], 'hakkimizda');

        $this->get($this->tenantHost('acme', '/hakkimizda'))->assertOk();

        $menu = $this->get($this->tenantHost('acme', '/'));
        $menu->assertOk();
        $slugs = array_column($menu->viewData('navigation'), 'slug');
        $this->assertContains('hakkimizda', $slugs);
    }

    private function insertBlock(Tenant $tenant, Page $page): PageBlock
    {
        $tenant->makeCurrent();

        try {
            $block = new PageBlock;
            $block->forceFill([
                'page_id' => $page->getKey(),
                'type' => 'text',
                'data' => ['text' => 'Selam'],
                'sort_order' => 0,
            ]);
            $block->save();

            return $block;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_standard_plan_cannot_update_or_reorder_page_but_can_delete(): void
    {
        // Faz 10.4 §8: unentitled tenants keep their rows; edits, publish
        // changes and reorders are blocked (403), deletion stays allowed
        // as safe cleanup.
        $made = $this->makeBusiness('stdpage');
        $this->activate($made, 'plus-monthly');
        $page = $this->insertPage($made['tenant'], 'hakkimizda', true);

        // Downgrade to standard via scheduled change + scheduler.
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly']
        )->assertCreated();

        $active = app(SubscriptionService::class)->activeFor($made['tenant']->fresh());
        $this->travelTo($active->ends_at->copy()->addMinute());
        app(ProcessSubscriptionExpiration::class)->handleTenant($made['tenant']->fresh());

        $url = $this->tenantHost($made['tenant'], '/yonetim/sayfalar/'.$page->getKey());

        $this->actingAs($made['owner'])->patchJson($url, [
            'title' => 'Yeni Başlık',
            'slug' => 'hakkimizda',
            'is_published' => true,
        ])->assertForbidden();

        $this->actingAs($made['owner'])->patchJson($this->tenantHost($made['tenant'], '/yonetim/sayfalar/siralama'), [
            'ids' => [$page->getKey()],
        ])->assertForbidden();

        // Row preserved, then deletable.
        $this->assertNotNull(Page::query()->withoutGlobalScopes()->whereKey($page->getKey())->first());
        $this->actingAs($made['owner'])->delete($url)->assertRedirect();
        $this->assertNull(Page::query()->withoutGlobalScopes()->whereKey($page->getKey())->first());
    }
}
