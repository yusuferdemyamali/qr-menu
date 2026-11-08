<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Shared helpers for tenant host testing.
 *
 * Hosts derive from the configured BASE_DOMAIN (qrmenu.localhost in test),
 * exactly like production code does — never hard-coded.
 */
trait MakesTenantRequests
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Existing host fixtures use HTTP's default port. Port-specific
        // regressions override this config explicitly, never via local .env.
        config(['app.url' => 'http://'.config('app.base_domain')]);

        // Backend-focused tests: never touch the Vite manifest (the
        // production frontend build is owned by a parallel lane).
        $this->withoutVite();
    }

    protected function baseHost(): string
    {
        return 'http://'.config('app.base_domain');
    }

    protected function tenantHost(Tenant|string $tenant, string $path = '/'): string
    {
        $slug = $tenant instanceof Tenant ? $tenant->slug : $tenant;

        return 'http://'.$slug.'.'.config('app.base_domain').$path;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<SymfonyResponse>
     */
    protected function postTenant(string $url, array $data = []): TestResponse
    {
        // Laravel bypasses CSRF for console-run tests (runningUnitTests),
        // so no token juggling is needed; production still enforces it.
        return $this->post($url, $data);
    }

    /**
     * @return array{tenant: Tenant, owner: User}
     */
    protected function makeBusiness(string $slug, ?string $email = null): array
    {
        $tenant = Tenant::factory()->create(['slug' => $slug]);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'email' => $email ?? "owner@{$slug}.test",
        ]);

        return ['tenant' => $tenant, 'owner' => $owner];
    }

    /**
     * @return array{tenant: Tenant, owner: User, password: string}
     */
    protected function businessWithPassword(string $slug): array
    {
        $made = $this->makeBusiness($slug, "owner@{$slug}.test");
        $made['owner']->update(['password' => 'dogru-sifre-123']);

        return ['tenant' => $made['tenant'], 'owner' => $made['owner'], 'password' => 'dogru-sifre-123'];
    }
}
