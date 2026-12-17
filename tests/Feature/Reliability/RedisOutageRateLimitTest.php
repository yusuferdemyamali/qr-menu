<?php

declare(strict_types=1);

namespace Tests\Feature\Reliability;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Predis\Connection\Parameters;
use Predis\Connection\StreamConnection;
use Predis\TimeoutException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * WS-E / REL-003: a Redis outage must degrade gracefully — throttled
 * authentication POSTs stay controlled (422/429), never a raw 500, and
 * throttling is never silently bypassed (fail-open). The limiter lives
 * on its own store (database by default), separated from volatile cache.
 *
 * Redis failure is simulated by pointing the Redis connections at a dead
 * port — no shared container is stopped.
 */
class RedisOutageRateLimitTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
    }

    private function simulateRedisOutage(): void
    {
        config([
            'database.redis.default.port' => 6399,
            'database.redis.cache.port' => 6399,
            'cache.default' => 'redis',
        ]);

        Redis::purge('default');
        Redis::purge('cache');
    }

    public function test_limiter_store_is_database_by_default_not_the_cache_store(): void
    {
        $this->assertSame('database', config('cache.limiter'));
    }

    public function test_tenant_login_survives_redis_outage_and_still_throttles(): void
    {
        $this->simulateRedisOutage();

        $made = $this->businessWithPassword('acme');
        $url = $this->tenantHost('acme', '/yonetim/giris');
        $headers = ['Accept' => 'application/json'];

        // Not 500: the throttle now runs on the database store, so a dead
        // Redis cannot break the login POST path.
        for ($i = 0; $i < 5; $i++) {
            $this->post($url, ['email' => $made['owner']->email, 'password' => 'yanlis-sifre-456'], $headers)
                ->assertStatus(422);
        }

        // ...and security is not bypassed: the limiter still trips.
        $this->post($url, ['email' => $made['owner']->email, 'password' => 'yanlis-sifre-456'], $headers)
            ->assertStatus(429);
    }

    public function test_failover_limiter_store_falls_back_to_database_when_redis_is_dead(): void
    {
        $this->simulateRedisOutage();
        config(['cache.limiter' => 'limiter-failover']);

        $made = $this->businessWithPassword('acme');
        $url = $this->tenantHost('acme', '/yonetim/giris');
        $headers = ['Accept' => 'application/json'];

        for ($i = 0; $i < 5; $i++) {
            $this->post($url, ['email' => $made['owner']->email, 'password' => 'yanlis-sifre-456'], $headers)
                ->assertStatus(422);
        }

        $this->post($url, ['email' => $made['owner']->email, 'password' => 'yanlis-sifre-456'], $headers)
            ->assertStatus(429);
    }

    public function test_redis_connection_failure_renders_controlled_503_without_stack_trace(): void
    {
        $this->simulateRedisOutage();

        Route::get('/__ws_e_redis_probe', fn () => Cache::store('redis')->get('probe'));

        $response = $this->getJson('http://'.config('app.base_domain').'/__ws_e_redis_probe');

        $response->assertStatus(503)->assertJsonPath('message', __('errors.503.message'));
        $this->assertStringNotContainsString('Predis', $response->getContent());
        $this->assertStringNotContainsString('Stack trace', $response->getContent());
    }

    public function test_redis_timeout_exception_renders_controlled_503_with_correlation_id(): void
    {
        // Blackholed-Redis path: Predis raises TimeoutException (not
        // ConnectionException) once read/write timeouts expire.
        Route::get('/__ws_e_redis_timeout_probe', function (): void {
            throw new TimeoutException(
                new StreamConnection(new Parameters(['host' => '127.0.0.1', 'port' => 6399])),
            );
        });

        $response = $this->getJson('http://'.config('app.base_domain').'/__ws_e_redis_timeout_probe');

        $response->assertStatus(503)->assertJsonPath('message', __('errors.503.message'));
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
        $this->assertStringNotContainsString('Predis', $response->getContent());
    }

    public function test_database_connection_failure_renders_controlled_503(): void
    {
        Route::get('/__ws_e_db_probe', function () {
            DB::connection()->select('select 1');

            return 'ok';
        });

        $originalPort = config('database.connections.pgsql.port');

        config(['database.connections.pgsql.port' => 6399]);
        DB::purge('pgsql');

        $response = $this->getJson('http://'.config('app.base_domain').'/__ws_e_db_probe');

        $response->assertStatus(503)->assertJsonPath('message', __('errors.503.message'));
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());

        // Restore the real connection so RefreshDatabase teardown can roll back.
        config(['database.connections.pgsql.port' => $originalPort]);
        DB::purge('pgsql');
    }
}
