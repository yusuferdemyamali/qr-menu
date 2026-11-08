<?php

namespace App\Modules\Tenancy\Concerns;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Fail-closed tenant ownership for tenant-content models.
 *
 * - Reads: global scope restricts to the current tenant. With NO tenant in
 *   context the scope matches nothing (WHERE 1 = 0) instead of leaking.
 * - Create: tenant_id is always assigned from the server-side context;
 *   any client-provided tenant_id is rejected (never silently accepted).
 * - Update/delete: only rows already owned by the current tenant can be
 *   touched; tenant_id reassignment is blocked even via forceFill.
 * - Route binding: scoped to the current tenant, so ID guessing across
 *   tenants resolves to 404.
 *
 * The tenants table itself and User (root registration, global unique
 * email, native provider) intentionally do NOT use this trait.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = TenantContext::id();

            if ($tenantId === null) {
                // Fail closed: no context => no rows, never all rows.
                $builder->whereRaw('1 = 0');
            } else {
                $builder->where($builder->getModel()->getTable().'.tenant_id', $tenantId);
            }
        });

        static::creating(function (Model $model): void {
            $tenantId = TenantContext::id();

            if ($tenantId === null) {
                throw new LogicException('Cannot create tenant-owned model without a tenant context.');
            }

            $rawTenantId = $model->getAttributes()['tenant_id'] ?? null;

            if ($rawTenantId !== null && (int) $rawTenantId !== $tenantId) {
                throw new LogicException('Client-provided tenant_id is rejected; tenant is assigned server-side.');
            }

            $model->setAttribute('tenant_id', $tenantId);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new LogicException('tenant_id reassignment is forbidden.');
            }

            $originalTenantId = $model->getOriginal('tenant_id');

            if ((int) $originalTenantId !== (int) TenantContext::id()) {
                throw new LogicException('Cannot update a record owned by another tenant.');
            }
        });

        static::deleting(function (Model $model): void {
            if ((int) $model->getAttribute('tenant_id') !== (int) TenantContext::id()) {
                throw new LogicException('Cannot delete a record owned by another tenant.');
            }
        });
    }

    /**
     * Route-model binding scoped to the current tenant.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $tenantId = TenantContext::id();

        if ($tenantId === null) {
            return null;
        }

        return $this
            ->where($this->getTable().'.tenant_id', $tenantId)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }
}
