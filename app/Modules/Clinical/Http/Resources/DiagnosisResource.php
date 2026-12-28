<?php

namespace App\Modules\Clinical\Http\Resources;

use App\Modules\Clinical\Domain\DiagnosisCatalog;
use App\Modules\Clinical\Models\Diagnosis;
use App\Modules\Clinical\Models\PatientDiagnosis;

/** Forma de un diagnóstico del catálogo y de un problema del paciente para la API. */
final class DiagnosisResource
{
    /**
     * @return array<string, mixed>
     */
    public static function shape(Diagnosis $diagnosis): array
    {
        return [
            'id' => $diagnosis->id,
            'name' => $diagnosis->name,
            'synonyms' => $diagnosis->synonyms ?? [],
            'classification' => $diagnosis->classification,
            'classification_label' => DiagnosisCatalog::CLASSIFICATIONS[$diagnosis->classification] ?? $diagnosis->classification,
            'species' => $diagnosis->species ?? [],
            'is_zoonotic' => $diagnosis->is_zoonotic,
            'risk' => $diagnosis->risk,
            'risk_label' => DiagnosisCatalog::RISKS[$diagnosis->risk] ?? $diagnosis->risk,
            'is_active' => $diagnosis->is_active,
            'replaced_by' => $diagnosis->replaced_by,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function problem(PatientDiagnosis $problem): array
    {
        return [
            'id' => $problem->id,
            'status' => $problem->status,
            'status_label' => $problem->status === PatientDiagnosis::ACTIVE ? 'Activo' : 'Resuelto',
            'onset_date' => $problem->onset_date->toDateString(),
            'resolved_on' => $problem->resolved_on?->toDateString(),
            'source_encounter_id' => $problem->source_encounter_id,
            'diagnosis' => self::shape($problem->diagnosis),
        ];
    }
}
