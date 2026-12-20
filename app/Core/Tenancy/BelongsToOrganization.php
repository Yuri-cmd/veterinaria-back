<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Todo modelo de negocio pertenece a una organización: se filtra solo por la organización activa y
 * `organization_id` se asigna automáticamente al crear.
 *
 * @mixin Model
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function (Model $model): void {
            $active = app(TenantContext::class)->organizationId();
            $explicit = $model->getAttribute('organization_id');

            if ($explicit === null) {
                if ($active === null) {
                    throw TenantViolation::missingContext($model::class);
                }

                $model->setAttribute('organization_id', $active);

                return;
            }

            if ($active !== null && $explicit !== $active) {
                throw TenantViolation::crossOrganization($model::class);
            }
        });
    }
}
