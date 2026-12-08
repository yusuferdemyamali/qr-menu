<?php

namespace Tests\Feature\Subscriptions;

use App\Models\User;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Models\SubscriptionAudit;
use App\Modules\Subscriptions\Models\SubscriptionScheduledChange;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Platform-admin subscription management (Faz 10.4 §17).
 */
final class AdminSubscriptionTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    private function makeAdmin(): User
    {
        return User::factory()->create([
            'tenant_id' => null,
            'role' => User::ROLE_PLATFORM_ADMIN,
        ]);
    }

    private function admin(string $path = '/admin'): string
    {
        return $this->baseHost().$path;
    }

    public function test_list_shows_subscription_columns_and_filters(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeBusiness('admstd');
        app(ActivateSubscription::class)->handle($a['tenant']->fresh(), 'standard-monthly');
        $b = $this->makeBusiness('admless');

        $list = $this->actingAs($admin)->get($this->admin());
        $list->assertOk();
        $list->assertInertia(fn ($page) => $page
            ->component('admin/businesses/index')
            ->where('businesses.0.subscription.plan', 'standard')
            ->where('businesses.0.subscription.status', 'active')
            ->where('businesses.1.subscription.plan', null)
            ->where('businesses.1.subscription.status', 'no_subscription'));

        $filtered = $this->actingAs($admin)->get($this->baseHost().'/admin?plan=standard');
        $filtered->assertOk();
        $filtered->assertInertia(fn ($page) => $page
            ->where('businesses.0.slug', 'admstd')
            ->where('filters.plan', 'standard'));
    }

    public function test_admin_assign_change_extend_renew_with_reason_and_audit(): void
    {
        $admin = $this->makeAdmin();
        $made = $this->makeBusiness('admact');

        // Assign to planless.
        $this->actingAs($admin)->post($this->admin('/admin/abonelikler/ata'), [
            'tenant_id' => $made['tenant']->getKey(),
            'plan' => 'plus-monthly',
            'reason' => 'Test ataması',
        ])->assertOk()->assertJsonPath('message', 'Paket atandı.');

        $this->assertSame('plus-monthly', (string) app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->plan->slug);
        $this->assertTrue(SubscriptionAudit::query()->where('tenant_id', $made['tenant']->getKey())
            ->where('event', 'assigned_by_admin')->where('source', 'admin')->exists());

        // Change immediately (admin path allows any rank, immediate).
        $this->actingAs($admin)->post($this->admin('/admin/abonelikler/degistir'), [
            'tenant_id' => $made['tenant']->getKey(),
            'plan' => 'standard-monthly',
            'reason' => 'Test değişimi',
        ])->assertOk()->assertJsonPath('message', 'Paket değiştirildi.');
        $this->assertSame('standard-monthly', (string) app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->plan->slug);

        // Reason is mandatory.
        $this->actingAs($admin)->post($this->admin('/admin/abonelikler/degistir'), [
            'tenant_id' => $made['tenant']->getKey(),
            'plan' => 'plus-monthly',
        ])->assertRedirect()->assertSessionHasErrors('reason');

        // Passive tenant never auto-activates on assign/change.
        $made['tenant']->forceFill(['is_active' => false])->save();
        $this->actingAs($admin)->post($this->admin('/admin/abonelikler/uzat'), [
            'tenant_id' => $made['tenant']->getKey(),
            'ends_at' => now()->addYear()->format('Y-m-d'),
            'reason' => 'Uzatma',
        ])->assertOk()->assertJsonPath('message', 'Abonelik süresi uzatıldı.');
        $this->assertFalse($made['tenant']->fresh()->is_active);
    }

    public function test_owner_cannot_reach_admin_endpoints(): void
    {
        $made = $this->makeBusiness('admnope');
        app(ActivateSubscription::class)->handle($made['tenant']->fresh(), 'standard-monthly');

        $this->actingAs($made['owner'])->post($this->admin('/admin/abonelikler/ata'), [
            'tenant_id' => $made['tenant']->getKey(),
            'plan' => 'plus-monthly',
            'reason' => 'x',
        ])->assertRedirect('/admin/giris');

        $this->assertSame('standard-monthly', (string) app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->plan->slug);
    }

    public function test_admin_cancel_and_migrate_legacy(): void
    {
        config(['subscriptions.legacy_cutoff' => '2026-01-01 00:00:00']);

        $admin = $this->makeAdmin();
        $legacy = $this->makeBusiness('admleg');
        $legacy['tenant']->forceFill(['created_at' => '2025-06-01 10:00:00'])->save();

        $detail = $this->actingAs($admin)->get($this->baseHost().'/admin/isletmeler/'.$legacy['tenant']->getKey());
        $detail->assertOk();
        $detail->assertInertia(fn ($page) => $page->where('subscription.legacy', true));

        $this->actingAs($admin)->post($this->admin('/admin/abonelikler/legacy-gecis'), [
            'tenant_id' => $legacy['tenant']->getKey(),
            'plan' => 'standard-monthly',
            'reason' => 'Legacy geçişi',
        ])->assertOk()->assertJsonPath('message', 'Legacy işletme aboneliğe geçirildi.');

        $tenant = $legacy['tenant']->fresh();
        $this->assertNotNull(app(SubscriptionService::class)->activeFor($tenant));
        $this->assertFalse(app(LegacyAccess::class)->isLegacy($tenant));
    }

    public function test_admin_extend_respects_pending_change(): void
    {
        $admin = $this->makeAdmin();
        $made = $this->makeBusiness('admext');
        $tenant = $made['tenant']->fresh();
        app(ActivateSubscription::class)->handle($tenant, 'plus-monthly');
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost($made['tenant'], '/yonetim/abonelik/downgrade-planla'),
            ['plan' => 'standard-monthly']
        )->assertCreated();

        // Without confirm: 422, effective date untouched.
        $before = SubscriptionScheduledChange::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
            ->firstOrFail()->getAttribute('effective_at');

        $this->actingAs($admin)->post($this->admin('/admin/abonelikler/uzat'), [
            'tenant_id' => $tenant->getKey(),
            'ends_at' => now()->addYear()->format('Y-m-d'),
            'reason' => 'Onaysız uzatma',
        ])->assertStatus(422);

        // With confirm: extends and moves the pending effective date.
        $this->actingAs($admin)->post($this->admin('/admin/abonelikler/uzat'), [
            'tenant_id' => $tenant->getKey(),
            'ends_at' => now()->addYear()->format('Y-m-d'),
            'reason' => 'Onaylı uzatma',
            'confirm_pending' => true,
        ])->assertOk();

        $after = SubscriptionScheduledChange::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
            ->firstOrFail()->getAttribute('effective_at');

        $this->assertTrue($after->gt($before));
    }
}
