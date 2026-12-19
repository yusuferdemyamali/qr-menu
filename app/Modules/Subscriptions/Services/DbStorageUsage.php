<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Contracts\StorageUsageProvider;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default storage meter: sums the code-owned tenant_media ledger
 * (tenant_id + path unique + bytes). A later storage lane writes ledger
 * rows on upload/delete; this class only reads.
 *
 * Unknown/missing table reads as 0 (fail open on metering, never on
 * authorization — the limit check itself still applies).
 */
final class DbStorageUsage implements StorageUsageProvider
{
    public function bytesFor(Tenant $tenant): int
    {
        if (! Schema::hasTable('tenant_media')) {
            return 0;
        }

        return (int) DB::table('tenant_media')
            ->where('tenant_id', $tenant->getKey())
            ->sum('bytes');
    }
}
