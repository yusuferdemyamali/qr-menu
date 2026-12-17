<?php

declare(strict_types=1);

namespace Tests\Feature\Reliability;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/**
 * WS-E / REL-003: `/up` stays a pure liveness probe (no dependency
 * checks), while `/ready` reports real serving readiness: database
 * required, Redis degradable (throttles/sessions are DB-backed).
 * Host validation is never weakened for probes.
 */
class HealthReadinessTest extends TestCase
{
    private function baseUrl(string $path): string
    {
        return 'http://'.config('app.base_domain').$path;
    }

    public function test_up_is_liveness_and_answers_without_dependency_checks(): void
    {
        $this->get($this->baseUrl('/up'))->assertStatus(200);
    }

    public function test_ready_reports_database_up_and_cache_not_required_when_cache_is_not_redis(): void
    {
        // Test env uses the array cache: no Redis dependency to report.
        $this->getJson($this->baseUrl('/ready'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('database', 'up')
            ->assertJsonPath('cache', 'disabled');
    }

    public function test_ready_reports_degraded_cache_but_stays_ready_when_redis_is_dead(): void
    {
        config([
            'cache.default' => 'redis',
            'database.redis.cache.port' => 6399,
        ]);
        Redis::purge('cache');

        $this->getJson($this->baseUrl('/ready'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('database', 'up')
            ->assertJsonPath('cache', 'degraded');
    }

    public function test_ready_is_503_when_the_database_is_down(): void
    {
        config(['database.connections.pgsql.port' => 6399]);
        DB::purge('pgsql');

        $this->getJson($this->baseUrl('/ready'))
            ->assertStatus(503)
            ->assertJsonPath('status', 'not_ready')
            ->assertJsonPath('database', 'down');
    }

    public function test_ready_rejects_unknown_hosts_like_up(): void
    {
        $this->get('http://unknown-ws-e-host.invalid/ready')->assertStatus(404);
    }
}
