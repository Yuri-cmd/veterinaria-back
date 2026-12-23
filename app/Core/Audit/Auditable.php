<?php

namespace App\Core\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Registra automáticamente en la bitácora la creación, modificación y eliminación de un modelo,
 * con los valores antes y después. Los campos sensibles nunca se guardan.
 *
 * Un modelo puede declarar `protected array $auditExclude = [...]` para omitir campos adicionales.
 * `auditNextChangeAs()` cambia la acción y el motivo del próximo cambio (p. ej. "status.changed" con su motivo):
 * así una transición queda en una sola entrada y no como un "updated" genérico.
 *
 * @mixin Model
 */
trait Auditable
{
    /** Campos que jamás se guardan en la bitácora. */
    /** `lock_version` es un contador técnico (R2): cambia en cada edición y no dice nada de lo que cambió. */
    private const ALWAYS_EXCLUDED = ['password', 'remember_token', 'lock_version', 'created_at', 'updated_at', 'deleted_at'];

    /** @var array{0: string, 1: string|null}|null */
    private ?array $pendingAudit = null;

    /** La próxima modificación se registra con esta acción y este motivo en lugar de "updated". */
    public function auditNextChangeAs(string $action, ?string $reason = null): static
    {
        $this->pendingAudit = [$action, $reason];

        return $this;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    public function pullPendingAudit(): array
    {
        $pending = $this->pendingAudit ?? ['updated', null];
        $this->pendingAudit = null;

        return $pending;
    }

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
            [$action, $reason] = method_exists($model, 'pullPendingAudit') ? $model->pullPendingAudit() : ['updated', null];
            $changed = array_keys($model->getChanges());
            $new = self::auditValues($model, $model->getChanges());

            if ($new === []) {
                return;
            }

            $old = self::auditValues($model, array_intersect_key($model->getRawOriginal(), array_flip($changed)));

            app(AuditLogger::class)->record(
                action: $action,
                auditableType: $model->getMorphClass(),
                auditableId: (string) $model->getKey(),
                old: $old,
                new: $new,
                reason: $reason,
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
