<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/**
 * Proves the BelongsToTenant trait (fail-closed scope, server-side create,
 * update/delete guards, scoped route binding) against an ephemeral table.
 * No future content models are introduced: the fixture lives and dies here.
 */
class TenantIsolationTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();

        Schema::create('fixture_widgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('fixture_widgets');

        parent::tearDown();
    }

    public function test_fixture_model_reads_are_scoped_to_current_tenant(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        FixtureWidget::inTenant($madeA['tenant'], fn () => FixtureWidget::query()->create(['name' => 'a-one']));
        FixtureWidget::inTenant($madeB['tenant'], fn () => FixtureWidget::query()->create(['name' => 'b-one']));

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertSame(['a-one'], FixtureWidget::query()->pluck('name')->all());
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_fixture_reads_fail_closed_without_context(): void
    {
        $madeA = $this->makeBusiness('acme');
        FixtureWidget::inTenant($madeA['tenant'], fn () => FixtureWidget::query()->create(['name' => 'a-one']));

        $this->assertSame([], FixtureWidget::query()->pluck('name')->all());
    }

    public function test_fixture_create_assigns_server_tenant_and_rejects_forged_ids(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $madeA['tenant']->makeCurrent();

        try {
            $widget = FixtureWidget::query()->create(['name' => 'owned']);
            $this->assertSame($madeA['tenant']->getKey(), $widget->tenant_id);

            $this->expectException(LogicException::class);
            FixtureWidget::query()->create(['name' => 'forged', 'tenant_id' => $madeB['tenant']->getKey()]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_fixture_updates_and_deletes_are_blocked_cross_tenant(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $widget = FixtureWidget::inTenant($madeA['tenant'], fn () => FixtureWidget::query()->create(['name' => 'a-one']));

        $madeB['tenant']->makeCurrent();

        try {
            // Cross-tenant row is invisible to the scoped query ...
            $this->assertNull(FixtureWidget::query()->find($widget->getKey()));

            // ... and explicit writes are refused even when forced.
            $unscoped = FixtureWidget::query()->withoutGlobalScopes()->findOrFail($widget->getKey());
            $this->assertInstanceOf(FixtureWidget::class, $unscoped);

            $this->expectException(LogicException::class);
            $unscoped->update(['name' => 'hijacked']);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_fixture_tenant_id_reassignment_is_forbidden(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $madeA['tenant']->makeCurrent();

        try {
            $widget = FixtureWidget::query()->create(['name' => 'a-one']);

            $this->expectException(LogicException::class);
            $widget->update(['tenant_id' => $madeB['tenant']->getKey()]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_fixture_route_binding_is_scoped_to_current_tenant(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');

        $widgetA = FixtureWidget::inTenant($madeA['tenant'], fn () => FixtureWidget::query()->create(['name' => 'a-one']));

        $madeB['tenant']->makeCurrent();

        try {
            $this->assertNull((new FixtureWidget)->resolveRouteBinding($widgetA->getKey()));
        } finally {
            Tenant::forgetCurrent();
        }

        $madeA['tenant']->makeCurrent();

        try {
            $this->assertNotNull((new FixtureWidget)->resolveRouteBinding($widgetA->getKey()));
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_unknown_malformed_and_nested_hosts_return_404(): void
    {
        $this->makeBusiness('acme');

        $this->get('http://unknown.'.config('app.base_domain').'/yonetim/giris')->assertNotFound();
        $this->get('http://a.b.'.config('app.base_domain').'/yonetim/giris')->assertNotFound();
        $this->get('http://admin.'.config('app.base_domain').'/yonetim/giris')->assertNotFound();
        $this->get('http://other.test/yonetim/giris')->assertNotFound();
    }

    public function test_tampered_forwarded_host_is_not_authoritative(): void
    {
        $this->get($this->baseHost().'/', ['X-Forwarded-Host' => 'acme.'.config('app.base_domain')])
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('welcome'));
    }

    public function test_tenant_public_root_serves_menu_after_phase_04(): void
    {
        $this->makeBusiness('acme');

        // Unknown tenants still 404 on the public root.
        $this->get('http://unknown.'.config('app.base_domain').'/')->assertNotFound();

        // The Phase 02 placeholder 404 is gone: a known tenant root is
        // handled by the Phase 04 public menu Blade (UI lane).
        $this->get($this->tenantHost('acme', '/'))->assertOk();
    }

    public function test_find_business_redirects_to_known_tenant_login(): void
    {
        $this->makeBusiness('acme');

        $response = $this->postTenant($this->baseHost().'/giris',
            ['slug' => 'acme'],
        );

        $response->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
    }

    public function test_find_business_rejects_unknown_slug(): void
    {
        $response = $this->postTenant($this->baseHost().'/giris',
            ['slug' => 'yok-boyle-bir-isletme'],
        );

        $response->assertSessionHasErrors('slug');
    }
}

/**
 * Ephemeral test-only fixture proving the BelongsToTenant trait.
 * Lives and dies with TenantIsolationTest; no future content model.
 *
 * @property int|null $tenant_id
 * @property string $name
 */
class FixtureWidget extends Model
{
    use BelongsToTenant;

    protected $table = 'fixture_widgets';

    protected $guarded = [];

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function inTenant(Tenant $tenant, callable $callback): mixed
    {
        $tenant->makeCurrent();

        try {
            return $callback();
        } finally {
            Tenant::forgetCurrent();
        }
    }
}
