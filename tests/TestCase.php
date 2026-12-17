<?php

namespace Tests;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\AssertionFailedError;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // Resolved guard runs here — AFTER the application boots but BEFORE
        // this instance is returned, so setUpTraits (RefreshDatabase) can
        // never run against a wrong database first.
        $this->guardTestDatabase($app);

        return $app;
    }

    protected function setUp(): void
    {
        // Raw preboot guard: the raw environment must already point at the
        // disposable test database before anything boots.
        $rawDatabase = $_SERVER['DB_DATABASE'] ?? $_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE');

        // Disposable test databases only: the canonical `qrmenu_test` or a
        // per-lane `qrmenu_test_<lane>` twin (parallel remediation lanes
        // must never share a refresh target). Anything else is refused.
        if (! self::isTestDatabase(is_string($rawDatabase) ? $rawDatabase : null)) {
            throw new AssertionFailedError(
                'Refusing to boot tests: DB_DATABASE must be [qrmenu_test|qrmenu_test_*], got ['.var_export($rawDatabase, true).'].'
            );
        }

        parent::setUp();

        // WS-E made the rate limiter DB-backed by default. Committed
        // cache rows (race-worker subprocesses, non-transactional tests)
        // would otherwise bleed throttle counters across tests within
        // the decay window. Each test starts from an empty cache table.
        if (Schema::hasTable('cache')) {
            DB::table('cache')->delete();
        }
    }

    private function guardTestDatabase($app): void
    {
        $fail = static function (string $reason): never {
            throw new AssertionFailedError(
                "Refusing to run tests: {$reason} Expected [APP_ENV=testing, pgsql.qrmenu_test, empty DB_URL]."
            );
        };

        if ($app->environment() !== 'testing') {
            $fail("APP_ENV is [{$app->environment()}].");
        }

        /** @var Repository $config */
        $config = $app['config'];
        $connection = (string) $config->get('database.default');

        if ($connection !== 'pgsql') {
            $fail("database.default is [{$connection}], only [pgsql] is supported.");
        }

        $database = (string) $config->get("database.connections.{$connection}.database");

        if (! self::isTestDatabase($database)) {
            $fail("resolved database is [{$database}].");
        }

        $dbUrl = $config->get('database.connections.pgsql.url');

        if ($dbUrl !== null && $dbUrl !== '' && $dbUrl !== false) {
            $fail('DB_URL is set and may resolve another database.');
        }
    }

    private static function isTestDatabase(?string $database): bool
    {
        return $database === 'qrmenu_test'
            || ($database !== null && str_starts_with($database, 'qrmenu_test_'));
    }
}
