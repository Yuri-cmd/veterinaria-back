<?php

namespace App\Core\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Registra automáticamente en la bitácora la creación, modificación y eliminación de un modelo,
 * con los valores antes y después. Los campos sensibles nunca se guardan.
 *
 * Un modelo puede declarar `protected array $auditExclude = [...]` para omitir campos adicionales.
 *
 * @mixin Model
 */
trait Auditable
{
    /** Campos que jamás se guardan en la bitácora. */
    private const ALWAYS_EXCLUDED = ['password', 'remember_token', 'created_at', 'updated_at', 'deleted_at'];

    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            app(AuditLogger::class)->record(
                action: 'created',
                auditableType: $model->getMorphClass(),
                auditableId: (string) $model->getKey(),
                new: self::auditValues($model, $model->getAttributes()),
                organizationId: self::resolveAuditOrganization($model),
            );
        });

        static::updated(function (Model $model): void {
            $changed = array_keys($model->getChanges());
            $new = self::auditValues($model, $model->getChanges());

            if ($new === []) {
                return;
            }

            $old = self::auditValues($model, array_intersect_key($model->getRawOriginal(), array_flip($changed)));

            app(AuditLogger::class)->record(
                action: 'updated',
                auditableType: $model->getMorphClass(),
                auditableId: (string) $model->getKey(),
                old: $old,
                new: $new,
                organizationId: self::resolveAuditOrganization($model),
            );
        });

        static::deleted(function (Model $model): void {
            app(AuditLogger::class)->record(
                action: 'deleted',
                auditableType: $model->getMorphClass(),
                auditableId: (string) $model->getKey(),
                old: self::auditValues($model, $model->getRawOriginal()),
                organizationId: self::resolveAuditOrganization($model),
            );
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function auditValues(Model $model, array $values): array
    {
        $extra = property_exists($model, 'auditExclude') ? (array) $model->auditExclude : [];
        $excluded = [...self::ALWAYS_EXCLUDED, ...$extra, ...$model->getHidden()];

        return array_diff_key($values, array_flip($excluded));
    }

    /**
     * La organización dueña del registro: la del propio modelo (o su id si es la organización) y, si no la tiene,
     * la activa. Sin ninguna de las dos va a la cadena "platform".
     */
    private static function resolveAuditOrganization(Model $model): ?string
    {
        if (method_exists($model, 'auditOrganizationId')) {
            return $model->auditOrganizationId();
        }

        $organizationId = $model->getAttribute('organization_id');

        return $organizationId === null ? null : (string) $organizationId;
    }
}
