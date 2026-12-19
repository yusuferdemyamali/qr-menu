<?php

namespace Tests\Feature\Pages;

use App\Models\User;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\PageNavigationReader;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

class PageManagementTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    private function listUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/sayfalar');
    }

    private function pageUrl(string $slug, Page $page): string
    {
        return $this->tenantHost($slug, '/yonetim/sayfalar/'.$page->getKey());
    }

    private function publicUrl(string $slug, string $pageSlug): string
    {
        return $this->tenantHost($slug, '/'.$pageSlug);
    }

    /**
     * Run a DB read inside the tenant context (BelongsToTenant fails
     * closed without one, so bare queries in tests would see nothing).
     *
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function scoped(array $made, callable $callback): mixed
    {
        $made['tenant']->makeCurrent();

        try {
            return $callback();
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     * @param  array<string, mixed>  $extra
     */
    private function createPage(array $made, array $extra = []): Page
    {
        $made['tenant']->makeCurrent();

        try {
            return Page::query()->create(array_merge([
                'title' => 'Hakkımızda',
                'slug' => 'hakkimizda',
            ], $extra));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_store_honors_string_sort_order_from_multipart_bodies(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])->post($this->listUrl('acme'), [
            'title' => 'Sıralı',
            'slug' => 'sirali',
            'sort_order' => '7',
        ])->assertStatus(303);

        $page = $this->scoped($made, fn () => Page::query()->where('slug', 'sirali')->firstOrFail());

        $this->assertSame(7, (int) $page->getAttribute('sort_order'));
    }

    public function test_guest_and_foreign_owner_cannot_open_pages(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        $this->get($this->listUrl('acme'))->assertRedirect($login);
        $this->actingAs($madeB['owner'])->get($this->listUrl('acme'))->assertRedirect($login);
    }

    public function test_index_renders_contract_props(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPage($made);

        $this->actingAs($made['owner'])->get($this->listUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pages/index')
                ->where('tenant.slug', 'acme')
                ->where('owner.email', 'owner@acme.test')
                ->has('pages', 1)
                ->where('pages.0.slug', 'hakkimizda')
                ->where('pages.0.blocks_count', 0));
    }

    public function test_store_creates_unpublished_draft_and_redirects_to_edit(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $response = $this->actingAs($made['owner'])->post($this->listUrl('acme'), [
            'title' => 'İletişim',
            'slug' => 'iletisim',
        ]);

        $page = $this->scoped($made, fn () => Page::query()->where('slug', 'iletisim')->firstOrFail());

        $response->assertStatus(303)
            ->assertRedirect($this->pageUrl('acme', $page))
            ->assertSessionHas('status');

        $this->assertSame('İletişim', $page->getAttribute('title'));
        $this->assertFalse((bool) $page->getAttribute('is_published'));
        $this->assertFalse((bool) $page->getAttribute('show_in_navigation'));
    }

    public function test_store_rejects_reserved_slugs(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        foreach (['yonetim', 'medya', 'giris', 'kayit', 'menu', 'siralama', 'up'] as $slug) {
            $this->actingAs($made['owner'])->post($this->listUrl('acme'), [
                'title' => 'X',
                'slug' => $slug,
            ])->assertSessionHasErrors('slug');
        }

        $this->assertSame(0, $this->scoped($made, fn () => Page::query()->count()));
    }

    public function test_store_rejects_client_owned_and_unknown_keys(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])->post($this->listUrl('acme'), [
            'title' => 'X',
            'slug' => 'gecerli',
            'tenant_id' => 999,
        ])->assertSessionHasErrors('tenant_id');

        $this->actingAs($made['owner'])->post($this->listUrl('acme'), [
            'title' => 'X',
            'slug' => 'gecerli',
            'path' => '/x',
        ])->assertSessionHasErrors('path');

        $this->actingAs($made['owner'])->post($this->listUrl('acme'), [
            'title' => 'X',
            'slug' => 'GECERSIZ',
        ])->assertSessionHasErrors('slug');

        $this->assertSame(0, $this->scoped($made, fn () => Page::query()->count()));
    }

    public function test_slug_unique_per_tenant_but_reusable_across_tenants(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $this->createPage($madeA);

        $this->actingAs($madeA['owner'])->post($this->listUrl('acme'), [
            'title' => 'Kopya',
            'slug' => 'hakkimizda',
        ])->assertSessionHasErrors('slug');

        // Same slug on another tenant is a different namespace: allowed.
        $this->actingAs($madeB['owner'])->post($this->listUrl('bcafe'), [
            'title' => 'Hakkımızda',
            'slug' => 'hakkimizda',
        ])->assertStatus(303);

        $madeB['tenant']->makeCurrent();

        try {
            $this->assertTrue(Page::query()->where('slug', 'hakkimizda')->exists());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_slug_unique_is_backed_by_db_constraint(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPage($made);

        $made['tenant']->makeCurrent();

        try {
            $this->expectException(QueryException::class);
            Page::query()->create(['title' => 'Yarış', 'slug' => 'hakkimizda']);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_edit_renders_contract_props(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->get($this->pageUrl('acme', $page))
            ->assertOk()
            ->assertInertia(fn ($inertia) => $inertia
                ->component('pages/edit')
                ->where('tenant.slug', 'acme')
                ->where('owner.email', 'owner@acme.test')
                ->where('page.slug', 'hakkimizda')
                ->where('page.blocks', []));
    }

    public function test_update_changes_fields_and_redirects_back_to_edit(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->patch($this->pageUrl('acme', $page), [
            'title' => 'Biz Kimiz',
            'slug' => 'biz-kimiz',
            'is_published' => true,
            'show_in_navigation' => true,
        ])->assertStatus(303)
            ->assertRedirect($this->pageUrl('acme', $page))
            ->assertSessionHas('status');

        $this->assertSame('biz-kimiz', $page->fresh()->getAttribute('slug'));
        $this->assertTrue((bool) $page->fresh()->getAttribute('is_published'));
    }

    public function test_update_rejects_reserved_slug(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->patch($this->pageUrl('acme', $page), [
            'title' => 'X',
            'slug' => 'yonetim',
        ])->assertSessionHasErrors('slug');
    }

    public function test_destroy_deletes_page_and_redirects_to_list(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPage($made);

        $this->actingAs($made['owner'])->delete($this->pageUrl('acme', $page))
            ->assertStatus(303)
            ->assertRedirect($this->listUrl('acme'))
            ->assertSessionHas('status');

        $this->assertSame(0, $this->scoped($made, fn () => Page::query()->count()));
    }

    public function test_reorder_requires_exact_full_set_atomically(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $one = $this->createPage($made, ['slug' => 'bir']);
        $two = $this->createPage($made, ['slug' => 'iki', 'title' => 'İki']);

        $this->actingAs($made['owner'])->patch($this->listUrl('acme').'/siralama', [
            'ids' => [$two->getKey(), $one->getKey()],
        ])->assertStatus(303)->assertSessionHas('status');

        $this->assertSame(0, (int) $two->fresh()->getAttribute('sort_order'));
        $this->assertSame(1, (int) $one->fresh()->getAttribute('sort_order'));

        // Partial, duplicate and foreign sets are all rejected.
        $this->actingAs($made['owner'])->patch($this->listUrl('acme').'/siralama', [
            'ids' => [$one->getKey()],
        ])->assertSessionHasErrors('ids');

        $this->actingAs($made['owner'])->patch($this->listUrl('acme').'/siralama', [
            'ids' => [$one->getKey(), $one->getKey()],
        ])->assertSessionHasErrors('ids');

        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $foreign = $this->createPage($madeB, ['slug' => 'yabanci', 'title' => 'Yabancı']);

        $this->actingAs($made['owner'])->patch($this->listUrl('acme').'/siralama', [
            'ids' => [$one->getKey(), $foreign->getKey()],
        ])->assertSessionHasErrors('ids');
    }

    public function test_foreign_owner_cannot_touch_another_tenants_page(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $page = $this->createPage($madeA);
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        // Tenant-scoped context: B's session on A's host is rejected.
        $this->actingAs($madeB['owner'])->get($this->pageUrl('acme', $page))->assertRedirect($login);
        $this->actingAs($madeB['owner'])->patch($this->pageUrl('acme', $page), [
            'title' => 'Hack',
            'slug' => 'hack',
        ])->assertRedirect($login);

        $this->assertSame('Hakkımızda', $page->fresh()->getAttribute('title'));
    }

    public function test_draft_page_is_not_public_even_for_owner(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPage($made);

        $this->get($this->publicUrl('acme', 'hakkimizda'))->assertNotFound();
        $this->actingAs($made['owner'])->get($this->publicUrl('acme', 'hakkimizda'))->assertNotFound();
        $this->get($this->publicUrl('acme', 'yok-boyle-sayfa'))->assertNotFound();
    }

    public function test_sixty_char_slug_publishes_at_real_url(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $slug = str_repeat('a', 59).'b';

        $this->assertSame(60, strlen($slug));

        $this->createPage($made, [
            'slug' => $slug,
            'title' => 'Uzun Adres',
            'is_published' => true,
            'show_in_navigation' => true,
        ]);

        // The public catchall must admit the full 60-char slug namespace.
        $this->get($this->publicUrl('acme', $slug))
            ->assertOk()
            ->assertSee('Uzun Adres');
    }

    public function test_reserved_system_paths_are_not_swallowed_by_page_catchall(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');

        // Registration lives on the base domain only: tenant /kayit 404s
        // for every method instead of hitting the page catchall (405).
        $this->get($this->tenantHost('acme', '/kayit'))->assertNotFound();
        $this->post($this->tenantHost('acme', '/kayit'), [])->assertNotFound();

        // Other reserved single-segment heads are excluded from page routing.
        $this->get($this->tenantHost('acme', '/medya'))->assertNotFound();
        $this->get($this->tenantHost('acme', '/menu'))->assertNotFound();

        // The exclusion is exact-match: a slug merely starting with a
        // reserved word still routes to the page catchall (405 on POST).
        $this->post($this->tenantHost('acme', '/menuler'), [])->assertMethodNotAllowed();

        // Genuine tenant routes still work.
        $this->get($this->tenantHost('acme', '/yonetim/giris'))->assertOk();

        // Unknown but well-formed page slugs keep standard 405 for POST.
        $this->post($this->tenantHost('acme', '/boyle-bir-sayfa-yok'), [])->assertMethodNotAllowed();
    }

    public function test_menu_root_is_unchanged(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->get($this->tenantHost('acme', '/'))->assertOk();
    }

    public function test_navigation_reader_lists_only_published_flagged_pages_in_order(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPage($made, ['slug' => 'taslak', 'title' => 'Taslak']);
        $this->createPage($made, ['slug' => 'yayinda-degil-nav', 'title' => 'Yayın', 'is_published' => true]);
        $second = $this->createPage($made, ['slug' => 'iletisim', 'title' => 'İletişim', 'is_published' => true, 'show_in_navigation' => true]);
        $first = $this->createPage($made, ['slug' => 'hakkimizda', 'title' => 'Hakkımızda', 'is_published' => true, 'show_in_navigation' => true]);

        $made['tenant']->makeCurrent();

        try {
            // Deterministic order check: bump sort orders explicitly.
            $first->forceFill(['sort_order' => 1])->save();
            $second->forceFill(['sort_order' => 0])->save();

            $this->assertSame([
                ['title' => 'İletişim', 'slug' => 'iletisim', 'url' => '/iletisim'],
                ['title' => 'Hakkımızda', 'slug' => 'hakkimizda', 'url' => '/hakkimizda'],
            ], PageNavigationReader::forCurrent());
        } finally {
            Tenant::forgetCurrent();
        }
    }
}
