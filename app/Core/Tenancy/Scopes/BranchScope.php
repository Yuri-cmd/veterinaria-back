<?php

namespace App\Core\Tenancy\Scopes;

use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Un usuario con alcance limitado a ciertas sedes solo ve datos de esas sedes (H01: sede A no ve sede B).
 * Quien tiene acceso a todas las sedes de la organización no recibe filtro adicional.
 *
 * @implements Scope<Model>
 */
final class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $allowed = app(TenantContext::class)->allowedBranchIds();

        if ($allowed === null) {
            return;
        }

        $builder->whereIn($model->qualifyColumn('branch_id'), $allowed);
    }
}
