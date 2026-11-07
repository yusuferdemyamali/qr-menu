<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Safety canary: proves the test process itself is pinned to the disposable
 * PostgreSQL test database. Touches no application tables and creates no
 * users — it only reads back the resolved testing configuration.
 */
class TestEnvironmentGuardTest extends TestCase
{
    public function test_testing_environment_is_forced(): void
    {
        $this->assertSame('testing', config('app.env'));
        $this->assertTrue(app()->environment('testing'));
    }

    public function test_default_database_is_postgres_test_database(): void
    {
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('qrmenu_test', config('database.connections.pgsql.database'));
    }

    public function test_database_url_cannot_redirect_to_another_database(): void
    {
        $dbUrl = config('database.connections.pgsql.url');

        $this->assertTrue($dbUrl === null || $dbUrl === '' || $dbUrl === false);
    }

    public function test_test_connection_reaches_postgres_not_sqlite(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('qrmenu_test', DB::connection()->getDatabaseName());
        $this->assertStringStartsWith('PostgreSQL', (string) DB::selectOne('select version()')->version);
    }

    public function test_test_cache_and_queue_stay_off_real_services(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
    }
}
