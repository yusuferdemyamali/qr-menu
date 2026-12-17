<?php

declare(strict_types=1);

namespace Tests\Feature\Reliability;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * WS-E / REL-003 follow-up: expired database cache/limiter rows are pruned
 * in bounded batches (Laravel only deletes an expired entry when that exact
 * key is read again, so one-off throttle buckets would accumulate).
 */
class PruneExpiredCacheTest extends TestCase
{
    public function test_expired_rows_are_pruned_in_bounded_batches_and_live_rows_kept(): void
    {
        $table = (string) config('cache.stores.database.table', 'cache');
        $prefix = 'prune-test-';
        $now = time();

        DB::table($table)->insert([
            ['key' => $prefix.'expired-a', 'value' => 'x', 'expiration' => $now - 60],
            ['key' => $prefix.'expired-b', 'value' => 'x', 'expiration' => $now - 30],
            ['key' => $prefix.'expired-c', 'value' => 'x', 'expiration' => $now - 1],
            ['key' => $prefix.'live', 'value' => 'x', 'expiration' => $now + 3600],
        ]);

        $this->assertSame(0, Artisan::call('cache:prune-expired', ['--limit' => 2]));

        // Exactly two expired rows removed; the third and the live row stay.
        $this->assertSame(2, DB::table($table)->where('key', 'like', $prefix.'%')->count());

        $this->assertSame(0, Artisan::call('cache:prune-expired'));

        $remaining = DB::table($table)->where('key', 'like', $prefix.'%')->pluck('key')->all();
        $this->assertSame([$prefix.'live'], $remaining);
    }
}
