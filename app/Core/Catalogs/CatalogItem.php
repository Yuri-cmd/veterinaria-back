<?php

namespace App\Core\Catalogs;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Http\ApiProblem;
use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Elemento de un catálogo. Sin organización = del sistema (lo cargan las migraciones y lo ven todas). Una clínica
 * puede agregar los suyos o ajustar uno del sistema creando una fila propia con el mismo código: la suya manda.
 *
 * Nunca se borra un elemento en uso: se desactiva. Los registros guardan el código, no el id.
 *
 * @property string $id
 * @property string|null $organization_id
 * @property string $catalog
 * @property string $code
 * @property string $name
 * @property string|null $parent_code
 * @property array<string, mixed>|null $attributes_json
 * @property bool $is_active
 * @property int $sort_order
 * @property int $lock_version
 */
#[Fillable(['organization_id', 'catalog', 'code', 'name', 'parent_code', 'attributes_json', 'is_active', 'sort_order'])]
class CatalogItem extends Model
{
    use Auditable, HasLockVersion, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['org_key'];

    protected function casts(): array
    {
        return [
            'attributes_json' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'lock_version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isSystem(): bool
    {
        return $this->organization_id === null;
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
        static::creating(function (CatalogItem $item): void {
            $active = app(TenantContext::class)->organizationId() ?? throw TenantViolation::missingContext(self::class);
            if ($item->organization_id !== null && $item->organization_id !== $active) {
                throw TenantViolation::crossOrganization(self::class);
            }
            $item->organization_id = $active;
        });

        static::updating(function (CatalogItem $item): void {
            if ($item->getOriginal('organization_id') === null) {
                throw new \LogicException('Un elemento del sistema no se modifica: se ajusta con una fila propia de la organización.');
            }
        });

        static::deleting(function (CatalogItem $item): void {
            if ($item->isSystem()) {
                throw new ApiProblem(409, 'Los elementos del sistema no se eliminan; puedes desactivarlos.', 'catalog_item_system', 'No se puede eliminar');
            }
            if (app(CatalogReferences::class)->isInUse($item->catalog, $item->code, (string) $item->organization_id)) {
                throw new ApiProblem(409, 'Este elemento ya se usa en registros; desactívalo en lugar de eliminarlo.', 'catalog_item_in_use', 'Elemento en uso');
            }
        });
    }
}
