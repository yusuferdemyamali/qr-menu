<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Grandfather policy for pre-subscription tenants (Faz 10.2, server-side only).
 *
 * A tenant with NO active subscription AND NO subscription history whose
 * created_at is at or before the configured cutoff is "legacy": it keeps
 * full access (quotas unlimited, all allows() true, all themes).
 *
 * Faz 10.4 change: history disqualifies. Once a tenant has held any main
 * subscription row, legacy can never return — a later expiry reads as
 * expired, not grandfathered. New tenants (created after the cutoff) get
 * nothing. Cutoff null (default) disables legacy entirely.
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

        // Faz 10.4: history disqualifies — a tenant that ever held a
        // subscription never returns to legacy; expiry reads as expired.
        if ($this->subscriptions->latestMain($tenant) !== null) {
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

    /**
     * Query-free legacy check for batched admin reads (Faz 10.4 §17).
     *
     * Same rule as isLegacy(): no valid subscription, no subscription
     * history, created at/before the cutoff. Callers supply the batched
     * facts; cutoff parsing stays centralized here.
     */
    public function isLegacyBatch(Tenant $tenant, bool $hasActive, bool $hasHistory): bool
    {
        if ($hasActive || $hasHistory) {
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
}
