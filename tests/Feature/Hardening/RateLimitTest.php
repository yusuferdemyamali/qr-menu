<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Phase 09 hardening lane: real-endpoint rate limiting.
 *
 * Exercises the actual throttled endpoints (tenant login, tenant password
 * request/reset, registration, business lookup) through the real
 * throttle middleware: the first N requests pass through to the
 * controller and only the N+1st is rejected with 429. Tenant login
 * buckets are keyed per tenant + email + IP so one attacker's failures
 * never lock out another tenant's owner. Hostile non-string email input
 * degrades gracefully instead of emitting an Array-to-string warning.
 */
class RateLimitTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
    }

    public function test_tenant_login_is_throttled_after_five_failures(): void
    {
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

    public function test_tenant_login_buckets_are_independent_per_tenant_and_email(): void
    {
        $madeA = $this->businessWithPassword('acme');
        $madeB = $this->businessWithPassword('bcafe');
        $urlA = $this->tenantHost('acme', '/yonetim/giris');
        $urlB = $this->tenantHost('bcafe', '/yonetim/giris');

        $headers = ['Accept' => 'application/json'];

        // Exhaust tenant A's bucket for its owner email.
        for ($i = 0; $i < 5; $i++) {
            $this->post($urlA, ['email' => $madeA['owner']->email, 'password' => 'yanlis-sifre-456'], $headers)
                ->assertStatus(422);
        }
        $this->post($urlA, ['email' => $madeA['owner']->email, 'password' => 'yanlis-sifre-456'], $headers)
            ->assertStatus(429);

        // Tenant B's owner is unaffected by A's failures.
        $this->post($urlB, ['email' => $madeB['owner']->email, 'password' => 'yanlis-sifre-456'], $headers)
            ->assertStatus(422);

        // A different email on tenant A has its own bucket too.
        $this->post($urlA, ['email' => 'baska@acme.test', 'password' => 'yanlis-sifre-456'], $headers)
            ->assertStatus(422);
    }

    public function test_hostile_array_email_in_tenant_login_is_graceful(): void
    {
        $this->makeBusiness('acme');
        $url = $this->tenantHost('acme', '/yonetim/giris');

        // Must be a friendly 422 (never a 500, never an Array-to-string
        // warning from the rate limiter key builder).
        $this->post($url, ['email' => ['sald@tacme.test'], 'password' => 'yanlis-sifre-456'], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_registration_is_throttled_after_ten_attempts(): void
    {
        $url = 'http://'.config('app.base_domain').'/kayit';

        $headers = ['Accept' => 'application/json'];

        for ($i = 0; $i < 10; $i++) {
            $this->post($url, [], $headers)->assertStatus(422);
        }

        $this->post($url, [], $headers)->assertStatus(429);
    }

    public function test_find_business_is_throttled_after_twenty_attempts(): void
    {
        $url = 'http://'.config('app.base_domain').'/giris';

        $headers = ['Accept' => 'application/json'];

        for ($i = 0; $i < 20; $i++) {
            $this->post($url, ['slug' => '!!!'], $headers)->assertStatus(422);
        }

        $this->post($url, ['slug' => '!!!'], $headers)->assertStatus(429);
    }

    public function test_tenant_password_request_is_throttled_after_five_attempts(): void
    {
        $made = $this->makeBusiness('acme');
        $url = $this->tenantHost('acme', '/yonetim/sifremi-unuttum');

        for ($i = 0; $i < 5; $i++) {
            $this->post($url, ['email' => $made['owner']->email])->assertStatus(302);
        }

        $this->post($url, ['email' => $made['owner']->email])->assertStatus(429);
    }

    public function test_tenant_password_reset_is_throttled_after_five_attempts(): void
    {
        $this->makeBusiness('acme');
        $url = $this->tenantHost('acme', '/yonetim/sifre-sifirla');

        $payload = [
            'token' => 'gecersiz-jeton',
            'email' => 'owner@acme.test',
            'password' => 'kisa',
            'password_confirmation' => 'kisa',
        ];

        $headers = ['Accept' => 'application/json'];

        for ($i = 0; $i < 5; $i++) {
            $this->post($url, $payload, $headers)->assertStatus(422);
        }

        $this->post($url, $payload, $headers)->assertStatus(429);
    }

    public function test_tenant_password_buckets_are_independent_per_tenant(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $urlA = $this->tenantHost('acme', '/yonetim/sifremi-unuttum');
        $urlB = $this->tenantHost('bcafe', '/yonetim/sifremi-unuttum');

        for ($i = 0; $i < 5; $i++) {
            $this->post($urlA, ['email' => $madeA['owner']->email])->assertStatus(302);
        }
        $this->post($urlA, ['email' => $madeA['owner']->email])->assertStatus(429);

        // Tenant B keeps its own bucket.
        $this->post($urlB, ['email' => $madeB['owner']->email])->assertStatus(302);
    }
}
