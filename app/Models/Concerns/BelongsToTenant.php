<?php

namespace App\Models\Concerns;

use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope(failClosed: true));

        static::creating(function (Model $model): void {
            $contextTenantId = app(TenantContext::class)->id();
            $modelTenantId = $model->getAttribute('tenant_id');

            if ($modelTenantId === null && $contextTenantId !== null) {
                $model->setAttribute('tenant_id', $contextTenantId);
            } elseif ($modelTenantId !== null && $contextTenantId !== null && (int) $modelTenantId !== $contextTenantId) {
                throw new LogicException('Cannot create a model belonging to a different tenant.');
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new LogicException('Cannot change tenant_id on an existing model.');
            }
        });
    }

    /**
     * Start a query on this model without the global tenant scope.
     *
     * @return Builder<static>
     */
    public static function withoutTenantScope(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class);
    }

    /**
     * Get the tenant that owns this record.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
