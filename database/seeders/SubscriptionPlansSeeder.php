<?php

namespace Database\Seeders;

use App\Modules\Subscriptions\Services\PlanCatalogSync;
use Illuminate\Database\Seeder;

/**
 * Syncs the code-owned subscription catalog (plans + features) into the
 * database. Idempotent: re-running never duplicates, never changes plan
 * ids, and never touches subscriptions (dates and history are preserved).
 *
 * Deliberately NOT called from DatabaseSeeder (which stays a no-op for the
 * MVP): run explicitly with `php artisan db:seed --class=SubscriptionPlansSeeder`.
 * The first-activation endpoint also ensures the sync, so activation works
 * even if this seeder was never run.
 */
class SubscriptionPlansSeeder extends Seeder
{
    public function run(): void
    {
        PlanCatalogSync::sync();
    }
}
