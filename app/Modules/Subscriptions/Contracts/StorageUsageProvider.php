<?php

namespace App\Modules\Subscriptions\Contracts;

use App\Modules\Tenancy\Models\Tenant;

/**
 * Measures a tenant's stored media bytes (Faz 10.2).
 *
 * The default binding (DbStorageUsage) sums the code-owned tenant_media
 * ledger table. A later storage lane fills that ledger on upload/delete;
 * tests mock this contract and never touch R2 listings.
 */
interface StorageUsageProvider
{
    public function bytesFor(Tenant $tenant): int;
}
