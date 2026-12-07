<?php

declare(strict_types=1);

namespace Tests\Feature\Pages;

use App\Models\User;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 06 hostile isolation lane (TEST-ONLY). Backend contract: tenant_id
 * server-assigned; UNIQUE(tenant_id, slug); composite (tenant,page) FK
 * with cascade; type/sort_order CHECKs. ORM guards + raw-DB probes below. */
class PageIsolationTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesPageFixtures;
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    private function makeAdmin(string $email): User
    {
        return User::factory()->create([
            'tenant_id' => null,
            'role' => User::ROLE_PLATFORM_ADMIN,
            'email' => $email,
        ]);
    }

    // ------------------------------------------------------------------
    // Same slug across tenants is fine; duplicates within one are not.
    // ------------------------------------------------------------------

    public function test_two_tenants_can_use_same_page_slug(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'hakkimizda']);
        $pageB = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'hakkimizda']);

        $this->assertNotSame($pageA->getKey(), $pageB->getKey());

        $this->get($this->publicPageUrl('acme', 'hakkimizda'))->assertOk();
        $this->get($this->publicPageUrl('bcafe', 'hakkimizda'))->assertOk();
    }

    public function test_duplicate_slug_within_tenant_is_rejected(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'hakkimizda', 'title' => 'Bir']);

        $this->actingAs($made['owner'])
            ->post($this->pagesUrl('acme'), [
                'title' => 'İki',
                'slug' => 'hakkimizda',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('slug');

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(1, Page::query()->where('slug', 'hakkimizda')->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_reserved_and_system_slugs_are_rejected(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        foreach ($this->reservedPageSlugs() as $reserved) {
            foreach ([$reserved, mb_strtoupper($reserved)] as $variant) {
                $response = $this->actingAs($made['owner'])
                    ->post($this->pagesUrl('acme'), [
                        'title' => 'Kandidat',
                        'slug' => $variant,
                    ], ['Accept' => 'application/json']);

                $this->assertSame(422, $response->status(), "Slug '{$variant}' must be rejected.");
            }
        }

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Page::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_slug_format_is_lowercase_ascii_max60(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        foreach (['Hakkımızda', 'HAKKIMIZDA', 'hakkimizda sayfasi', 'hakkimizda/sayfa'] as $bad) {
            $response = $this->actingAs($made['owner'])
                ->post($this->pagesUrl('acme'), ['title' => 'X', 'slug' => $bad], ['Accept' => 'application/json']);

            $this->assertSame(422, $response->status(), "Slug '{$bad}' must be rejected.");
        }

        $this->actingAs($made['owner'])
            ->post($this->pagesUrl('acme'), ['title' => 'X', 'slug' => str_repeat('a', 61)], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('slug');

        $ok = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => str_repeat('b', 60)]);
        $this->assertSame(60, strlen((string) $ok->getAttribute('slug')));
    }

    // ------------------------------------------------------------------
    // Foreign ID guessing: direct GET/PATCH/DELETE resolve to 404.
    // ------------------------------------------------------------------

    public function test_foreign_page_ids_are_unreachable_for_get_patch_delete(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $foreign = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'gizli']);

        $base = $this->pagesUrl('acme', '/'.$foreign->getKey());

        $this->actingAs($madeA['owner'])->get($base)->assertNotFound();
        $this->actingAs($madeA['owner'])
            ->patch($base, [
                'title' => 'Çalıntı',
                'slug' => 'calinti',
                'is_published' => true,
                'show_in_navigation' => false,
                'sort_order' => 0,
            ], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->actingAs($madeA['owner'])->delete($base)->assertNotFound();

        $this->assertSame('gizli', $foreign->fresh()->getAttribute('slug'));
    }

    public function test_foreign_block_ids_are_unreachable_for_patch_delete(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a']);
        $pageB = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'b']);
        $foreign = $this->createBlockViaHttp($madeB['tenant'], $madeB['owner'], $pageB, 'text', ['text' => 'Gizli']);

        $base = $this->blockUrl('acme', $pageA->getKey(), $foreign->getKey());

        $this->actingAs($madeA['owner'])
            ->patch($base, ['type' => 'text', 'data' => ['text' => 'Çalıntı']], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->actingAs($madeA['owner'])->delete($base)->assertNotFound();

        $this->assertSame(['text' => 'Gizli'], $this->blockData($madeB['tenant'], $foreign));
    }

    public function test_block_routes_are_scoped_to_their_own_page(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $pageA = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'a-sayfasi', 'sort_order' => 0]);
        $pageB = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'b-sayfasi', 'sort_order' => 1]);
        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $pageA, 'text', ['text' => 'A bloğu']);

        // Same tenant, wrong parent page: 404, never moved or removed.
        $this->actingAs($made['owner'])
            ->patch($this->blockUrl('acme', $pageB->getKey(), $block->getKey()), [
                'type' => 'text',
                'data' => ['text' => 'Kaçırıldı'],
            ], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->actingAs($made['owner'])
            ->delete($this->blockUrl('acme', $pageB->getKey(), $block->getKey()))
            ->assertNotFound();
        $this->actingAs($made['owner'])
            ->get($this->ownerGorselUrl('acme', $pageB->getKey(), $block->getKey(), 0))
            ->assertNotFound();

        $this->assertSame(['text' => 'A bloğu'], $this->blockData($made['tenant'], $block));
    }

    // ------------------------------------------------------------------
    // DB-level cross-tenant writes are refused; page delete cascades.
    // ------------------------------------------------------------------

    public function test_cross_tenant_block_insert_and_update_are_rejected_by_db(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageB = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'b']);

        // Forge B's tenant while pointing at B's page from A's context.
        $madeA['tenant']->makeCurrent();

        try {
            $block = new PageBlock;
            $block->forceFill([
                'tenant_id' => $madeB['tenant']->getKey(),
                'page_id' => $pageB->getKey(),
                'type' => 'text',
                'data' => ['text' => 'Sızma'],
                'sort_order' => 0,
            ]);

            try {
                $block->save();
                $this->fail('Cross-tenant block creation must throw.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            Tenant::forgetCurrent();
        }

        // Cross-tenant update is refused even with the row forced into hand.
        $blockB = $this->createBlockViaHttp($madeB['tenant'], $madeB['owner'], $pageB, 'text', ['text' => 'Sahipli']);
        $madeA['tenant']->makeCurrent();

        try {
            /** @var PageBlock $unscoped */
            $unscoped = PageBlock::query()->withoutGlobalScopes()->findOrFail($blockB->getKey());

            try {
                $unscoped->update(['sort_order' => 99]);
                $this->fail('Cross-tenant block update must throw.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }

            try {
                $unscoped->delete();
                $this->fail('Cross-tenant block delete must throw.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame(['text' => 'Sahipli'], $this->blockData($madeB['tenant'], $blockB));
    }

    public function test_database_constraints_reject_raw_writes(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a']);
        $pageB = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'b']);
        $blockA = $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $pageA, 'text', ['text' => 'Sahipli']);

        $now = now()->toDateTimeString();
        $tenantA = (int) $madeA['tenant']->getKey();
        $tenantB = (int) $madeB['tenant']->getKey();

        // Composite (tenant_id, page_id) FK: A's tenant with B's page.
        try {
            DB::transaction(function () use ($tenantA, $pageB, $now): void {
                DB::table('page_blocks')->insert([
                    'tenant_id' => $tenantA,
                    'page_id' => $pageB->getKey(),
                    'type' => 'text',
                    'data' => json_encode(['text' => 'Sızma']),
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $this->fail('Cross-tenant block link must violate the composite foreign key.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }

        // Composite FK is re-checked on UPDATE of the referencing columns.
        try {
            DB::transaction(function () use ($blockA, $tenantB): void {
                DB::table('page_blocks')->where('id', $blockA->getKey())->update(['tenant_id' => $tenantB]);
            });
            $this->fail('Cross-tenant block reassignment must violate the composite foreign key.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }

        // UNIQUE(tenant_id, slug) decides slug races at the DB level.
        try {
            DB::transaction(function () use ($tenantA, $now): void {
                DB::table('pages')->insert([
                    'tenant_id' => $tenantA,
                    'title' => 'Kopya',
                    'slug' => 'a',
                    'is_published' => false,
                    'show_in_navigation' => false,
                    'sort_order' => 99,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $this->fail('Duplicate page slug must violate the unique constraint.');
        } catch (QueryException $e) {
            $this->assertSame('23505', $e->getCode());
        }

        // Type CHECK admits only the four locked block types.
        try {
            DB::transaction(function () use ($tenantA, $pageA, $now): void {
                DB::table('page_blocks')->insert([
                    'tenant_id' => $tenantA,
                    'page_id' => $pageA->getKey(),
                    'type' => 'marquee',
                    'data' => json_encode(['text' => 'X']),
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $this->fail('Unknown block type must violate the type CHECK constraint.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }

        // sort_order CHECKs reject negatives on both tables.
        foreach (['pages' => ['tenant_id' => $tenantA, 'title' => 'Neg', 'slug' => 'neg-sira'],
            'page_blocks' => ['tenant_id' => $tenantA, 'page_id' => $pageA->getKey(), 'type' => 'text', 'data' => json_encode(['text' => 'X'])]] as $table => $row) {
            try {
                DB::transaction(function () use ($table, $row, $now): void {
                    DB::table($table)->insert(array_merge($row, [
                        'sort_order' => -1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ] + ($table === 'pages' ? ['is_published' => false, 'show_in_navigation' => false] : [])));
                });
                $this->fail("Negative sort_order on {$table} must violate the CHECK constraint.");
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }

        // Savepoints rolled back: application state is untouched.
        $this->assertSame(['text' => 'Sahipli'], $this->blockData($madeA['tenant'], $blockA));
        $this->assertDatabaseMissing('page_blocks', ['data' => json_encode(['text' => 'Sızma'])]);
        $this->assertDatabaseMissing('pages', ['title' => 'Kopya']);
    }

    public function test_page_delete_cascades_its_blocks(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'silinecek']);
        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Bir']);
        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'heading', ['text' => 'İki', 'level' => 3]);

        $this->actingAs($made['owner'])->delete($this->pagesUrl('acme', '/'.$page->getKey()))
            ->assertRedirect();

        $made['tenant']->makeCurrent();

        try {
            $this->assertSame(0, Page::query()->whereKey($page->getKey())->count());
            $this->assertSame(0, PageBlock::query()->where('page_id', $page->getKey())->withoutGlobalScopes()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_reorder_with_foreign_or_partial_ids_is_rejected_without_partial_update(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $a1 = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a1', 'sort_order' => 0]);
        $a2 = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a2', 'sort_order' => 1]);
        $foreign = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'yabanci']);

        $this->actingAs($madeA['owner'])
            ->patch($this->pageReorderUrl('acme'), ['ids' => [$a2->getKey(), $foreign->getKey()]], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->actingAs($madeA['owner'])
            ->patch($this->pageReorderUrl('acme'), ['ids' => [$a2->getKey()]], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame(0, (int) $a1->fresh()->getAttribute('sort_order'));
        $this->assertSame(1, (int) $a2->fresh()->getAttribute('sort_order'));

        // Block reorder: foreign and cross-page IDs are rejected atomically.
        $other = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'diger', 'sort_order' => 2]);
        $b1 = $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $a1, 'text', ['text' => 'B1']);
        $b2 = $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $a1, 'text', ['text' => 'B2']);
        $elsewhere = $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $other, 'text', ['text' => 'Başka']);

        $this->actingAs($madeA['owner'])
            ->patch($this->blockReorderUrl('acme', $a1->getKey()), ['ids' => [$b2->getKey(), $elsewhere->getKey()]], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame(0, (int) $b1->fresh()->getAttribute('sort_order'));
    }

    // ------------------------------------------------------------------
    // Session / role matrix.
    // ------------------------------------------------------------------

    public function test_guest_foreign_owner_and_platform_admin_cannot_manage_pages(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $admin = $this->makeAdmin('owner@admin.test');
        $page = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'korunan']);
        $block = $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $page, 'text', ['text' => 'Korunan']);

        $index = $this->pagesUrl('acme');
        $member = $this->pagesUrl('acme', '/'.$page->getKey());
        $storeBlock = $this->blockStoreUrl('acme', $page->getKey());
        $memberBlock = $this->blockUrl('acme', $page->getKey(), $block->getKey());

        // Seeding ran authenticated; drop back to a real guest before
        // asserting guest gating — actingAs would otherwise persist.
        Auth::guard('web')->logout();

        // Guests are sent to the tenant login for reads and writes.
        $this->get($index)->assertRedirect($this->pageLoginUrl('acme'));
        $this->get($member)->assertRedirect($this->pageLoginUrl('acme'));
        $this->post($index, ['title' => 'X', 'slug' => 'x'])->assertRedirect($this->pageLoginUrl('acme'));
        $this->delete($member)->assertRedirect($this->pageLoginUrl('acme'));
        $this->post($storeBlock, ['type' => 'text', 'data' => ['text' => 'X']])->assertRedirect($this->pageLoginUrl('acme'));
        $this->delete($memberBlock)->assertRedirect($this->pageLoginUrl('acme'));
        $this->get($this->ownerGorselUrl('acme', $page->getKey(), $block->getKey(), 0))->assertRedirect($this->pageLoginUrl('acme'));

        // A valid session replayed on another tenant host is rejected.
        $this->actingAs($madeB['owner'])->get($index)->assertRedirect($this->pageLoginUrl('acme'));
        $this->actingAs($madeB['owner'])->get($member)->assertRedirect($this->pageLoginUrl('acme'));
        $this->actingAs($madeB['owner'])->post($index, ['title' => 'X', 'slug' => 'x'])->assertRedirect($this->pageLoginUrl('acme'));
        $this->actingAs($madeB['owner'])->delete($member)->assertRedirect($this->pageLoginUrl('acme'));

        // Platform admins can never enter a tenant panel as owners.
        $this->actingAs($admin)->get($index)->assertRedirect($this->pageLoginUrl('acme'));
        $this->actingAs($admin)->get($member)->assertRedirect($this->pageLoginUrl('acme'));
        $this->actingAs($admin)->delete($member)->assertRedirect($this->pageLoginUrl('acme'));

        // Root-domain and unknown-host management access 404s.
        $this->get($this->baseHost().'/yonetim/sayfalar')->assertNotFound();
        $this->get($this->tenantHost('bilinmeyen', '/yonetim/sayfalar'))->assertNotFound();

        $this->assertSame('korunan', $page->fresh()->getAttribute('slug'));
        $this->assertTrue($block->fresh()->exists);
    }

    // ------------------------------------------------------------------
    // Missing context: fail-closed queries and writes.
    // ------------------------------------------------------------------

    public function test_model_queries_and_writes_fail_closed_without_context(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'baglamli']);
        $block = $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Bağlamlı']);

        Tenant::forgetCurrent();

        $this->assertSame(0, Page::query()->count());
        $this->assertSame(0, PageBlock::query()->count());
        $this->assertNull(Page::query()->find($page->getKey()));
        $this->assertNull(PageBlock::query()->find($block->getKey()));

        try {
            Page::query()->create(['title' => 'Bağlamsız', 'slug' => 'baglamsiz']);
            $this->fail('Page creation without a tenant context must throw.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            PageBlock::query()->create(['page_id' => $page->getKey(), 'type' => 'text', 'data' => ['text' => 'X']]);
            $this->fail('Block creation without a tenant context must throw.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('baglamli', $page->fresh()->getAttribute('slug'));
        $this->assertTrue($block->fresh()->exists);
    }

    // ------------------------------------------------------------------
    // Forged server-side fields are never authoritative.
    // ------------------------------------------------------------------

    public function test_forged_tenant_page_and_path_fields_are_rejected(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], ['slug' => 'a']);
        $pageB = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], ['slug' => 'b']);

        $this->actingAs($madeA['owner'])
            ->post($this->pagesUrl('acme'), [
                'title' => 'Dürüst Sayfa',
                'slug' => 'durust',
                'tenant_id' => $madeB['tenant']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tenant_id');

        foreach (['tenant_id' => $madeB['tenant']->getKey(), 'page_id' => $pageB->getKey()] as $field => $value) {
            $this->actingAs($madeA['owner'])
                ->post($this->blockStoreUrl('acme', $pageA->getKey()), [
                    'type' => 'text',
                    'data' => ['text' => 'Dürüst Blok'],
                    $field => $value,
                ], ['Accept' => 'application/json'])
                ->assertStatus(422)
                ->assertJsonValidationErrors($field);
        }

        // Client-supplied storage paths (top-level and nested) are rejected.
        $this->actingAs($madeA['owner'])
            ->post($this->blockStoreUrl('acme', $pageA->getKey()), [
                'type' => 'text',
                'data' => ['text' => 'Yol Hilesi'],
                'path' => 'tenants/'.$madeB['tenant']->getKey().'/pages/11111111-2222-3333-4444-555555555555.png',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertSame(1, Page::query()->count());
            $this->assertSame(0, PageBlock::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$madeA['tenant']->getKey().'/pages'));

        $this->actingAs($madeA['owner'])
            ->patch($this->pagesUrl('acme', '/'.$pageA->getKey()), [
                'title' => 'A',
                'slug' => 'a',
                'tenant_id' => $madeB['tenant']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tenant_id');

        $this->assertSame($madeA['tenant']->getKey(), $pageA->fresh()->getAttribute('tenant_id'));
    }
}
