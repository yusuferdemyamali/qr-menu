<?php

namespace App\Modules\Pages\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant-owned CMS page (Phase 06).
 *
 * tenant_id is always assigned server-side by BelongsToTenant; client input
 * is rejected at the controller layer. The slug is unique per tenant
 * (DB unique) and can never collide with system route heads (reserved
 * list enforced in validation). Ordering is deterministic: sort_order,
 * then id.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $title
 * @property string $slug
 * @property bool $is_published
 * @property bool $show_in_navigation
 * @property int $sort_order
 */
class Page extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'title',
        'slug',
        'is_published',
        'show_in_navigation',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'show_in_navigation' => 'boolean',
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
     * @return HasMany<PageBlock, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(PageBlock::class, 'page_id');
    }
}
