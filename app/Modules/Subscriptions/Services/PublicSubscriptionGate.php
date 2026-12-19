<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;

/**
 * Public availability gate (Faz 10.4 §12).
 *
 * Expired = had subscription history, no valid subscription now, not
 * legacy. Only expired tenants are gated: never-subscribed tenants keep
 * the MVP behavior (menu stays, paid mutations already blocked by 10.2),
 * so existing businesses are never darkened by the infrastructure alone.
 * Passive tenants are handled earlier by ResolveTenantHost (503) and
 * stay passive on renew.
 *
 * Gated responses: neutral 503 + private/no-store + noindex, no
 * commercial details (no plan, price or payment hints).
 */
final class PublicSubscriptionGate
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly LegacyAccess $legacy,
    ) {}

    public function isExpired(Tenant $tenant): bool
    {
        if ($this->subscriptions->activeFor($tenant) !== null) {
            return false;
        }

        if ($this->legacy->isLegacy($tenant)) {
            return false;
        }

        return $this->subscriptions->latestMain($tenant) !== null;
    }

    public function ensureAvailable(?Tenant $tenant = null): void
    {
        $tenant ??= TenantContext::require();

        if (! $this->isExpired($tenant)) {
            return;
        }

        abort(response()->view('public.unavailable', [], 503, [
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]));
    }
}
