<?php

namespace App\Modules\Menu\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-owned menu product (Phase 04).
 *
 * tenant_id and image_path are server-owned: BelongsToTenant assigns the
 * tenant, controllers stage uploads to UUID paths. Price persists as an
 * exact decimal string (NUMERIC(12,2)); no float arithmetic is used.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $category_id
 * @property string $name
 * @property string|null $description
 * @property string|null $ingredients
 * @property array<int, string>|null $allergens
 * @property string|null $calories
 * @property string $price
 * @property string|null $image_path
 * @property int $sort_order
 * @property bool $is_visible
 * @property bool $is_available
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'category_id',
        'name',
        'description',
        'ingredients',
        'allergens',
        'calories',
        'price',
        'sort_order',
        'is_visible',
        'is_available',
    ];

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allergens' => 'array',
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
            'is_available' => 'boolean',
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
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
