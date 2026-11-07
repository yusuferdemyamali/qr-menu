<?php

namespace Tests;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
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

        if ($rawDatabase !== 'qrmenu_test') {
            throw new AssertionFailedError(
                'Refusing to boot tests: DB_DATABASE must be [qrmenu_test], got ['.var_export($rawDatabase, true).'].'
            );
        }

        parent::setUp();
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

        if ($database !== 'qrmenu_test') {
            $fail("resolved database is [{$database}].");
        }

        $dbUrl = $config->get('database.connections.pgsql.url');

        if ($dbUrl !== null && $dbUrl !== '' && $dbUrl !== false) {
            $fail('DB_URL is set and may resolve another database.');
        }
    }
}
