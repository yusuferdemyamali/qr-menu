<?php

declare(strict_types=1);

namespace Tests\Feature\Menu;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use PDO;
use RuntimeException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/*
 * Faz 10.2 MENU lane: product quota enforcement on the store endpoint.
 *
 * Standard allows 75 products, plus 300, premium unlimited. Over-limit
 * stores are denied by QuotaExceededException (Turkish message, e.g.
 * "75 ürün"); update/reorder/visibility changes never consume quota;
 * hard deletes free quota immediately. The real-PostgreSQL race at the
 * bottom proves check-inside-lock serializes two concurrent 75th creates.
 */
class ProductQuotaTest extends TestCase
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

    private function productsUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/menu/urunler');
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
    private function ownedProduct(Tenant $tenant, Category $category, int $index, array $overrides = []): Product
    {
        $tenant->makeCurrent();

        try {
            return Product::query()->create(array_merge([
                'category_id' => $category->getKey(),
                'name' => 'Kota Ürünü '.$index,
                'price' => '10.00',
            ], $overrides));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function productCount(Tenant $tenant): int
    {
        $tenant->makeCurrent();

        try {
            return Product::query()->count();
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     * @return array<string, mixed>
     */
    private function storePayload(array $made): array
    {
        $made['tenant']->makeCurrent();

        try {
            $categoryId = Category::query()->firstOrFail()->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        return [
            'category_id' => $categoryId,
            'name' => 'Yeni Ürün',
            'price' => '10.00',
        ];
    }

    public function test_standard_75th_store_ok_76th_denied(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Ana');

        for ($i = 0; $i < 74; $i++) {
            $this->ownedProduct($tenant, $category, $i);
        }

        $this->actingAs($made['owner'])
            ->post($this->productsUrl('acme'), $this->storePayload($made))
            ->assertStatus(303);

        $this->assertSame(75, $this->productCount($tenant->fresh()));

        $response = $this->actingAs($made['owner'])
            ->postJson($this->productsUrl('acme'), $this->storePayload($made));

        $response->assertStatus(422);
        $response->assertJsonPath('code', 'QUOTA_EXCEEDED');
        $response->assertJsonPath('meta.resource', 'products');
        $response->assertJsonPath('meta.limit', 75);
        $this->assertStringContainsString('75 product', (string) $response->json('message'));

        $this->assertSame(75, $this->productCount($tenant->fresh()));

        // Inertia form posts get the redirect-back variant with errors.
        $this->actingAs($made['owner'])
            ->post($this->productsUrl('acme'), $this->storePayload($made))
            ->assertSessionHasErrors(['products']);
    }

    public function test_plus_300_ok_301st_denied(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'plus-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Ana');

        for ($i = 0; $i < 300; $i++) {
            $this->ownedProduct($tenant, $category, $i);
        }

        $response = $this->actingAs($made['owner'])
            ->postJson($this->productsUrl('acme'), $this->storePayload($made));

        $response->assertStatus(422);
        $response->assertJsonPath('code', 'QUOTA_EXCEEDED');
        $this->assertStringContainsString('300 product', (string) $response->json('message'));
        $this->assertSame(300, $this->productCount($tenant->fresh()));
    }

    public function test_premium_products_unlimited(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'premium-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Ana');

        // Past the standard ceiling; must still succeed on premium.
        for ($i = 0; $i < 80; $i++) {
            $this->ownedProduct($tenant, $category, $i);
        }

        $this->actingAs($made['owner'])
            ->post($this->productsUrl('acme'), $this->storePayload($made))
            ->assertStatus(303);

        $this->get($this->tenantHost('acme', '/yonetim/menu'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('quotas.products.used', 81)
                ->where('quotas.products.limit', null)
                ->where('quotas.products.remaining', null)
                ->where('quotas.products.unlimited', true)
                ->where('quotas.products.canCreate', true));
    }

    public function test_delete_frees_product_quota(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Ana');

        $first = $this->ownedProduct($tenant, $category, 0);
        for ($i = 1; $i < 75; $i++) {
            $this->ownedProduct($tenant, $category, $i);
        }

        $this->actingAs($made['owner'])
            ->postJson($this->productsUrl('acme'), $this->storePayload($made))
            ->assertStatus(422);

        $this->actingAs($made['owner'])
            ->delete($this->tenantHost('acme', '/yonetim/menu/urunler/'.$first->getKey()))
            ->assertStatus(303);

        $this->assertSame(74, $this->productCount($tenant->fresh()));

        $this->actingAs($made['owner'])
            ->post($this->productsUrl('acme'), $this->storePayload($made))
            ->assertStatus(303);

        $this->assertSame(75, $this->productCount($tenant->fresh()));
    }

    public function test_hidden_and_unavailable_products_count(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Gizli');

        for ($i = 0; $i < 25; $i++) {
            $this->ownedProduct($tenant, $category, $i, ['is_visible' => false]);
            $this->ownedProduct($tenant, $category, 100 + $i, ['is_available' => false]);
            $this->ownedProduct($tenant, $category, 200 + $i, ['is_visible' => false, 'is_available' => false]);
        }

        $this->assertSame(75, $this->productCount($tenant->fresh()));

        $this->actingAs($made['owner'])
            ->postJson($this->productsUrl('acme'), $this->storePayload($made))
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTA_EXCEEDED');
    }

    public function test_update_and_visibility_change_work_at_limit(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Ana');

        $target = $this->ownedProduct($tenant, $category, 0);
        for ($i = 1; $i < 75; $i++) {
            $this->ownedProduct($tenant, $category, $i);
        }

        $url = $this->tenantHost('acme', '/yonetim/menu/urunler/'.$target->getKey());

        $this->actingAs($made['owner'])
            ->patch($url, [
                'category_id' => $category->getKey(),
                'name' => 'Güncellenmiş Ürün',
                'price' => '99.99',
            ])
            ->assertStatus(303);

        $this->actingAs($made['owner'])
            ->patch($url, [
                'category_id' => $category->getKey(),
                'name' => 'Güncellenmiş Ürün',
                'price' => '99.99',
                'is_visible' => false,
                'is_available' => false,
            ])
            ->assertStatus(303);

        $this->assertSame(75, $this->productCount($tenant->fresh()));
    }

    public function test_reorder_works_at_limit(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Ana');

        $ids = [];
        for ($i = 0; $i < 75; $i++) {
            $ids[] = (int) $this->ownedProduct($tenant, $category, $i)->getKey();
        }

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/menu/urunler/siralama'), [
                'category_id' => $category->getKey(),
                'ids' => array_reverse($ids),
            ])
            ->assertStatus(303);
    }

    public function test_cross_tenant_category_forge_is_blocked(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activate($madeA, 'standard-monthly');

        $foreign = $this->ownedCategory($madeB['tenant']->fresh(), 'Yabancı');

        $this->actingAs($madeA['owner'])
            ->post($this->productsUrl('acme'), [
                'category_id' => $foreign->getKey(),
                'name' => 'Sızma Ürün',
                'price' => '10.00',
            ])
            ->assertSessionHasErrors(['category_id']);

        $this->assertSame(0, $this->productCount($madeA['tenant']->fresh()));
        $this->assertSame(0, $this->productCount($madeB['tenant']->fresh()));
    }

    public function test_menu_index_exposes_quotas_slice(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made, 'standard-monthly');
        $tenant = $made['tenant']->fresh();
        $category = $this->ownedCategory($tenant, 'Ana');
        $this->ownedProduct($tenant, $category, 0);
        $this->ownedCategory($tenant, 'İkinci');

        $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/menu'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('quotas.products.used', 1)
                ->where('quotas.products.limit', 75)
                ->where('quotas.products.remaining', 74)
                ->where('quotas.products.unlimited', false)
                ->where('quotas.products.canCreate', true)
                ->where('quotas.categories.used', 2)
                ->where('quotas.categories.limit', 10)
                ->where('quotas.categories.remaining', 8)
                ->where('quotas.categories.unlimited', false)
                ->where('quotas.categories.canCreate', true));
    }

    public function test_concurrent_75th_product_race_allows_exactly_one_winner(): void
    {
        $token = strtolower(substr(bin2hex(random_bytes(6)), 0, 12));
        $slug = 'menuq-'.$token;

        $barrierDir = sys_get_temp_dir().'/opencode/menu-quota-race-'.$token;
        if (! mkdir($barrierDir, 0777, true) && ! is_dir($barrierDir)) {
            $this->fail('Could not create race barrier directory: '.$barrierDir);
        }

        $workerScript = base_path('tests/Support/MenuQuotaRaceWorker.php');
        if (! file_exists($workerScript)) {
            $this->removeDirectory($barrierDir, $token);
            $this->fail('Race worker missing: tests/Support/MenuQuotaRaceWorker.php');
        }

        $procs = [];
        try {
            foreach (['a', 'b'] as $id) {
                $pipes = [];
                $proc = proc_open([PHP_BINARY, $workerScript, $id], [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ], $pipes, base_path(), $this->raceWorkerEnv($barrierDir, $id, $slug));
                if (! is_resource($proc)) {
                    $this->fail('Could not spawn race worker '.$id);
                }
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $procs[$id] = ['proc' => $proc, 'pipes' => $pipes];
            }

            $deadline = microtime(true) + 120.0;
            while (microtime(true) < $deadline) {
                if (file_exists($barrierDir.'/result-a.json') && file_exists($barrierDir.'/result-b.json')) {
                    break;
                }
                usleep(100000);
            }

            $results = [];
            foreach (['a', 'b'] as $id) {
                $results[$id] = $this->collectWorkerResult($procs[$id], $barrierDir, $id);
            }

            $this->assertTrue(
                file_exists($barrierDir.'/ready-a') && file_exists($barrierDir.'/ready-b'),
                'Race barrier never synchronized both workers.'
            );

            foreach (['a', 'b'] as $id) {
                $this->assertSame(
                    'responded', $results[$id]['outcome'] ?? 'missing',
                    'Race worker '.$id.' did not complete a kernel request.'
                );
            }

            $statuses = [(int) $results['a']['status'], (int) $results['b']['status']];
            sort($statuses);
            $this->assertSame([303, 422], $statuses, 'Expected exactly one 303 winner and one 422 loser.');

            $loserId = (int) $results['a']['status'] === 422 ? 'a' : 'b';
            $this->assertSame('QUOTA_EXCEEDED', $results[$loserId]['code'] ?? null);

            $tenant = Tenant::query()->where('slug', $slug)->first();
            $this->assertNotNull($tenant, 'Race tenant is missing.');
            $this->assertSame(75, app(QuotaService::class)
                ->usage($tenant->fresh(), ResourceKey::Products));
        } finally {
            foreach ($procs as $entry) {
                if (is_resource($entry['proc'])) {
                    @proc_terminate($entry['proc']);
                    foreach ($entry['pipes'] as $pipe) {
                        if (is_resource($pipe)) {
                            fclose($pipe);
                        }
                    }
                    @proc_close($entry['proc']);
                }
            }
            $this->deleteRaceFixtures($slug);
            $this->removeDirectory($barrierDir, $token);
        }
    }

    /**
     * @return array<string, string>
     */
    private function raceWorkerEnv(string $barrierDir, string $id, string $slug): array
    {
        $path = getenv('PATH');

        return [
            'PATH' => is_string($path) && $path !== '' ? $path : '/usr/bin:/bin',
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://qrmenu.localhost',
            'BASE_DOMAIN' => 'qrmenu.localhost',
            'APP_MAINTENANCE_DRIVER' => 'file',
            'BCRYPT_ROUNDS' => '4',
            'CACHE_STORE' => 'array',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '55432',
            'DB_DATABASE' => (string) ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: 'qrmenu_test'),
            'DB_USERNAME' => 'qrmenu',
            'DB_PASSWORD' => 'qrmenu',
            'DB_URL' => '',
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'PULSE_ENABLED' => 'false',
            'TELESCOPE_ENABLED' => 'false',
            'NIGHTWATCH_ENABLED' => 'false',
            'MENU_QUOTA_BASE_PATH' => base_path(),
            'MENU_QUOTA_BARRIER_DIR' => $barrierDir,
            'MENU_QUOTA_WORKER_ID' => $id,
            'MENU_QUOTA_SLUG' => $slug,
        ];
    }

    /**
     * @param  array{proc: mixed, pipes: array<int, mixed>}  $entry
     * @return array<string, mixed>
     */
    private function collectWorkerResult(array $entry, string $barrierDir, string $id): array
    {
        if (is_resource($entry['proc'])) {
            $status = proc_get_status($entry['proc']);
            if (! empty($status['running'])) {
                @proc_terminate($entry['proc']);
            }
            foreach ($entry['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
        }

        $file = $barrierDir.'/result-'.$id.'.json';
        if (! file_exists($file)) {
            return ['outcome' => 'no-result'];
        }

        /** @var mixed $decoded */
        $decoded = json_decode((string) file_get_contents($file), true);

        return is_array($decoded) ? $decoded : ['outcome' => 'bad-result'];
    }

    /**
     * Worker commits run on separate connections outside the RefreshDatabase
     * parent transaction, so fixtures are deleted explicitly via a dedicated
     * PDO connection scoped to this run's fixture slug.
     */
    private function deleteRaceFixtures(string $slug): void
    {
        if (! str_starts_with($slug, 'menuq-')) {
            throw new RuntimeException('Cleanup guard: refusing to delete non-fixture slug.');
        }

        $pdo = new PDO(
            'pgsql:host=127.0.0.1;port=55432;dbname=qrmenu_test',
            'qrmenu',
            'qrmenu',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $databaseStatement = $pdo->query('select current_database()');
        $this->assertNotFalse($databaseStatement, 'Cleanup guard: could not confirm current_database.');
        $current = $databaseStatement->fetchColumn();
        if ($current !== 'qrmenu_test') {
            throw new RuntimeException('Cleanup guard: refusing to delete outside qrmenu_test.');
        }

        $tenantIds = $pdo->prepare('select id from tenants where slug = ? and slug like \'menuq-%\'');
        $tenantIds->execute([$slug]);
        /** @var list<int> $ids */
        $ids = array_map(intval(...), $tenantIds->fetchAll(PDO::FETCH_COLUMN));

        if ($ids === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("delete from products where tenant_id in ({$placeholders})")->execute($ids);
        $pdo->prepare("delete from categories where tenant_id in ({$placeholders})")->execute($ids);
        $stmt = $pdo->prepare("delete from subscriptions where subscriber_id in ({$placeholders}) and subscriber_type = ?");
        $stmt->execute([...$ids, Tenant::class]);
        $pdo->prepare("delete from users where tenant_id in ({$placeholders})")->execute($ids);
        $pdo->prepare('delete from tenants where slug = ?')->execute([$slug]);
    }

    private function removeDirectory(string $dir, string $token): void
    {
        if (! str_contains($dir, 'menu-quota-race-'.$token)) {
            return;
        }
        foreach ((array) glob($dir.'/*') as $file) {
            if (! is_string($file)) {
                continue;
            }
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($dir);
    }
}
