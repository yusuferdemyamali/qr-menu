<?php

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravelcm\Subscriptions\Traits\HasPlanSubscriptions;
use Spatie\Multitenancy\Models\Tenant as SpatieTenant;

/**
 * Root tenant registry (landlord scope).
 *
 * Never filtered by BelongsToTenant: tenants own the context, they are not
 * owned by it. Authorization on tenants is "current tenant only" and is
 * enforced at the controller/policy layer (Phase 03+).
 *
 * The slug is immutable: guarded by a model hook AND a database trigger.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $logo_path
 * @property string|null $cover_path
 * @property string $theme_key
 * @property array<string, mixed> $theme_settings
 * @property bool $is_active
 */
class Tenant extends SpatieTenant
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    use HasPlanSubscriptions;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'logo_path',
        'cover_path',
        'theme_key',
        'theme_settings',
        'is_active',
    ];

    protected static function newFactory(): TenantFactory
    {
        return TenantFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'theme_settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Readonly guard: slug can never change through Eloquent either.
        static::updating(function (Tenant $tenant): void {
            if ($tenant->isDirty('slug')) {
                throw new \LogicException('Tenant slug is immutable and cannot be changed.');
            }
        });
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }

    /**
     * MVP: exactly one owner per tenant.
     *
     * @return HasOne<User, $this>
     */
    public function owner(): HasOne
    {
        return $this->hasOne(User::class, 'tenant_id')->where('role', User::ROLE_TENANT_OWNER);
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'tenant_id');
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'tenant_id');
    }

    /**
     * @return HasMany<Page, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'tenant_id');
    }

    /**
     * @return HasMany<PageBlock, $this>
     */
    public function pageBlocks(): HasMany
    {
        return $this->hasMany(PageBlock::class, 'tenant_id');
    }
}
