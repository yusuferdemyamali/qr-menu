<?php

namespace App\Modules\Subscriptions\Models;

use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pending period-end plan change (Faz 10.4).
 *
 * Invariant: at most one `pending` row per tenant (partial unique index).
 * Applied/cancelled rows are history and never deleted.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $subscription_id
 * @property string $kind
 * @property string $target_plan_slug
 * @property CarbonInterface $effective_at
 * @property string $status
 * @property string $actor
 * @property int|null $actor_id
 * @property int $price_kurus
 * @property string $currency
 * @property string|null $reason
 */
final class SubscriptionScheduledChange extends Model
{
    public const string KIND_DOWNGRADE = 'downgrade';

    public const string KIND_CYCLE_CHANGE = 'cycle_change';

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_APPLIED = 'applied';

    public const string STATUS_CANCELLED = 'cancelled';

    public const string STATUS_SUPERSEDED = 'superseded';

    protected $table = 'subscription_scheduled_changes';

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'kind',
        'target_plan_slug',
        'effective_at',
        'status',
        'actor',
        'actor_id',
        'price_kurus',
        'currency',
        'reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_at' => 'datetime',
            'price_kurus' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
