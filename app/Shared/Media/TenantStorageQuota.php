<?php

namespace App\Shared\Media;

use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use InvalidArgumentException;

/**
 * Net-delta storage gate (Faz 10.2 STORAGE).
 *
 * Uploads reserve quota with QuotaService::assertCanCreate on
 * ResourceKey::StorageBytes, where the "count" is BYTES: usage + delta must
 * fit the plan limit (standard 250MB / plus 1GB / premium 5GB, read via
 * EntitlementService — never hardcoded here). A replace passes its NET
 * delta (new bytes minus freed bytes): e.g. 248MB used including a 3MB old
 * file allows a 4MB replacement (net +1MB, total 249MB <= 250MB) while a
 * 6MB file for the same slot is denied.
 *
 * Deletes/removals never gate: freed bytes only shrink usage, so the delta
 * is <= 0 and the check passes trivially. Call inside the tenant-locked
 * (lockForUpdate) transaction together with the ledger reserve; the
 * QuotaExceededException aborts the transaction and the caller compensates
 * by deleting the already-staged file (no orphans, no usage change).
 *
 * Per-file ceilings (logo/cover/product/page image max KB + MIME +
 * dimensions) stay enforced by request validation BEFORE this gate, so a
 * single file can never exceed its per-file max even on premium 5GB.
 */
final class TenantStorageQuota
{
    public static function assertDelta(QuotaService $quotas, Tenant $tenant, int $newBytes, int $freedBytes = 0): void
    {
        if ($newBytes < 0 || $freedBytes < 0) {
            throw new InvalidArgumentException('Storage byte counts must not be negative.');
        }

        $delta = $newBytes - $freedBytes;

        if ($delta <= 0) {
            return;
        }

        $quotas->assertCanCreate($tenant, ResourceKey::StorageBytes, $delta);
    }
}
