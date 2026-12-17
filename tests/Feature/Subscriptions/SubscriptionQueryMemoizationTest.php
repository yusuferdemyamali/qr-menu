<?php

declare(strict_types=1);

namespace Tests\Feature\Subscriptions;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\RenewSubscription;
use App\Modules\Subscriptions\Actions\UpgradeSubscription;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\LegacyAccess;
use App\Modules\Subscriptions\Services\PublicSubscriptionGate;
use App\Modules\Subscriptions\Services\SubscriptionService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravelcm\Subscriptions\Models\Subscription;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * PERF-003 regression: equivalent subscription lookups (activeFor /
 * latestMain / planKey / entitlements / legacy / gate) must hit the
 * database at most once per tenant per request scope, null results
 * included. The scoped SubscriptionService memo is flushed by the
 * framework between real requests (FrankenPHP classic rebuilds the
 * container; Octane flushes scoped instances), so tests simulate that
 * boundary with forgetScopedInstances() where HTTP is involved.
 */
class SubscriptionQueryMemoizationTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();

        config(['subscription.activation_mode' => 'simulated']);
    }

    /**
     * @return array{queries: list<array{sql: string, time: float}>, stop: \Closure}
     */
    private function countQueries(): array
    {
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = ['sql' => $query->sql, 'time' => $query->time];
        });

        return [
            'queries' => &$queries,
            'stop' => static function () use (&$queries): array {
                return $queries;
            },
        ];
    }

    /**
     * @param  list<array{sql: string, time: float}>  $queries
     */
    private function subscriptionQueries(array $queries): int
    {
        return count(array_filter($queries, fn (array $q): bool => str_contains($q['sql'], 'from "subscriptions"')));
    }

    /**
     * @param  list<array{sql: string, time: float}>  $queries
     */
    private function planQueries(array $queries): int
    {
        return count(array_filter($queries, fn (array $q): bool => str_contains($q['sql'], 'from "plans"')));
    }

    public function test_equivalent_lookups_hit_database_once_for_active_tenant(): void
    {
        $made = $this->makeBusiness('memo-active');
        $tenant = $made['tenant']->fresh();
        app(ActivateSubscription::class)->handle($tenant, 'plus-monthly');

        $counter = $this->countQueries();

        $subscriptions = app(SubscriptionService::class);
        $gate = app(PublicSubscriptionGate::class);
        $entitlements = app(EntitlementService::class);

        // The exact public-render caller sequence (audit PERF-003):
        // gate, legacy, theme entitlements, plan/cycle, latest history.
        $this->assertFalse($gate->isExpired($tenant));
        $this->assertNotNull($subscriptions->activeFor($tenant));
        $this->assertTrue($subscriptions->hasActive($tenant));
        $this->assertSame(PlanKey::Plus, $subscriptions->planKey($tenant));
        $this->assertNotNull($subscriptions->cycle($tenant));
        $this->assertNotNull($subscriptions->latestMain($tenant));
        $this->assertFalse(app(LegacyAccess::class)->isLegacy($tenant));
        $this->assertNotEmpty($entitlements->allowedThemes($tenant));
        $entitlements->allows($tenant, FeatureKey::PagesEnabled);
        $entitlements->allows($tenant, FeatureKey::CustomFonts);
        $entitlements->limit($tenant, FeatureKey::ProductsLimit);
        $subscriptions->status($tenant, app(LegacyAccess::class));

        $queries = ($counter['stop'])();
        $this->assertSame(1, $this->subscriptionQueries($queries), 'subscriptions SQL must run once per request scope');
        $this->assertLessThanOrEqual(1, $this->planQueries($queries), 'plan lazy-load must run at most once');
    }

    public function test_no_subscription_result_is_memoized_not_requeried(): void
    {
        $made = $this->makeBusiness('memo-nosub');
        $tenant = $made['tenant']->fresh();

        $counter = $this->countQueries();

        $subscriptions = app(SubscriptionService::class);
        $gate = app(PublicSubscriptionGate::class);
        $entitlements = app(EntitlementService::class);

        $this->assertFalse($gate->isExpired($tenant));
        $this->assertNull($subscriptions->activeFor($tenant));
        $this->assertNull($subscriptions->latestMain($tenant));
        $this->assertFalse($subscriptions->hasActive($tenant));
        $this->assertNull($subscriptions->planKey($tenant));
        $this->assertFalse(app(LegacyAccess::class)->isLegacy($tenant));
        $this->assertSame([], $entitlements->allowedThemes($tenant));
        $this->assertFalse($entitlements->allows($tenant, FeatureKey::PagesEnabled));
        $this->assertSame(0, $entitlements->limit($tenant, FeatureKey::ProductsLimit));
        $this->assertSame('no_subscription', $subscriptions->status($tenant, app(LegacyAccess::class)));

        $queries = ($counter['stop'])();
        $this->assertSame(1, $this->subscriptionQueries($queries), 'null result must be memoized, not re-queried');
        $this->assertSame(0, $this->planQueries($queries));
    }

    public function test_memo_is_keyed_per_tenant_and_null_does_not_poison_other_tenant(): void
    {
        $madeA = $this->makeBusiness('memo-a');
        $madeB = $this->makeBusiness('memo-b');
        app(ActivateSubscription::class)->handle($madeA['tenant']->fresh(), 'plus-monthly');

        $counter = $this->countQueries();
        $subscriptions = app(SubscriptionService::class);

        // Interleaved reads: B's null must never mask A's subscription.
        $this->assertNull($subscriptions->activeFor($madeB['tenant']->fresh()));
        $this->assertSame(PlanKey::Plus, $subscriptions->planKey($madeA['tenant']->fresh()));
        $this->assertNull($subscriptions->activeFor($madeB['tenant']->fresh()));
        $this->assertTrue($subscriptions->hasActive($madeA['tenant']->fresh()));
        $this->assertFalse($subscriptions->hasActive($madeB['tenant']->fresh()));

        $queries = ($counter['stop'])();
        $this->assertSame(2, $this->subscriptionQueries($queries), 'one subscriptions query per tenant');
    }

    public function test_read_after_activation_in_same_scope_sees_new_subscription(): void
    {
        $made = $this->makeBusiness('memo-activate');
        $tenant = $made['tenant']->fresh();
        $subscriptions = app(SubscriptionService::class);

        // Memoizes the null result before activation.
        $this->assertFalse($subscriptions->hasActive($tenant));

        app(ActivateSubscription::class)->handle($tenant, 'standard-monthly');

        // No manual forget: ActivateSubscription invalidates its tenant.
        $this->assertTrue($subscriptions->hasActive($tenant->fresh()));
        $this->assertSame(PlanKey::Standard, $subscriptions->planKey($tenant->fresh()));
    }

    public function test_read_after_upgrade_in_same_scope_reflects_new_plan(): void
    {
        $made = $this->makeBusiness('memo-upgrade');
        $tenant = $made['tenant']->fresh();
        app(ActivateSubscription::class)->handle($tenant, 'standard-monthly');

        $subscriptions = app(SubscriptionService::class);
        $this->assertSame(PlanKey::Standard, $subscriptions->planKey($tenant));

        app(UpgradeSubscription::class)->handle($tenant->fresh(), 'premium-monthly', 'owner', null, 'simulated');

        // Lifecycle event listener forgets the tenant memo post-commit.
        $this->assertSame(PlanKey::Premium, $subscriptions->planKey($tenant->fresh()));
        $this->assertSame('premium-monthly', (string) $subscriptions->activeFor($tenant->fresh())->plan->slug);
    }

    public function test_read_after_renew_in_same_scope_reflects_extended_period(): void
    {
        $made = $this->makeBusiness('memo-renew');
        $tenant = $made['tenant']->fresh();
        app(ActivateSubscription::class)->handle($tenant, 'plus-monthly');

        $subscriptions = app(SubscriptionService::class);
        $before = $subscriptions->activeFor($tenant)->ends_at->copy();

        app(RenewSubscription::class)->handle($tenant->fresh(), null, 'owner', null, 'simulated');

        $after = $subscriptions->activeFor($tenant->fresh())->ends_at;
        $this->assertTrue($after->gt($before));
    }

    public function test_new_scope_does_not_leak_memoized_row(): void
    {
        $made = $this->makeBusiness('memo-scope');
        $tenant = $made['tenant']->fresh();
        app(ActivateSubscription::class)->handle($tenant, 'plus-monthly');

        $subscriptions = app(SubscriptionService::class);
        $this->assertNotNull($subscriptions->activeFor($tenant));

        // Simulate the next request boundary (Octane scoped flush;
        // FrankenPHP classic rebuilds the container entirely).
        app()->forgetScopedInstances();

        // Another process/request expires the row meanwhile.
        Subscription::query()
            ->where('subscriber_id', $tenant->getKey())
            ->update(['ends_at' => Carbon::now()->subDay()]);

        $this->assertNull(app(SubscriptionService::class)->activeFor($tenant->fresh()));
    }

    public function test_memo_is_not_reused_across_a_transaction_boundary(): void
    {
        $made = $this->makeBusiness('memo-lock');
        $tenant = $made['tenant']->fresh();
        app(ActivateSubscription::class)->handle($tenant, 'plus-monthly');

        $subscriptions = app(SubscriptionService::class);

        // Pre-lock snapshot (like a controller gating before the tenant lock).
        $this->assertSame(PlanKey::Plus, $subscriptions->planKey($tenant));

        DB::transaction(function () use ($tenant, $subscriptions): void {
            // A concurrent change committed while the request waited for
            // the lock: inside the locked transaction the memo must not
            // answer with the pre-lock row.
            Subscription::query()
                ->where('subscriber_id', $tenant->getKey())
                ->update(['ends_at' => Carbon::now()->subMinute()]);

            $this->assertNull($subscriptions->activeFor($tenant->fresh()));
        });

        // Post-commit reads also re-query instead of trusting the snapshot.
        $this->assertNull($subscriptions->activeFor($tenant->fresh()));
    }

    public function test_public_menu_render_queries_subscription_once(): void
    {
        $active = $this->makeBusiness('memo-menu-active');
        app(ActivateSubscription::class)->handle($active['tenant']->fresh(), 'plus-monthly');
        $empty = $this->makeBusiness('memo-menu-empty');

        foreach (['memo-menu-active', 'memo-menu-empty'] as $slug) {
            app()->forgetScopedInstances();
            $counter = $this->countQueries();

            $this->get($this->tenantHost($slug, '/'))->assertOk();

            $queries = ($counter['stop'])();
            $this->assertSame(1, $this->subscriptionQueries($queries), "menu render for {$slug} must query subscriptions once");
            $this->assertLessThanOrEqual(1, $this->planQueries($queries));
        }
    }
}
