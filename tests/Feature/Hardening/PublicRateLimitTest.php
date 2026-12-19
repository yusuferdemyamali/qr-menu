<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * SEC-002: gentle public throttles (public-menu/public-media/public-demo).
 *
 * Buckets are pre-filled through the same RateLimiter keys the
 * middleware resolves (raw and sha1 forms — the framework may hash
 * limiter keys) so the test proves the wiring + ceiling boundary
 * without issuing hundreds of full page renders. Ceilings: menu
 * 300/min and media 3000/min per tenant+IP, demo 120/min per IP —
 * far above shared-NAT restaurant traffic.
 */
class PublicRateLimitTest extends TestCase
{
    use MakesTenantRequests;

    private function prefill(string $limiter, string $key, int $attempts): void
    {
        // ThrottleRequests resolves named-limiter keys as
        // md5(<limiter-name><by-key>) when key hashing is on (default),
        // else "<limiter-name>:<by-key>". Fill both forms.
        $candidates = array_unique([
            md5($limiter.$key),
            $limiter.':'.$key,
            $key,
            sha1($key),
        ]);

        // Write counters directly to the limiter store (WS-E made it
        // `database` by default): thousands of RateLimiter::hit() calls
        // against the DB store take longer than the 60s decay window, so
        // the timer expires mid-prefill and attempts reset. A single put
        // per candidate (with a future :timer) is store-agnostic.
        $store = Cache::store(
            (string) (config('cache.limiter') ?? config('cache.default'))
        );
        $expiresAt = now()->addSeconds(120)->timestamp;

        foreach ($candidates as $candidate) {
            $store->put($candidate, $attempts, 120);
            $store->put($candidate.':timer', $expiresAt, 120);
        }
    }

    public function test_public_menu_is_throttled_at_ceiling_and_buckets_are_per_tenant(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->makeBusiness('bcafe');

        $this->get($this->tenantHost('acme', '/'))->assertOk();

        $this->prefill('public-menu', $madeA['tenant']->getKey().'|127.0.0.1', 300);

        $this->get($this->tenantHost('acme', '/'))->assertStatus(429);

        // Another tenant's menu keeps its own bucket.
        $this->get($this->tenantHost('bcafe', '/'))->assertOk();
    }

    public function test_public_media_is_throttled_at_ceiling(): void
    {
        $made = $this->makeBusiness('acme');

        $this->prefill('public-media', $made['tenant']->getKey().'|127.0.0.1', 3000);

        $this->get($this->tenantHost('acme', '/medya/logo'))->assertStatus(429);
    }

    public function test_demo_is_throttled_at_ceiling(): void
    {
        $this->get($this->baseHost().'/demo')->assertOk();

        $this->prefill('public-demo', '127.0.0.1', 120);

        $this->get($this->baseHost().'/demo')->assertStatus(429);
    }
}
