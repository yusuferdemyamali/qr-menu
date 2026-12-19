<?php

namespace App\Console\Commands;

use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Media\TenantMediaLedger;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reconcile the tenant_media ledger with durable disk reality (Faz 10.2).
 *
 * Only durable tenant files count: branding/products/pages paths under
 * tenants/{id}/. Renditions are derived cache bytes (never persisted), and
 * platform assets/QR outputs never live under tenants/{id}/ — neither is
 * ever counted here.
 *
 * Tenant-safe: iterates one tenant at a time (or a single --tenant=ID),
 * touches only rows carrying that tenant's id, and never deletes a row it
 * does not understand. Idempotent: re-running over an unchanged disk
 * changes nothing and reports the same totals.
 */
class ReconcileMediaUsage extends Command
{
    protected $signature = 'media:reconcile-usage
        {--tenant= : Only reconcile one tenant id}
        {--dry-run : Report without writing}';

    protected $description = 'Reconcile the tenant_media ledger with real on-disk file sizes';

    /**
     * @var array<int, string>
     */
    private const array FOLDERS = ['branding', 'products', 'pages'];

    public function handle(): int
    {
        if (! Schema::hasTable('tenant_media')) {
            $this->error('tenant_media table is missing; run migrations first.');

            return self::FAILURE;
        }

        try {
            $disk = TenantMediaStorage::disk();
        } catch (Throwable $e) {
            $this->error('Media disk unavailable: '.$e->getMessage());

            return self::FAILURE;
        }

        $tenantOption = $this->option('tenant');
        $dryRun = (bool) $this->option('dry-run');

        $query = Tenant::query()->orderBy('id');

        if ($tenantOption !== null) {
            if (! ctype_digit((string) $tenantOption)) {
                $this->error('The --tenant option must be a numeric tenant id.');

                return self::FAILURE;
            }

            $query->whereKey((int) $tenantOption);
        }

        /** @var array<int> $ids */
        $ids = $query->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($tenantOption !== null && $ids === []) {
            $this->error("Tenant [{$tenantOption}] not found.");

            return self::FAILURE;
        }

        $totalFiles = 0;
        $totalBytes = 0;
        $totalWritten = 0;
        $totalPruned = 0;
        $totalSkipped = 0;

        foreach ($ids as $tenantId) {
            $result = $this->reconcileTenant($tenantId, $dryRun);
            $totalFiles += $result['files'];
            $totalBytes += $result['bytes'];
            $totalWritten += $result['written'];
            $totalPruned += $result['pruned'];
            $totalSkipped += $result['skipped'];

            $this->line(sprintf(
                'tenant=%d files=%d bytes=%d written=%d pruned=%d skipped=%d',
                $tenantId, $result['files'], $result['bytes'], $result['written'], $result['pruned'], $result['skipped']
            ));
        }

        unset($disk);

        $this->info(sprintf(
            '%stenants=%d files=%d bytes=%d written=%d pruned=%d skipped=%d',
            $dryRun ? '[dry-run] ' : '', count($ids), $totalFiles, $totalBytes, $totalWritten, $totalPruned, $totalSkipped
        ));

        return self::SUCCESS;
    }

    /**
     * @return array{files: int, bytes: int, written: int, pruned: int, skipped: int}
     */
    private function reconcileTenant(int $tenantId, bool $dryRun): array
    {
        /** @var array<string, int> $found path => bytes */
        $found = [];
        $listingOk = true;

        foreach (self::FOLDERS as $folder) {
            try {
                $files = TenantMediaStorage::disk()->files('tenants/'.$tenantId.'/'.$folder);
            } catch (Throwable) {
                $listingOk = false;

                continue;
            }

            foreach ($files as $file) {
                $path = (string) $file;

                if (! TenantMediaLedger::isManaged($path, $tenantId)) {
                    continue;
                }

                $found[$path] = TenantMediaLedger::sizeOf($path);
            }
        }

        $written = 0;

        if (! $dryRun) {
            foreach ($found as $path => $bytes) {
                TenantMediaLedger::record($tenantId, $path, $bytes);
                $written++;
            }
        }

        $pruned = 0;
        $skipped = 0;

        // Prune only when every folder listing succeeded: a failed listing
        // must never look like "all files deleted".
        if ($listingOk) {
            $paths = DB::table('tenant_media')->where('tenant_id', $tenantId)->pluck('path');

            foreach ($paths as $stored) {
                $path = (string) $stored;

                if (array_key_exists($path, $found)) {
                    continue;
                }

                // Rows we do not understand (foreign prefixes, unexpected
                // shapes) are left alone and reported, never deleted.
                if (! TenantMediaLedger::isManaged($path, $tenantId)) {
                    $skipped++;

                    continue;
                }

                if (! $dryRun) {
                    TenantMediaLedger::sync($path, $tenantId);
                }

                $pruned++;
            }
        }

        return [
            'files' => count($found),
            'bytes' => array_sum($found),
            'written' => $dryRun ? 0 : $written,
            'pruned' => $pruned,
            'skipped' => $skipped,
        ];
    }
}
