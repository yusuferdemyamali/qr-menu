<?php

namespace App\Shared\Media;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Code-owned storage ledger for the tenant_media table (Faz 10.2 STORAGE).
 *
 * One row per durable tenant file: (tenant_id, path unique, bytes). The
 * DbStorageUsage meter sums these rows, so QuotaService sees exactly what
 * this ledger records — never a live R2/disk listing, never client input.
 *
 * Decisions (deliberate, minimal):
 * - Only durable tenant files count: branding/products/pages paths under
 *   tenants/{id}/ (isManaged). Renditions are derived bytes served from
 *   cache/memory and never persisted to the media disk, so they are NOT
 *   counted. Platform assets and QR outputs never live under tenants/{id}/
 *   and are never counted.
 * - No double-free by construction: the path column is unique, so a file
 *   referenced twice (two products sharing one path, logo == cover) has
 *   exactly ONE row. record() upserts; callers delete the physical file
 *   only when no live reference remains (existing deleteIfUnreferenced
 *   guards), then sync() drops the row only when the file is actually
 *   gone. A failed delete leaves the file behind, so sync() re-upserts the
 *   row and frees nothing.
 * - Sizes are always server-side: disk->size() of the durable staged file
 *   (or the durable old file for freed bytes). UploadedFile::getSize() and
 *   any client-reported size are never trusted for quota math.
 */
final class TenantMediaLedger
{
    public static function isManaged(string $path, int $tenantId): bool
    {
        return TenantMediaPath::isOwnedBy($path, $tenantId)
            || TenantMediaPath::isProductOwnedBy($path, $tenantId)
            || TenantMediaPath::isPageOwnedBy($path, $tenantId);
    }

    /**
     * Server-side byte size of a durable file; 0 when missing/unreadable.
     */
    public static function sizeOf(string $path): int
    {
        try {
            $disk = TenantMediaStorage::disk();

            if (! $disk->exists($path)) {
                return 0;
            }

            $size = $disk->size($path);

            return $size >= 0 ? $size : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param  array<int, string>  $paths
     */
    public static function sizesOf(array $paths): int
    {
        $total = 0;

        foreach ($paths as $path) {
            $total += self::sizeOf((string) $path);
        }

        return $total;
    }

    /**
     * Reserve/track one durable file. Upsert by unique path: a file
     * referenced twice keeps a single row (never double-counted). Must be
     * called INSIDE the tenant-locked transaction that also passes the
     * quota gate, so concurrent uploads serialize on the tenant row lock
     * and the second checker sees the first reserver's committed row.
     */
    public static function record(int $tenantId, string $path, ?int $bytes = null): void
    {
        if (! self::isManaged($path, $tenantId)) {
            return;
        }

        if (! Schema::hasTable('tenant_media')) {
            return;
        }

        $bytes ??= self::sizeOf($path);

        DB::table('tenant_media')->updateOrInsert(
            ['path' => $path],
            ['tenant_id' => $tenantId, 'bytes' => max(0, $bytes), 'updated_at' => now()]
        );
    }

    /**
     * Reconcile one path after a delete attempt: file gone (deleted or was
     * already missing) drops the row and frees quota; file still present
     * (delete failure, or still referenced elsewhere) re-upserts the row
     * with the real size and frees nothing.
     */
    public static function sync(string $path, int $tenantId): void
    {
        if (! self::isManaged($path, $tenantId)) {
            return;
        }

        if (! Schema::hasTable('tenant_media')) {
            return;
        }

        if (self::existsOnDisk($path)) {
            self::record($tenantId, $path);

            return;
        }

        DB::table('tenant_media')
            ->where('path', $path)
            ->where('tenant_id', $tenantId)
            ->delete();
    }

    private static function existsOnDisk(string $path): bool
    {
        try {
            return TenantMediaStorage::disk()->exists($path);
        } catch (Throwable) {
            // Fail closed: an unreadable disk keeps the row (never free
            // quota we cannot verify). The backfill reconciles later.
            return true;
        }
    }
}
