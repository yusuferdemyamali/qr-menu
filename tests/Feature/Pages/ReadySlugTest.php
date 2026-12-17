<?php

declare(strict_types=1);

namespace Tests\Feature\Pages;

use App\Modules\Pages\Models\Page;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/**
 * The `/ready` readiness probe is BASE_DOMAIN-only: a tenant's own CMS page
 * slug `ready` must keep being served (no reserved-slug shadowing).
 */
class ReadySlugTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests;

    public function test_ready_probe_is_base_domain_only_and_never_shadows_a_page_slug(): void
    {
        $made = $this->makeBusiness('avlu');
        $this->activateTenant($made['tenant']);

        $made['tenant']->makeCurrent();

        try {
            Page::query()->create([
                'title' => 'Hazırlık',
                'slug' => 'ready',
                'is_published' => true,
                'show_in_navigation' => false,
                'sort_order' => 0,
            ]);
        } finally {
            Tenant::forgetCurrent();
        }

        // The probe stays on BASE_DOMAIN.
        $this->getJson($this->baseHost().'/ready')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ready');

        // A tenant's CMS page named `ready` is served, not the probe.
        $page = $this->get($this->tenantHost('avlu', '/ready'));
        $page->assertOk();
        $page->assertSee('Hazırlık');
        $this->assertStringNotContainsString('"database":', (string) $page->getContent());
    }
}
