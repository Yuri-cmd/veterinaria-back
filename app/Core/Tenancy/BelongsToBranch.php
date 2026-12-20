<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Para datos que pertenecen a una sede. Se usa junto con BelongsToOrganization.
 * Limita las lecturas a las sedes del usuario y toma la sede activa al crear si no se indica otra.
 *
 * @mixin Model
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('branch_id') === null) {
                $model->setAttribute('branch_id', app(TenantContext::class)->branchId());
            }
        });
    }
}
