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
        'follow_up_type' => ['label' => 'Tipos de seguimiento', 'parent' => null, 'clinic_editable' => true],
        // Escalas del triaje: la clínica renombra o desactiva opciones; los códigos son los del sistema.
        'triage_consciousness' => ['label' => 'Triaje: estado de conciencia', 'parent' => null, 'clinic_editable' => false],
        'triage_hydration' => ['label' => 'Triaje: hidratación', 'parent' => null, 'clinic_editable' => false],
        'triage_mucous' => ['label' => 'Triaje: mucosas', 'parent' => null, 'clinic_editable' => false],
        'triage_capillary_refill' => ['label' => 'Triaje: llenado capilar', 'parent' => null, 'clinic_editable' => false],
        'triage_mobility' => ['label' => 'Triaje: movilidad', 'parent' => null, 'clinic_editable' => false],
        'triage_breathing' => ['label' => 'Triaje: respiración', 'parent' => null, 'clinic_editable' => false],
        'triage_flag' => ['label' => 'Triaje: señales de alerta', 'parent' => null, 'clinic_editable' => false],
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
