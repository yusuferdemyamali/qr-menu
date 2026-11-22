<?php

namespace App\Modules\Pages\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-owned structured content block (Phase 06).
 *
 * tenant_id is server-assigned; page_id must reference a page of the same
 * tenant (validated AND backed by the composite DB FK). The type is one of
 * heading|text|image|gallery (DB check); data carries the canonical
 * per-type payload (image/gallery entries include server-generated paths
 * only — client paths are rejected at the controller layer).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $page_id
 * @property string $type
 * @property array<string, mixed> $data
 * @property int $sort_order
 */
class PageBlock extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'page_id',
        'type',
        'data',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }
}
