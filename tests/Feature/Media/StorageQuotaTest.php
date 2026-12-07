<?php

namespace Tests\Feature\Media;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Media\TenantMediaLedger;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;
use Throwable;

/**
 * Storage quota enforcement (Faz 10.2 STORAGE lane).
 *
 * Metering reads the tenant_media ledger (DbStorageUsage); limits come from
 * the plan catalog via EntitlementService (standard 250MB / plus 1GB /
 * premium 5GB — never hardcoded here). All sizes are server-side
 * (disk->size() of durable files); per-file ceilings stay enforced by
 * request validation; renditions are derived cache bytes and never count.
 */
class StorageQuotaTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    private const int MB = 1024 * 1024;

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['business.media_disk' => 'local']);
        config(['subscription.activation_mode' => 'simulated']);
        config(['subscriptions.legacy_cutoff' => null]);
        Storage::fake('local');
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function activate(array $made, string $planSlug): Tenant
    {
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), $planSlug);

        return $made['tenant']->fresh();
    }

    private function png(string $name = 'urun.png', int $width = 100, int $height = 100): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height);
    }

    /**
     * A still-valid image whose REAL on-disk size is exactly $bytes
     * (trailing zero bytes do not disturb getimagesize/dimensions checks).
     */
    private function sizedPng(string $name, int $bytes): UploadedFile
    {
        $file = UploadedFile::fake()->image($name);
        $path = $file->getRealPath();
        $this->assertNotFalse($path);
        $current = (int) filesize($path);

        if ($current < $bytes) {
            file_put_contents($path, str_repeat('0', $bytes - $current), FILE_APPEND);
            clearstatcache(true, $path);
        }

        $this->assertSame($bytes, (int) filesize($path));

        return $file;
    }

    /**
     * @param  array{tenant: Tenant, owner: User}  $made
     */
    private function ownedCategory(array $made, string $name = 'Fotoğraflılar'): Category
    {
        $made['tenant']->makeCurrent();

        try {
            return Category::query()->create(['name' => $name]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function quotas(): QuotaService
    {
        return app(QuotaService::class);
    }

    private function usage(Tenant $tenant): int
    {
        return $this->quotas()->usage($tenant->fresh(), ResourceKey::StorageBytes);
    }

    /**
     * @return array{rows: int, bytes: int}
     */
    private function ledger(Tenant $tenant): array
    {
        $rows = DB::table('tenant_media')->where('tenant_id', $tenant->getKey())->get(['bytes']);

        return ['rows' => $rows->count(), 'bytes' => (int) $rows->sum('bytes')];
    }

    /**
     * Mock bulk usage without real files (ledger is the meter).
     */
    private function seedLedgerBytes(Tenant $tenant, int $bytes): void
    {
        DB::table('tenant_media')->insert([
            'tenant_id' => $tenant->getKey(),
            'path' => 'tenants/'.$tenant->getKey().'/products/00000000-0000-0000-0000-000000000001.png',
            'bytes' => $bytes,
        ]);
    }

    public function test_storage_limits_follow_plan_catalog(): void
    {
        $standard = $this->activate($this->makeBusiness('stqstd'), 'standard-monthly');
        $plus = $this->activate($this->makeBusiness('stqplus'), 'plus-monthly');
        $premium = $this->activate($this->makeBusiness('stqprm'), 'premium-monthly');

        $q = $this->quotas();

        $this->assertSame(250 * self::MB, $q->limit($standard, ResourceKey::StorageBytes));
        $this->assertSame(1024 * self::MB, $q->limit($plus, ResourceKey::StorageBytes));
        $this->assertSame(5 * 1024 * self::MB, $q->limit($premium, ResourceKey::StorageBytes));

        $this->assertFalse($q->unlimited($standard, ResourceKey::StorageBytes));
        $this->assertSame(0, $q->usage($standard, ResourceKey::StorageBytes));
        $this->assertSame(250 * self::MB, $q->remaining($standard, ResourceKey::StorageBytes));
    }

    public function test_upload_within_limit_records_real_server_size(): void
    {
        $made = $this->makeBusiness('stqup');
        $tenant = $this->activate($made, 'standard-monthly');
        $category = $this->ownedCategory($made);

        // Another tenant's bytes must never leak into this tenant's usage.
        $other = $this->makeBusiness('stqoth');
        $this->seedLedgerBytes($other['tenant'], 12345);

        $size = 512 * 1024;

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('stqup', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Kotalı Ürün',
                'price' => '20.00',
                'image' => $this->sizedPng('urun.png', $size),
            ])
            ->assertStatus(303);

        $tenant->makeCurrent();

        try {
            $product = Product::query()->where('name', 'Kotalı Ürün')->firstOrFail();
            $path = (string) $product->getAttribute('image_path');
        } finally {
            Tenant::forgetCurrent();
        }

        $diskSize = TenantMediaStorage::disk()->size($path);

        $this->assertSame($size, $diskSize);

        $row = DB::table('tenant_media')->where('path', $path)->first();

        $this->assertNotNull($row);
        $this->assertSame($tenant->getKey(), (int) $row->tenant_id);
        $this->assertSame($size, (int) $row->bytes);
        $this->assertSame($size, $this->usage($tenant));

        // Real file on a real (fake-local) disk agrees with the ledger.
        $this->assertSame($size, (int) filesize((string) TenantMediaStorage::disk()->path($path)));

        // Other tenant untouched and excluded.
        $this->assertSame(12345, $this->usage($other['tenant']->fresh()));
    }

    public function test_upload_over_limit_is_rejected_with_422_and_changes_nothing(): void
    {
        $made = $this->makeBusiness('stqover');
        $tenant = $this->activate($made, 'standard-monthly');
        $category = $this->ownedCategory($made);

        $this->seedLedgerBytes($tenant, 249 * self::MB);
        $this->assertSame(249 * self::MB, $this->usage($tenant));

        $before = $this->ledger($tenant);

        $response = $this->actingAs($made['owner'])
            ->postJson($this->tenantHost('stqover', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Taşan Ürün',
                'price' => '20.00',
                'image' => $this->sizedPng('urun.png', (int) (1.5 * self::MB)),
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('code', 'QUOTA_EXCEEDED');
        $response->assertJsonPath('meta.resource', 'storage_bytes');
        $response->assertJsonPath('meta.limit', 250 * self::MB);

        // Failed upload changes nothing: no rows, no file, no product.
        $this->assertSame($before, $this->ledger($tenant));
        $this->assertSame(249 * self::MB, $this->usage($tenant));
        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$tenant->getKey().'/products'));

        $tenant->makeCurrent();

        try {
            $this->assertSame(0, Product::query()->count());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_replace_cover_uses_net_delta(): void
    {
        $made = $this->makeBusiness('stqrep');
        $tenant = $this->activate($made, 'standard-monthly');

        $old = 3 * self::MB;

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('stqrep', '/yonetim/isletme-ayarlari'), [
                'name' => 'Kafe',
                'cover' => $this->sizedPng('eski.png', $old),
            ])
            ->assertStatus(303);

        $oldPath = (string) $tenant->fresh()->getAttribute('cover_path');
        $this->assertSame($old, $this->usage($tenant));

        // Mock bulk usage so the ledger (incl. the real 3MB file) is ~249MB.
        $this->seedLedgerBytes($tenant, 246 * self::MB);
        $this->assertSame(249 * self::MB, $this->usage($tenant));

        // 248MB used + 3MB old -> 4MB new: net 249MB <= 250MB, allowed.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('stqrep', '/yonetim/isletme-ayarlari'), [
                'name' => 'Kafe',
                'cover' => $this->sizedPng('yeni.png', 4 * self::MB),
            ])
            ->assertStatus(303)
            ->assertSessionHas('status', 'İşletme bilgileri kaydedildi.');

        $newPath = (string) $tenant->fresh()->getAttribute('cover_path');

        $this->assertNotSame($oldPath, $newPath);
        $this->assertSame(250 * self::MB, $this->usage($tenant));
        $this->assertFalse(TenantMediaStorage::disk()->exists($oldPath));
        $this->assertSame(0, DB::table('tenant_media')->where('path', $oldPath)->count());
        $this->assertSame(4 * self::MB, (int) DB::table('tenant_media')->where('path', $newPath)->value('bytes'));

        // Same slot with a 5MB file: net 251MB > 250MB, denied; old stays.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('stqrep', '/yonetim/isletme-ayarlari'), [
                'name' => 'Kafe',
                'cover' => $this->sizedPng('dev.png', 5 * self::MB),
            ])
            ->assertSessionHasErrors(['storage_bytes']);

        $this->assertSame($newPath, (string) $tenant->fresh()->getAttribute('cover_path'));
        $this->assertSame(250 * self::MB, $this->usage($tenant));
        $this->assertTrue(TenantMediaStorage::disk()->exists($newPath));
    }

    public function test_delete_frees_bytes(): void
    {
        $made = $this->makeBusiness('stqdel');
        $tenant = $this->activate($made, 'standard-monthly');
        $category = $this->ownedCategory($made);

        $size = 512 * 1024;

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('stqdel', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Silinecek',
                'price' => '20.00',
                'image' => $this->sizedPng('urun.png', $size),
            ])
            ->assertStatus(303);

        $tenant->makeCurrent();

        try {
            $product = Product::query()->where('name', 'Silinecek')->firstOrFail();
            $path = (string) $product->getAttribute('image_path');
            $productId = (int) $product->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        $this->assertSame($size, $this->usage($tenant));

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('stqdel', "/yonetim/menu/urunler/{$productId}"), [
                'category_id' => $category->getKey(),
                'name' => 'Silinecek',
                'price' => '20.00',
                'remove_image' => true,
            ])
            ->assertStatus(303);

        $this->assertSame(0, $this->usage($tenant));
        $this->assertSame(0, DB::table('tenant_media')->where('path', $path)->count());
        $this->assertFalse(TenantMediaStorage::disk()->exists($path));
    }

    public function test_failed_delete_frees_nothing(): void
    {
        $made = $this->makeBusiness('stqfail');
        $tenant = $this->activate($made, 'standard-monthly');
        $category = $this->ownedCategory($made);

        $size = 256 * 1024;

        $this->actingAs($made['owner'])
            ->post($this->tenantHost('stqfail', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Bozuk Silme',
                'price' => '20.00',
                'image' => $this->sizedPng('urun.png', $size),
            ])
            ->assertStatus(303);

        $tenant->makeCurrent();

        try {
            $product = Product::query()->where('name', 'Bozuk Silme')->firstOrFail();
            $path = (string) $product->getAttribute('image_path');
            $productId = (int) $product->getKey();
        } finally {
            Tenant::forgetCurrent();
        }

        // Force the object-store delete to fail while reads pass through.
        $real = Storage::disk('local');
        $spy = \Mockery::mock($real)->makePartial();
        $spy->shouldReceive('delete')->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($spy);

        // Deletion failure keeps the success; the file and its ledger row stay.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('stqfail', "/yonetim/menu/urunler/{$productId}"), [
                'category_id' => $category->getKey(),
                'name' => 'Bozuk Silme',
                'price' => '20.00',
                'remove_image' => true,
            ])
            ->assertStatus(303);

        $this->assertTrue(TenantMediaStorage::disk()->exists($path));
        $this->assertSame(1, DB::table('tenant_media')->where('path', $path)->count());
        $this->assertSame($size, $this->usage($tenant));
    }

    public function test_single_file_max_survives_premium(): void
    {
        $made = $this->makeBusiness('stqprem');
        $tenant = $this->activate($made, 'premium-monthly');
        $category = $this->ownedCategory($made);

        // Premium allows 5GB total, but one product file can never pass 2MB.
        $this->actingAs($made['owner'])
            ->post($this->tenantHost('stqprem', '/yonetim/menu/urunler'), [
                'category_id' => $category->getKey(),
                'name' => 'Dev Ürün',
                'price' => '20.00',
                'image' => $this->sizedPng('dev.png', 3 * self::MB),
            ])
            ->assertSessionHasErrors(['image']);

        $this->assertSame(0, $this->usage($tenant));
        $this->assertSame(0, $this->ledger($tenant)['rows']);
        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$tenant->getKey().'/products'));
    }

    public function test_settings_page_exposes_storage_slice(): void
    {
        $made = $this->makeBusiness('stqset');
        $tenant = $this->activate($made, 'standard-monthly');

        $this->actingAs($made['owner'])
            ->get($this->tenantHost('stqset', '/yonetim/isletme-ayarlari'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('business/settings')
                ->where('storage.usedBytes', 0)
                ->where('storage.limit', 250 * self::MB)
                ->where('storage.remaining', 250 * self::MB)
                ->where('storage.unlimited', false));

        $this->assertSame(0, $this->usage($tenant));
    }

    public function test_ledger_sync_keeps_row_when_file_still_exists(): void
    {
        $made = $this->makeBusiness('stqsync');
        $tenant = $this->activate($made, 'standard-monthly');

        $path = 'tenants/'.$tenant->getKey().'/products/11111111-1111-1111-1111-111111111111.png';
        Storage::disk('local')->put($path, str_repeat('x', 1024));

        TenantMediaLedger::record((int) $tenant->getKey(), $path);
        $this->assertSame(1024, $this->usage($tenant));

        // File still on disk (delete failure, still referenced, ...): sync
        // refreshes but never drops — a failed delete frees nothing.
        TenantMediaLedger::sync($path, (int) $tenant->getKey());

        $this->assertSame(1, DB::table('tenant_media')->where('path', $path)->count());
        $this->assertSame(1024, $this->usage($tenant));

        // File actually gone: sync drops the row and frees the bytes.
        Storage::disk('local')->delete($path);
        TenantMediaLedger::sync($path, (int) $tenant->getKey());

        $this->assertSame(0, DB::table('tenant_media')->where('path', $path)->count());
        $this->assertSame(0, $this->usage($tenant));
    }

    public function test_backfill_reconciles_and_is_idempotent(): void
    {
        $made = $this->makeBusiness('stqbf');
        $tenant = $this->activate($made, 'plus-monthly');
        $tenantId = (int) $tenant->getKey();

        // Real file with no ledger row.
        $orphan = 'tenants/'.$tenantId.'/products/22222222-2222-2222-2222-222222222222.png';
        Storage::disk('local')->put($orphan, str_repeat('y', 2048));

        // Ledger row with no file.
        $ghost = 'tenants/'.$tenantId.'/products/33333333-3333-3333-3333-333333333333.png';
        DB::table('tenant_media')->insert(['tenant_id' => $tenantId, 'path' => $ghost, 'bytes' => 4096]);

        $this->artisan('media:reconcile-usage')->assertExitCode(0);

        $this->assertSame(2048, $this->usage($tenant));
        $this->assertSame(0, DB::table('tenant_media')->where('path', $ghost)->count());
        $this->assertSame(2048, (int) DB::table('tenant_media')->where('path', $orphan)->value('bytes'));

        $before = $this->ledger($tenant);

        // Second run over an unchanged disk: same totals, nothing pruned.
        $this->artisan('media:reconcile-usage', ['--tenant' => (string) $tenantId])->assertExitCode(0);

        $this->assertSame($before, $this->ledger($tenant));
        $this->assertSame(2048, $this->usage($tenant));
    }

    public function test_concurrent_uploads_capped(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required for the parallel upload test.');
        }

        $made = $this->makeBusiness('stqrace');
        $tenant = $this->activate($made, 'standard-monthly');
        $tenantId = (int) $tenant->getKey();
        $categoryId = $this->ownedCategory($made)->getKey();

        $limit = 250 * self::MB;
        $fileBytes = 1 * self::MB;

        // One file fits (249MB + 1MB <= 250MB); two together must not.
        $this->seedLedgerBytes($tenant, 249 * self::MB);

        // Commit the test transaction so the forked children (separate
        // PostgreSQL connections) can see the fixtures. Manual cleanup in
        // the finally block removes every committed row; the transaction is
        // re-armed afterwards so tearDown still has something to roll back.
        DB::connection()->commit();

        $tag = 'stqrace'.getmypid();
        $resultFiles = [sys_get_temp_dir().'/'.$tag.'-0.json', sys_get_temp_dir().'/'.$tag.'-1.json'];

        try {
            DB::disconnect();

            $pids = [];

            for ($i = 0; $i < 2; $i++) {
                $resultFile = $resultFiles[$i];
                $pid = pcntl_fork();

                if ($pid === -1) {
                    $this->fail('pcntl_fork failed.');
                }

                if ($pid === 0) {
                    // Child: separate process, separate DB connection, same
                    // app. The tenant row lock serializes check+reserve.
                    try {
                        $response = $this->actingAs($made['owner'])
                            ->post($this->tenantHost('stqrace', '/yonetim/menu/urunler'), [
                                'category_id' => $categoryId,
                                'name' => 'Yarış '.$i.' '.uniqid(),
                                'price' => '20.00',
                                'image' => $this->sizedPng("yaris{$i}.png", $fileBytes),
                            ]);

                        file_put_contents($resultFile, (string) json_encode(['status' => $response->status()]));
                    } catch (Throwable $e) {
                        file_put_contents($resultFile, (string) json_encode(['error' => $e->getMessage()]));
                    }

                    exit(0);
                }

                $pids[] = $pid;
            }

            foreach ($pids as $pid) {
                pcntl_waitpid($pid, $status);
            }

            $statuses = [];

            foreach ($resultFiles as $resultFile) {
                $decoded = json_decode((string) @file_get_contents($resultFile), true);
                $statuses[] = is_array($decoded) && isset($decoded['status']) ? (int) $decoded['status'] : -1;
            }

            $successes = count(array_filter($statuses, fn (int $s): bool => $s === 303));

            $this->assertSame(1, $successes, 'Exactly one of the two near-limit uploads must succeed: '.json_encode($statuses));

            $final = $this->usage($tenant->fresh());

            $this->assertLessThanOrEqual($limit, $final);
            $this->assertSame(249 * self::MB + $fileBytes, $final);

            // The loser compensates its staged file: exactly one new file.
            $this->assertCount(1, Storage::disk('local')->allFiles('tenants/'.$tenantId.'/products'));
        } finally {
            foreach ($resultFiles as $resultFile) {
                @unlink($resultFile);
            }

            $this->cleanupTenantCommitted($tenantId);

            if (DB::transactionLevel() === 0) {
                DB::beginTransaction();
            }
        }
    }

    /**
     * Remove every row the concurrency test committed (it runs outside the
     * test transaction so forked connections can see the fixtures).
     */
    private function cleanupTenantCommitted(int $tenantId): void
    {
        $subscriptions = (string) config('laravel-subscriptions.tables.subscriptions', 'subscriptions');
        $usageTable = (string) config('laravel-subscriptions.tables.subscription_usage', 'subscription_usage');

        $subIds = DB::table($subscriptions)
            ->where('subscriber_type', Tenant::class)
            ->where('subscriber_id', $tenantId)
            ->pluck('id')
            ->all();

        if ($subIds !== [] && Schema::hasTable($usageTable)) {
            DB::table($usageTable)->whereIn('subscription_id', $subIds)->delete();
        }

        DB::table($subscriptions)
            ->where('subscriber_type', Tenant::class)
            ->where('subscriber_id', $tenantId)
            ->delete();

        DB::table('tenant_media')->where('tenant_id', $tenantId)->delete();
        DB::table('users')->where('tenant_id', $tenantId)->delete();
        DB::table('tenants')->where('id', $tenantId)->delete();
    }
}
