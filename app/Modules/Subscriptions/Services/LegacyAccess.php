<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Grandfather policy for pre-subscription tenants (Faz 10.2, server-side only).
 *
 * A tenant with NO active subscription whose created_at is at or before the
 * configured cutoff is "legacy": it keeps full access (quotas unlimited,
 * all allows() true, all themes). Cutoff null (the default) disables legacy
 * entirely — then a planless tenant has zero paid rights.
 *
 * Grandfathering keys off ACTIVE subscription state, so an old tenant whose
 * subscription lapsed is still legacy (it is grandfathered, not subscribed).
 * New tenants (created after the cutoff) with no subscription get nothing.
 *
 * Central rule: EntitlementService and QuotaService consult this class;
 * never re-implement the cutoff check in controllers.
 */
final class LegacyAccess
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function isLegacy(Tenant $tenant): bool
    {
        if ($this->subscriptions->hasActive($tenant)) {
            return false;
        }

        $cutoff = $this->cutoff();

        if ($cutoff === null) {
            return false;
        }

        $created = $tenant->getAttribute('created_at');

        if (! $created instanceof CarbonInterface && ! $created instanceof \DateTimeInterface) {
            return false;
        }

        return Carbon::parse($created)->lessThanOrEqualTo($cutoff);
    }

    public function cutoff(): ?Carbon
    {
        $raw = config('subscriptions.legacy_cutoff', config('subscription.legacy_cutoff'));

        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }
}
