<?php

namespace App\Core\Reasons;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Motivo de catálogo (cancelación, anulación, autorización excepcional, registro tardío, adenda) en lugar de texto
 * libre (R15). Los del sistema no tienen organización y los ven todas; una organización puede agregar los suyos o
 * desactivar uno del sistema creando el mismo código inactivo.
 *
 * @property string $id
 * @property string|null $organization_id
 * @property string $category
 * @property string $code
 * @property string $label
 * @property bool $requires_note
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['organization_id', 'category', 'code', 'label', 'requires_note', 'is_active', 'sort_order'])]
class ReasonCode extends Model
{
    use Auditable, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['org_key'];

    protected function casts(): array
    {
        return [
            'requires_note' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('organization_or_system', function (Builder $query): void {
            $organizationId = app(TenantContext::class)->organizationId();
            $query->where(function (Builder $inner) use ($organizationId): void {
                $inner->whereNull('organization_id');
                if ($organizationId !== null) {
                    $inner->orWhere('organization_id', $organizationId);
                }
            });
        });

        // Los del sistema solo se crean por migración: desde la aplicación siempre son de la organización activa.
        static::creating(function (ReasonCode $reason): void {
            $active = app(TenantContext::class)->organizationId() ?? throw TenantViolation::missingContext(self::class);
            if ($reason->organization_id !== null && $reason->organization_id !== $active) {
                throw TenantViolation::crossOrganization(self::class);
            }
            $reason->organization_id = $active;
        });
    }
}
