<?php

namespace App\Models\Concerns;

use App\Exceptions\BusinessException;
use App\Models\Branch;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Datos de una sucursal. Con un inquilino fijado por SetTenant, las filas de otra no existen: ni se leen ni se crean. */
trait BelongsToBranch
{
    protected static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if ($branchId = app(Tenant::class)->branchId) {
                $query->where($query->qualifyColumn('branch_id'), $branchId);
            }
        });

        static::creating(function (Model $model) {
            $branchId = app(Tenant::class)->branchId;
            if ($branchId && $model->getAttribute('branch_id') !== $branchId) {
                throw new BusinessException('OTHER_BRANCH', 'No puedes registrar datos en otra sucursal', 403);
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
