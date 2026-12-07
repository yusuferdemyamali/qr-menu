<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Tenancy\Models\Tenant;

/*
 * Faz 10.2 fixture activator (TEST-ONLY).
 *
 * Enforcement lanes (menu/page/theme/media quotas + CMS/theme gating) deny
 * planless tenants, so pre-enforcement fixtures that exercise the real HTTP
 * write contract must hold an active subscription. The canonical pattern is
 * the direct action call from SubscriptionActivationTest: no HTTP, no
 * activation-mode config, server-side price/dates/features from PlanCatalog.
 *
 * Default is premium-monthly (unlimited quotas, pages enabled, every theme)
 * so quota assertions stay untouched; pass an explicit slug when a test
 * needs a specific package. Never set a global legacy cutoff in phpunit.xml
 * — the planless-denied enforcement tests depend on cutoff null.
 */
trait ActivatesSubscriptions
{
    protected function activateTenant(Tenant|string $tenant, string $planSlug = 'premium-monthly'): void
    {
        $row = $tenant instanceof Tenant
            ? $tenant->fresh()
            : Tenant::query()->where('slug', $tenant)->firstOrFail();

        $this->assertNotNull($row, 'Fixture tenant must exist before activation.');

        app(ActivateSubscription::class)->handle($row, $planSlug);
    }
}
