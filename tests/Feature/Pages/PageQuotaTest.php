<?php

namespace Tests\Feature\Pages;

use App\Models\User;
use App\Modules\Pages\Models\Page;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;
use Throwable;

/**
 * Page quota enforcement (Faz 10.2 PAGES lane).
 *
 * Plus allows 10 pages then denies the 11th with 422 QUOTA_EXCEEDED;
 * drafts count; premium is unlimited; delete frees quota; counts are
 * per-tenant; two parallel 10th-page creates serialize on the tenant
 * lock so exactly one wins. Page list/edit props expose the pages slice
 * plus the pagesEnabled flag (resources/js/types/subscription.ts shape).
 */
class PageQuotaTest extends TestCase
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

    private function storeUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/sayfalar');
    }

    /**
     * @return array<string, mixed>
     */
    private function pagePayload(int $i, bool $published = false): array
    {
        return [
            'title' => 'Sayfa '.$i,
            'slug' => 'sayfa-'.$i,
            'is_published' => $published,
        ];
    }

    private function pageCount(Tenant $tenant): int
    {
        $tenant->makeCurrent();

        try {
            return Page::query()->count();
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_plus_plan_allows_ten_pages_then_denies_eleventh(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($made['owner'])
                ->postJson($this->storeUrl('acme'), $this->pagePayload($i))
                ->assertStatus(303);
        }

        $this->actingAs($made['owner'])
            ->postJson($this->storeUrl('acme'), $this->pagePayload(10))
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTA_EXCEEDED')
            ->assertJsonPath('meta.resource', 'pages');

        $this->assertSame(10, $this->pageCount($made['tenant']));
    }

    public function test_drafts_count_toward_page_quota(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($made['owner'])
                ->postJson($this->storeUrl('acme'), $this->pagePayload($i, false))
                ->assertStatus(303);
        }

        // All ten are unpublished drafts, yet the next create is denied.
        $this->actingAs($made['owner'])
            ->postJson($this->storeUrl('acme'), $this->pagePayload(10, false))
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTA_EXCEEDED');
    }

    public function test_premium_pages_are_unlimited(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'premium-monthly');

        for ($i = 0; $i < 12; $i++) {
            $this->actingAs($made['owner'])
                ->postJson($this->storeUrl('acme'), $this->pagePayload($i))
                ->assertStatus(303);
        }

        $this->assertSame(12, $this->pageCount($made['tenant']));
    }

    public function test_delete_frees_page_quota(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($made['owner'])
                ->postJson($this->storeUrl('acme'), $this->pagePayload($i))
                ->assertStatus(303);
        }

        $made['tenant']->makeCurrent();

        try {
            $firstId = Page::query()->orderBy('id')->firstOrFail()->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->actingAs($made['owner'])
            ->delete($this->tenantHost('acme', '/yonetim/sayfalar/'.$firstId))
            ->assertStatus(303);

        $this->actingAs($made['owner'])
            ->postJson($this->storeUrl('acme'), $this->pagePayload(99))
            ->assertStatus(303);

        $this->assertSame(10, $this->pageCount($made['tenant']));
    }

    public function test_edit_at_limit_is_allowed(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($made['owner'])
                ->postJson($this->storeUrl('acme'), $this->pagePayload($i))
                ->assertStatus(303);
        }

        $made['tenant']->makeCurrent();

        try {
            $first = Page::query()->orderBy('id')->firstOrFail();
            $firstId = $first->getKey();
            $firstSlug = (string) $first->getAttribute('slug');
        } finally {
            Tenant::forgetCurrent();
        }

        // Edits never consume quota: updating at the limit succeeds.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/sayfalar/'.$firstId), [
                'title' => 'Yeni başlık',
                'slug' => $firstSlug,
            ])
            ->assertStatus(303);

        $this->assertSame(10, $this->pageCount($made['tenant']));
    }

    public function test_quotas_are_per_tenant(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activate($madeA, 'plus-monthly');
        $this->activate($madeB, 'plus-monthly');

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($madeA['owner'])
                ->postJson($this->storeUrl('acme'), $this->pagePayload($i))
                ->assertStatus(303);
        }

        // Tenant A is full; tenant B is unaffected.
        $this->actingAs($madeA['owner'])
            ->postJson($this->storeUrl('acme'), $this->pagePayload(10))
            ->assertStatus(422);

        $this->actingAs($madeB['owner'])
            ->postJson($this->storeUrl('bcafe'), $this->pagePayload(0))
            ->assertStatus(303);

        $this->assertSame(10, $this->pageCount($madeA['tenant']));
        $this->assertSame(1, $this->pageCount($madeB['tenant']));
    }

    public function test_index_and_edit_expose_page_quota_slice(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($made['owner'])
                ->postJson($this->storeUrl('acme'), $this->pagePayload($i))
                ->assertStatus(303);
        }

        $this->actingAs($made['owner'])->get($this->storeUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pages/index')
                ->where('quotas.pages.used', 3)
                ->where('quotas.pages.limit', 10)
                ->where('quotas.pages.remaining', 7)
                ->where('quotas.pages.unlimited', false)
                ->where('quotas.pages.canCreate', true)
                ->where('pagesEnabled', true));

        $made['tenant']->makeCurrent();

        try {
            $firstId = Page::query()->orderBy('id')->firstOrFail()->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/sayfalar/'.$firstId))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pages/edit')
                ->where('quotas.pages.used', 3)
                ->where('quotas.pages.limit', 10)
                ->where('pagesEnabled', true));
    }

    public function test_standard_index_reports_disabled_pages(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');

        $this->actingAs($made['owner'])->get($this->storeUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('quotas.pages.used', 0)
                ->where('quotas.pages.limit', 0)
                ->where('quotas.pages.unlimited', false)
                ->where('quotas.pages.canCreate', false)
                ->where('pagesEnabled', false));
    }

    public function test_concurrent_creates_at_page_boundary_serialize(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required for the real-concurrency probe.');
        }

        $dir = sys_get_temp_dir().'/qrmenu-page-race-'.bin2hex(random_bytes(8));
        mkdir($dir, 0777, true);

        try {
            $this->spawnSetupChild($dir);

            // The setup child committed on its own connection; reconnect so
            // this process sees the committed rows (and drops the socket
            // the forked child closed underneath us).
            DB::purge('pgsql');

            /** @var array{slug: string, owner_id: int} $setup */
            $setup = json_decode((string) file_get_contents($dir.'/setup.json'), true);
            $owner = User::query()->whereKey($setup['owner_id'])->firstOrFail();

            // Detach the shared socket BEFORE forking the racers: every
            // racer reconnects on its own connection, so no PG socket is
            // ever used from two processes at once.
            DB::connection()->disconnect();

            $url = $this->tenantHost($setup['slug'], '/yonetim/sayfalar');
            $pids = [];

            for ($k = 0; $k < 2; $k++) {
                $pid = pcntl_fork();

                if ($pid === -1) {
                    $this->fail('Could not fork the page race.');
                }

                if ($pid === 0) {
                    $this->runRacerChild($dir, $k, $owner, $url);
                }

                $pids[] = $pid;
            }

            foreach ($pids as $pid) {
                pcntl_waitpid($pid, $status);
            }

            DB::purge('pgsql');

            $statuses = [];
            $errors = [];

            for ($k = 0; $k < 2; $k++) {
                $file = $dir."/result-{$k}.json";
                $this->assertFileExists($file, "Racer {$k} did not report a result.");
                /** @var array{status: int, error?: string} $row */
                $row = json_decode((string) file_get_contents($file), true);
                $statuses[] = (int) $row['status'];

                if (isset($row['error'])) {
                    $errors[] = $row['error'];
                }
            }

            sort($statuses);
            $this->assertSame(
                [303, 422],
                $statuses,
                'Exactly one racer must win the 10th page; the other gets 422. Errors: '.implode(' | ', $errors)
            );

            $tenant = Tenant::query()->where('slug', $setup['slug'])->firstOrFail();
            $this->assertSame(10, $this->pageCount($tenant));
        } finally {
            foreach (glob($dir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    /**
     * The fixture (tenant + subscription + 9 pages) must be COMMITTED for
     * the racers to see it, but this test itself runs inside
     * RefreshDatabase's wrapping transaction. A setup child therefore
     * performs the whole fixture over HTTP on its own auto-commit
     * connection.
     */
    private function spawnSetupChild(string $dir): void
    {
        $pid = pcntl_fork();

        if ($pid === -1) {
            $this->fail('Could not fork the setup child.');
        }

        if ($pid === 0) {
            try {
                DB::purge('pgsql');

                $made = $this->makeBusiness('racepages');
                app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'plus-monthly');

                $url = $this->tenantHost('racepages', '/yonetim/sayfalar');

                for ($i = 0; $i < 9; $i++) {
                    $response = $this->actingAs($made['owner'])->post($url, [
                        'title' => 'Sayfa '.$i,
                        'slug' => 'sayfa-'.$i,
                        'is_published' => true,
                    ]);

                    if ($response->status() !== 303 && $response->status() !== 302) {
                        throw new RuntimeException(
                            'Setup page create failed: '.$response->status().' '.substr((string) $response->getContent(), 0, 300)
                        );
                    }
                }

                file_put_contents($dir.'/setup.json', json_encode([
                    'slug' => 'racepages',
                    'owner_id' => $made['owner']->getKey(),
                ]));
            } catch (Throwable $e) {
                file_put_contents($dir.'/setup.err', get_class($e).': '.$e->getMessage());
            }

            exit(0);
        }

        pcntl_waitpid($pid, $status);

        if (! file_exists($dir.'/setup.json')) {
            $err = file_exists($dir.'/setup.err') ? (string) file_get_contents($dir.'/setup.err') : 'unknown';
            $this->fail('Setup child failed: '.$err);
        }
    }

    private function runRacerChild(string $dir, int $k, User $owner, string $url): never
    {
        try {
            file_put_contents($dir."/ready-{$k}", (string) getmypid());

            // Barrier: both racers fire at once so the creates genuinely
            // overlap inside the tenant-locked transactions.
            $deadline = microtime(true) + 15;

            while (! file_exists($dir.'/ready-0') || ! file_exists($dir.'/ready-1')) {
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('Racer barrier timed out.');
                }
                usleep(5000);
            }

            $response = $this->actingAs($owner)->postJson($url, [
                'title' => 'Yarış '.$k,
                'slug' => 'yaris-'.$k.'-'.bin2hex(random_bytes(3)),
                'is_published' => false,
            ]);

            file_put_contents($dir."/result-{$k}.json", json_encode(['status' => $response->status()]));
        } catch (Throwable $e) {
            file_put_contents($dir."/result-{$k}.json", json_encode(['status' => 0, 'error' => $e->getMessage()]));
        }

        exit(0);
    }
}
