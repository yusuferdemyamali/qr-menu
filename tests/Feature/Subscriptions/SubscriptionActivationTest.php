<?php

namespace Tests\Feature\Subscriptions;

use App\Models\User;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Laravelcm\Subscriptions\Models\Subscription;
use LogicException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * First-activation endpoint tests (Faz 10.1, simulated mode).
 *
 * Covers all six combinations, calendar date math (month-end, leap year),
 * the disabled-mode gate, forged client fields, double submission,
 * rollback on failure and rejection while a valid subscription exists.
 */
class SubscriptionActivationTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    /**
     * When true, a test-only Subscription::created listener throws inside
     * the activation transaction to prove rollback. Reset in tearDown.
     */
    private static bool $failNextCreation = false;

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);

        Subscription::created(static function (): void {
            if (self::$failNextCreation) {
                throw new \RuntimeException('test-only activation failure');
            }
        });
    }

    protected function tearDown(): void
    {
        self::$failNextCreation = false;

        parent::tearDown();
    }

    public function test_all_six_combinations_activate_with_catalog_dates(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 10:00:00'));

        $i = 0;

        foreach (PlanCatalog::slugs() as $slug) {
            $made = $this->makeBusiness('shop'.$i++);
            $key = PlanCatalog::planKeyFor($slug);
            $cycle = PlanCatalog::cycleFor($slug);
            $this->assertNotNull($key, "slug {$slug}");
            $this->assertNotNull($cycle, "slug {$slug}");

            $response = $this->actingAs($made['owner'])->postJson(
                $this->tenantHost($made['tenant'], '/yonetim/abonelik/ilk-aktivasyon'),
                ['plan' => $slug]
            );

            $response->assertCreated()
                ->assertJsonPath('subscription.plan_slug', $slug)
                ->assertJsonPath('subscription.plan', $key->value)
                ->assertJsonPath('subscription.cycle', $cycle->value);

            /** @var Subscription $stored */
            $stored = Subscription::query()
                ->where('subscriber_type', Tenant::class)
                ->where('subscriber_id', $made['tenant']->getKey())
                ->firstOrFail();

            $this->assertSame('main', $stored->slug);
            $this->assertSame($slug, (string) $stored->plan->slug);
            // Exact integer-kuruş price, bridged through the package's float
            // cast (PHP's / on evenly-divisible ints yields int; the cast
            // to float is exact for these whole-TL magnitudes).
            $this->assertSame((float) (PlanCatalog::priceKurus($key, $cycle) / 100), $stored->plan->price);
            $this->assertNull($stored->trial_ends_at);
            $this->assertSame('2026-03-15 10:00:00', $stored->starts_at->format('Y-m-d H:i:s'));

            $expectedEnd = $cycle->value === 'monthly' ? '2026-04-15 10:00:00' : '2027-03-15 10:00:00';
            $this->assertSame($expectedEnd, $stored->ends_at->format('Y-m-d H:i:s'));

            $this->assertTrue(app(SubscriptionService::class)->hasActive($made['tenant']->fresh()));
        }

        $this->assertSame(6, Subscription::query()->count());
    }

    public function test_month_end_uses_calendar_month_without_overflow(): void
    {
        $made = $this->makeBusiness('acme');

        $this->travelTo(Carbon::parse('2024-01-31 09:30:00'));
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'standard-monthly']
        )->assertCreated();
        $this->travelBack();

        /** @var Subscription $stored */
        $stored = Subscription::query()->firstOrFail();
        $this->assertSame('2024-02-29 09:30:00', $stored->ends_at->format('Y-m-d H:i:s'));
    }

    public function test_leap_day_yearly_ends_on_feb_28(): void
    {
        $made = $this->makeBusiness('acme');

        $this->travelTo(Carbon::parse('2024-02-29 09:30:00'));
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'premium-yearly']
        )->assertCreated();
        $this->travelBack();

        /** @var Subscription $stored */
        $stored = Subscription::query()->firstOrFail();
        $this->assertSame('2025-02-28 09:30:00', $stored->ends_at->format('Y-m-d H:i:s'));
    }

    public function test_status_endpoint_reports_mode_and_subscription(): void
    {
        $made = $this->makeBusiness('acme');

        $this->actingAs($made['owner'])
            ->getJson($this->tenantHost('acme', '/yonetim/abonelik'))
            ->assertOk()
            ->assertJsonPath('activation_mode', 'simulated')
            ->assertJsonPath('simulated', true)
            ->assertJsonPath('active', false)
            ->assertJsonPath('subscription', null)
            ->assertJsonCount(6, 'plans');

        $this->travelTo(Carbon::parse('2026-05-01 08:00:00'));
        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'plus-yearly']
        )->assertCreated();

        $this->actingAs($made['owner'])
            ->getJson($this->tenantHost('acme', '/yonetim/abonelik'))
            ->assertOk()
            ->assertJsonPath('active', true)
            ->assertJsonPath('subscription.plan', 'plus')
            ->assertJsonPath('subscription.plan_slug', 'plus-yearly')
            ->assertJsonPath('subscription.cycle', 'yearly')
            ->assertJsonPath('subscription.remaining_days', 365);
        $this->travelBack();
    }

    public function test_disabled_mode_closes_the_endpoint(): void
    {
        config(['subscription.activation_mode' => 'disabled']);
        $made = $this->makeBusiness('acme');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'standard-monthly']
        )->assertNotFound();

        $this->assertSame(0, Subscription::query()->count());
        $this->assertFalse(app(SubscriptionService::class)->hasActive($made['tenant']->fresh()));
    }

    public function test_forged_price_dates_and_tenant_are_ignored(): void
    {
        $alpha = $this->makeBusiness('alpha');
        $beta = $this->makeBusiness('beta');

        $this->travelTo(Carbon::parse('2026-03-15 10:00:00'));

        $this->actingAs($alpha['owner'])->postJson(
            $this->tenantHost('alpha', '/yonetim/abonelik/ilk-aktivasyon'),
            [
                'plan' => 'standard-monthly',
                'price' => '1.00',
                'price_kurus' => 100,
                'ends_at' => '2099-01-01 00:00:00',
                'tenant_id' => $beta['tenant']->getKey(),
            ]
        )->assertCreated();

        $this->travelBack();

        $this->assertSame(1, Subscription::query()->count());

        /** @var Subscription $stored */
        $stored = Subscription::query()->firstOrFail();
        $this->assertSame((string) $alpha['tenant']->getKey(), (string) $stored->subscriber_id);
        $this->assertSame('standard-monthly', (string) $stored->plan->slug);
        $this->assertSame(169.0, $stored->plan->price);
        $this->assertSame('2026-04-15 10:00:00', $stored->ends_at->format('Y-m-d H:i:s'));

        // The manipulated tenant gained nothing.
        $this->assertFalse(app(SubscriptionService::class)->hasActive($beta['tenant']->fresh()));
        $this->assertSame(0, Subscription::query()->where('subscriber_id', $beta['tenant']->getKey())->count());
    }

    public function test_double_submit_creates_no_duplicate(): void
    {
        $made = $this->makeBusiness('acme');

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'plus-monthly']
        )->assertCreated();

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'premium-yearly']
        )->assertUnprocessable()->assertJsonValidationErrors('plan');

        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame(
            'plus-monthly',
            (string) Subscription::query()->firstOrFail()->plan->slug,
            'the second attempt must not change the plan'
        );
    }

    public function test_failure_inside_the_transaction_rolls_back(): void
    {
        $made = $this->makeBusiness('acme');
        self::$failNextCreation = true;

        $this->actingAs($made['owner'])->postJson(
            $this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'),
            ['plan' => 'standard-monthly']
        )->assertServerError();

        $this->assertSame(0, Subscription::query()->count());
        $this->assertFalse(app(SubscriptionService::class)->hasActive($made['tenant']->fresh()));
    }

    public function test_valid_subscription_blocks_first_activation_directly(): void
    {
        $made = $this->makeBusiness('acme');
        $action = app(ActivateSubscription::class);

        $action->handle($made['tenant'], 'standard-monthly');

        $this->expectException(LogicException::class);
        $action->handle($made['tenant']->fresh(), 'premium-yearly');
    }

    public function test_expired_subscription_allows_a_new_first_activation(): void
    {
        $made = $this->makeBusiness('acme');
        $action = app(ActivateSubscription::class);

        $this->travelTo(Carbon::parse('2024-01-10 10:00:00'));
        $action->handle($made['tenant'], 'standard-monthly');
        $this->travelBack();

        // Past ends_at: the old row is history, a new activation is allowed.
        $this->travelTo(Carbon::parse('2024-06-01 10:00:00'));
        $action->handle($made['tenant']->fresh(), 'plus-yearly');

        $this->assertSame(2, Subscription::query()->count());
        $this->assertSame('plus-yearly', (string) app(SubscriptionService::class)->activeFor($made['tenant']->fresh())->plan->slug);
        $this->travelBack();
    }

    public function test_guests_cannot_open_or_activate(): void
    {
        $this->makeBusiness('acme');
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        $this->get($this->tenantHost('acme', '/yonetim/abonelik'))->assertRedirect($login);
        $this->postJson($this->tenantHost('acme', '/yonetim/abonelik/ilk-aktivasyon'), ['plan' => 'standard-monthly'])
            ->assertRedirect($login);

        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_inactive_tenant_cannot_be_activated(): void
    {
        $tenant = Tenant::factory()->inactive()->create(['slug' => 'acme']);
        $owner = User::factory()->create(['tenant_id' => $tenant->getKey()]);

        // HTTP never reaches the endpoint for a passive tenant (neutral 503).
        $this->actingAs($owner)
            ->get($this->tenantHost('acme', '/yonetim/abonelik'))
            ->assertStatus(503);

        // Defense in depth: the action refuses too, even when called directly.
        try {
            app(ActivateSubscription::class)->handle($tenant, 'standard-monthly');
            $this->fail('activation must fail for a passive tenant');
        } catch (LogicException) {
            // Expected.
        }

        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_remaining_days_counts_down_to_zero(): void
    {
        $made = $this->makeBusiness('acme');
        $service = app(SubscriptionService::class);

        $this->assertNull($service->remainingDays($made['tenant']));

        $this->travelTo(Carbon::parse('2026-03-15 10:00:00'));
        app(ActivateSubscription::class)->handle($made['tenant'], 'standard-monthly');

        $this->assertSame(31, $service->remainingDays($made['tenant']->fresh()));

        $this->travelTo(Carbon::parse('2026-04-15 09:00:00'));
        $this->assertSame(1, $service->remainingDays($made['tenant']->fresh()));

        $this->travelTo(Carbon::parse('2026-04-16 10:00:00'));
        $this->assertFalse($service->hasActive($made['tenant']->fresh()));
        $this->travelBack();
    }
}
