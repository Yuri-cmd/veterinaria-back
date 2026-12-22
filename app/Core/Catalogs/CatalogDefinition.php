<?php

namespace App\Core\Catalogs;

use App\Core\Http\ApiProblem;

/**
 * Catálogos que existen (§29, R15). Cada uno tiene nombre visible y, si es jerárquico, el catálogo padre: una raza
 * pertenece a una especie. Los códigos son estables y es lo que guardan los registros que los usan.
 */
final class CatalogDefinition
{
    /** @var array<string, array{label: string, parent: string|null, clinic_editable: bool}> */
    public const CATALOGS = [
        'species' => ['label' => 'Especies', 'parent' => null, 'clinic_editable' => true],
        'breed' => ['label' => 'Razas', 'parent' => 'species', 'clinic_editable' => true],
        'document_type' => ['label' => 'Tipos de documento', 'parent' => null, 'clinic_editable' => false],
        'unit' => ['label' => 'Unidades', 'parent' => null, 'clinic_editable' => false],
        'administration_route' => ['label' => 'Vías de administración', 'parent' => null, 'clinic_editable' => false],
        'sex' => ['label' => 'Sexo', 'parent' => null, 'clinic_editable' => false],
        'reproductive_status' => ['label' => 'Estado reproductivo', 'parent' => null, 'clinic_editable' => false],
        'specialty' => ['label' => 'Especialidades', 'parent' => null, 'clinic_editable' => true],
    ];

    /**
     * @return array{label: string, parent: string|null, clinic_editable: bool}
     */
    public static function get(string $catalog): array
    {
        return self::CATALOGS[$catalog] ?? throw new ApiProblem(404, 'Ese catálogo no existe.', 'catalog_not_found', 'Catálogo no encontrado');
    }

    public static function exists(string $catalog): bool
    {
        return isset(self::CATALOGS[$catalog]);
    }
}
