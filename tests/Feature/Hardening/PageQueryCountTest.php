<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Modules\Pages\Models\Page;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Pages\MakesPageFixtures;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/**
 * Phase 09 hardening lane: public page query-count evidence.
 *
 * Mirrors the public-menu constant-query proof: a published page with many
 * blocks and navigation entries across two tenants must render with a
 * constant number of relevant-table SELECTs as content grows (eager-loaded
 * blocks, one navigation query, no N+1). No cache layer is introduced —
 * mutations reflect immediately.
 */
class PageQueryCountTest extends TestCase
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

    public function test_public_page_query_count_stays_constant_as_blocks_grow(): void
    {
        $this->requirePageBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $pageA = $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], [
            'title' => 'Hakkımızda',
            'slug' => 'hakkimizda',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ]);
        $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $pageA, 'heading', ['text' => 'Küçük Başlık', 'level' => 2]);
        $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $pageA, 'text', ['text' => 'Küçük metin.']);

        // Second tenant with its own navigation: isolation must hold while
        // the first tenant's content grows.
        $pageB = $this->createPageViaHttp($madeB['tenant'], $madeB['owner'], [
            'title' => 'B Hakkında',
            'slug' => 'hakkimizda',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ]);
        $this->createBlockViaHttp($madeB['tenant'], $madeB['owner'], $pageB, 'text', ['text' => 'B özel metni.']);

        $smallCount = $this->countRelevantQueries(function () use ($madeA): void {
            $this->get($this->publicPageUrl($madeA['tenant']->slug, 'hakkimizda'))->assertOk();
        });
        $this->assertGreaterThan(0, $smallCount, 'Listener must observe the page queries.');

        // Grow tenant A: more blocks plus more navigation entries.
        for ($i = 0; $i < 6; $i++) {
            $this->createBlockViaHttp($madeA['tenant'], $madeA['owner'], $pageA, 'text', ['text' => "Büyüyen metin {$i}"]);
        }

        for ($i = 0; $i < 4; $i++) {
            $this->createPageViaHttp($madeA['tenant'], $madeA['owner'], [
                'title' => "Nav Sayfa {$i}",
                'slug' => "nav-sayfa-{$i}",
                'is_published' => true,
                'show_in_navigation' => true,
                'sort_order' => $i + 1,
            ]);
        }

        $largeCount = $this->countRelevantQueries(function () use ($madeA): void {
            $this->get($this->publicPageUrl($madeA['tenant']->slug, 'hakkimizda'))->assertOk();
        });

        $this->assertSame(
            $smallCount,
            $largeCount,
            "Relevant-table query count must stay constant as page content grows. Small={$smallCount} large={$largeCount}."
        );

        // Content still correct and isolated after growth.
        $htmlA = (string) $this->get($this->publicPageUrl($madeA['tenant']->slug, 'hakkimizda'))->assertOk()->getContent();
        $this->assertStringContainsString('Büyüyen metin 0', $htmlA);
        $this->assertStringNotContainsString('B özel metni.', $htmlA);

        $htmlB = (string) $this->get($this->publicPageUrl($madeB['tenant']->slug, 'hakkimizda'))->assertOk()->getContent();
        $this->assertStringContainsString('B özel metni.', $htmlB);
        $this->assertStringNotContainsString('Büyüyen metin 0', $htmlB);
    }

    public function test_public_page_reflects_mutations_without_stale_cache(): void
    {
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $page = $this->createPageViaHttp($made['tenant'], $made['owner'], ['slug' => 'taze']);

        $this->createBlockViaHttp($made['tenant'], $made['owner'], $page, 'text', ['text' => 'Taze içerik satırı']);
        $this->get($this->publicPageUrl('acme', 'taze'))->assertOk()->assertSee('Taze içerik satırı', false);

        // Unpublishing flips the same URL to 404 immediately (no cache layer).
        $this->actingAs($made['owner'])->patch($this->pagesUrl('acme', '/'.$page->getKey()), [
            'title' => 'Hakkımızda',
            'slug' => 'taze',
            'is_published' => false,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ])->assertRedirect();

        $this->get($this->publicPageUrl('acme', 'taze'))->assertNotFound();
    }

    /**
     * @param  callable(): void  $request
     */
    private function countRelevantQueries(callable $request): int
    {
        /** @var list<string> $queries */
        $queries = [];

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $sql = strtolower($query->sql);

            if (! str_starts_with(ltrim($sql), 'select')) {
                return;
            }

            if (str_contains($sql, 'pages') || str_contains($sql, 'page_blocks') || str_contains($sql, 'tenants')) {
                $queries[] = $sql;
            }
        });

        $request();

        return count($queries);
    }

    private function requirePageBackend(): void
    {
        $this->assertTrue(class_exists(Page::class), 'Page model '.Page::class.' is missing.');
        $this->assertTrue(
            Schema::hasTable('pages') && Schema::hasTable('page_blocks') && Schema::hasTable('tenants'),
            'pages/page_blocks/tenants tables are not migrated.'
        );
        $this->assertTrue(class_exists(Tenant::class), 'Tenant model '.Tenant::class.' is missing.');
    }
}
