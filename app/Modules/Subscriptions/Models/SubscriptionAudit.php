<?php

namespace App\Modules\Subscriptions\Models;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only subscription audit trail (Faz 10.4).
 *
 * Rows are never updated or deleted through the application. Financial
 * collection is NOT recorded here: price_kurus is the accepted catalog
 * price snapshot for the period (simulation), never a payment receipt.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $subscription_id
 * @property string $event
 * @property string $actor
 * @property int|null $actor_id
 * @property string|null $from_plan_slug
 * @property string|null $to_plan_slug
 */
final class SubscriptionAudit extends Model
{
    public const ?string UPDATED_AT = null;

    protected $table = 'subscription_audits';

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'event',
        'actor',
        'actor_id',
        'from_plan_slug',
        'to_plan_slug',
        'from_ends_at',
        'to_ends_at',
        'price_kurus',
        'currency',
        'source',
        'reason',
        'idempotency_key',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_ends_at' => 'datetime',
            'to_ends_at' => 'datetime',
            'price_kurus' => 'integer',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
