<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bounded pruning of expired rows in the database cache table.
 *
 * The database limiter (security throttles) and any database-backed cache
 * share this table. Laravel deletes an expired row only when that exact
 * key is read again, so throttle buckets for one-off clients would
 * otherwise accumulate forever. Only rows already past their expiration
 * are removed, in bounded batches.
 */
class PruneExpiredCache extends Command
{
    protected $signature = 'cache:prune-expired
        {--store=database : Cache store name whose table is pruned}
        {--limit=5000 : Maximum rows deleted in one run}';

    protected $description = 'Delete expired rows from the database cache table in bounded batches';

    public function handle(): int
    {
        $store = (string) $this->option('store');
        $limit = max(1, (int) $this->option('limit'));
        $table = config('cache.stores.'.$store.'.table');

        if (! is_string($table) || $table === '' || ! Schema::hasTable($table)) {
            $this->error("Cache table for store [{$store}] does not exist.");

            return self::FAILURE;
        }

        $deleted = 0;
        $now = time();

        while ($deleted < $limit) {
            $batch = min(1000, $limit - $deleted);

            $keys = DB::table($table)
                ->where('expiration', '<=', $now)
                ->limit($batch)
                ->pluck('key')
                ->all();

            if ($keys === []) {
                break;
            }

            $removed = DB::table($table)->whereIn('key', $keys)->delete();

            // A concurrent read/rewrite may keep a row alive between the
            // select and the delete; never spin on it.
            if ($removed === 0) {
                break;
            }

            $deleted += $removed;
        }

        $this->info("pruned={$deleted} table={$table}");

        return self::SUCCESS;
    }
}
