<?php

namespace App\Modules\Patients\Application;

use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAlert;
use App\Modules\Patients\Models\PatientAllergy;
use App\Modules\Patients\Models\PatientHistoryItem;

/**
 * Alertas de un paciente, listas para mostrar en agenda, admisión, consulta y hospitalización.
 *
 * Mezcla dos orígenes: las manuales (riesgo de manejo, restricción), que ve todo quien ve al paciente, y las derivadas
 * de lo clínico (alergias y enfermedades crónicas vigentes), que solo ve quien puede ver antecedentes. Lo derivado no se
 * guarda aparte, así que no puede quedar desactualizado.
 *
 * @phpstan-type Alert array{id: string, origin: string, kind: string, severity: string, title: string, detail: string|null, lock_version: int|null}
 */
final class PatientAlerts
{
    private const ORDER = ['critical' => 0, 'warning' => 1, 'info' => 2];

    /** Gravedad de una alergia → importancia de su alerta. */
    private const ALLERGY_SEVERITY = ['mild' => 'info', 'moderate' => 'warning', 'severe' => 'critical', 'life_threatening' => 'critical'];

    /**
     * @return list<Alert>
     */
    public function for(Patient $patient, bool $includeClinical): array
    {
        /** @var list<Alert> $alerts */
        $alerts = PatientAlert::query()->where('patient_id', $patient->id)->where('status', 'active')->get()
            ->map(fn (PatientAlert $alert): array => [
                'id' => $alert->id,
                'origin' => 'manual',
                'kind' => $alert->kind,
                'severity' => $alert->severity,
                'title' => $alert->title,
                'detail' => $alert->detail,
                'lock_version' => $alert->lock_version,
            ])->all();

        if ($includeClinical) {
            foreach (PatientAllergy::query()->where('patient_id', $patient->id)->where('status', 'active')->get() as $allergy) {
                $alerts[] = [
                    'id' => $allergy->id, 'origin' => 'allergy', 'kind' => 'allergy', 'severity' => self::ALLERGY_SEVERITY[$allergy->severity] ?? 'warning',
                    'title' => "Alergia: {$allergy->substance}", 'detail' => null, 'lock_version' => null,
                ];
            }
            foreach (PatientHistoryItem::query()->where('patient_id', $patient->id)->where('status', 'active')->where('kind', 'chronic')->get() as $item) {
                $alerts[] = [
                    'id' => $item->id, 'origin' => 'chronic', 'kind' => 'chronic', 'severity' => 'info',
                    'title' => "Condición crónica: {$item->title}", 'detail' => null, 'lock_version' => null,
                ];
            }
        }

        usort($alerts, fn (array $a, array $b): int => [self::ORDER[$a['severity']], $a['title']] <=> [self::ORDER[$b['severity']], $b['title']]);

        return $alerts;
    }

    /**
     * La alerta más importante de cada paciente, para marcar los listados sin consultar paciente por paciente.
     *
     * @param  list<string>  $patientIds
     * @return array<string, string> patient_id => info|warning|critical (solo los que tienen alguna)
     */
    public function levels(array $patientIds, bool $includeClinical): array
    {
        if ($patientIds === []) {
            return [];
        }

        $levels = [];
        $note = function (string $patientId, string $severity) use (&$levels): void {
            if (! isset($levels[$patientId]) || self::ORDER[$severity] < self::ORDER[$levels[$patientId]]) {
                $levels[$patientId] = $severity;
            }
        };

        foreach (PatientAlert::query()->whereIn('patient_id', $patientIds)->where('status', 'active')->get(['patient_id', 'severity']) as $alert) {
            $note($alert->patient_id, $alert->severity);
        }

        if ($includeClinical) {
            foreach (PatientAllergy::query()->whereIn('patient_id', $patientIds)->where('status', 'active')->get(['patient_id', 'severity']) as $allergy) {
                $note($allergy->patient_id, self::ALLERGY_SEVERITY[$allergy->severity] ?? 'warning');
            }
            foreach (PatientHistoryItem::query()->whereIn('patient_id', $patientIds)->where('status', 'active')->where('kind', 'chronic')->get(['patient_id']) as $item) {
                $note($item->patient_id, 'info');
            }
        }

        return $levels;
    }
}
