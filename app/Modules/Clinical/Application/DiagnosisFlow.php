<?php

namespace App\Modules\Clinical\Application;

use App\Core\Http\ApiProblem;
use App\Modules\Clinical\Domain\DiagnosisType;
use App\Modules\Clinical\Models\Diagnosis;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterDiagnosis;
use App\Modules\Clinical\Models\PatientDiagnosis;
use App\Modules\Scheduling\Application\ClinicTime;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Diagnósticos de una consulta y problemas del paciente. Confirmar un diagnóstico exige permiso de validación y lo
 * agrega a los problemas activos del paciente; nada de esto genera recetas ni órdenes.
 */
final class DiagnosisFlow
{
    /** Las fechas de un problema son las del día en la clínica, no las de UTC. */
    public function __construct(private readonly ClinicTime $clock) {}

    /**
     * @param  array{diagnosis_id: string, type: string, note?: string|null, is_primary?: bool}  $data
     */
    public function add(Encounter $encounter, array $data): EncounterDiagnosis
    {
        $this->assertDraft($encounter);
        $diagnosis = $this->usable($encounter, (string) $data['diagnosis_id']);
        $type = DiagnosisType::from((string) $data['type']);
        $this->assertMayUse($type);

        return DB::transaction(function () use ($encounter, $diagnosis, $type, $data): EncounterDiagnosis {
            if (EncounterDiagnosis::query()->where('encounter_id', $encounter->id)->where('diagnosis_id', $diagnosis->id)->exists()) {
                throw ValidationException::withMessages(['diagnosis_id' => ['Ese diagnóstico ya está en esta consulta.']]);
            }
            $row = new EncounterDiagnosis([
                'encounter_id' => $encounter->id, 'diagnosis_id' => $diagnosis->id, 'type' => $type, 'is_primary' => false,
                'note' => $this->clean($data['note'] ?? null), 'created_by' => Auth::id(),
            ]);
            $row->save();
            if (($data['is_primary'] ?? false) === true) {
                $this->makePrimary($encounter, $row);
            }
            if ($type === DiagnosisType::Confirmed) {
                $this->openProblem($encounter, $diagnosis);
            }

            return $row->load('diagnosis');
        });
    }

    /**
     * @param  array{type?: string, note?: string|null, is_primary?: bool}  $data
     */
    public function change(Encounter $encounter, string $rowId, array $data): EncounterDiagnosis
    {
        $this->assertDraft($encounter);

        return DB::transaction(function () use ($encounter, $rowId, $data): EncounterDiagnosis {
            $row = EncounterDiagnosis::query()->where('encounter_id', $encounter->id)->whereKey($rowId)->lockForUpdate()->firstOrFail();
            if (isset($data['type'])) {
                $type = DiagnosisType::from((string) $data['type']);
                $this->assertMayUse($type);
                $this->assertMayUse($row->type);
                $row->type = $type;
            }
            if (array_key_exists('note', $data)) {
                $row->note = $this->clean($data['note']);
            }
            $row->save();
            if (($data['is_primary'] ?? null) === true) {
                $this->makePrimary($encounter, $row);
            } elseif (($data['is_primary'] ?? null) === false) {
                $row->forceFill(['is_primary' => false])->save();
            }
            $diagnosis = Diagnosis::query()->whereKey($row->diagnosis_id)->firstOrFail();
            if ($row->type === DiagnosisType::Confirmed) {
                $this->openProblem($encounter, $diagnosis);
            }

            return $row->load('diagnosis');
        });
    }

    public function remove(Encounter $encounter, string $rowId): void
    {
        $this->assertDraft($encounter);
        DB::transaction(function () use ($encounter, $rowId): void {
            $row = EncounterDiagnosis::query()->where('encounter_id', $encounter->id)->whereKey($rowId)->lockForUpdate()->firstOrFail();
            $this->assertMayUse($row->type);
            // Un problema que esta misma consulta abrió y que nadie tocó deja de existir con ella; los demás se conservan.
            PatientDiagnosis::query()->where('source_encounter_id', $encounter->id)->where('diagnosis_id', $row->diagnosis_id)
                ->where('status', PatientDiagnosis::ACTIVE)->delete();
            $row->delete();
        });
    }

    public function resolveProblem(string $problemId): PatientDiagnosis
    {
        $problem = PatientDiagnosis::query()->whereKey($problemId)->firstOrFail();
        if ($problem->status === PatientDiagnosis::RESOLVED) {
            throw new ApiProblem(409, 'Ese problema ya estaba resuelto.', 'problem_resolved');
        }
        $problem->forceFill(['status' => PatientDiagnosis::RESOLVED, 'resolved_on' => $this->clock->today()->toDateString()])->save();

        return $problem->load('diagnosis');
    }

    public function reopenProblem(string $problemId): PatientDiagnosis
    {
        $problem = PatientDiagnosis::query()->whereKey($problemId)->firstOrFail();
        if ($problem->status === PatientDiagnosis::ACTIVE) {
            throw new ApiProblem(409, 'Ese problema ya está activo.', 'problem_active');
        }
        if (PatientDiagnosis::query()->where('patient_id', $problem->patient_id)->where('diagnosis_id', $problem->diagnosis_id)->where('status', PatientDiagnosis::ACTIVE)->exists()) {
            throw new ApiProblem(409, 'El paciente ya tiene ese problema activo.', 'problem_active');
        }
        $problem->forceFill(['status' => PatientDiagnosis::ACTIVE, 'resolved_on' => null])->save();

        return $problem->load('diagnosis');
    }

    private function usable(Encounter $encounter, string $diagnosisId): Diagnosis
    {
        $diagnosis = Diagnosis::query()->whereKey($diagnosisId)->first()
            ?? throw ValidationException::withMessages(['diagnosis_id' => ['No encontramos ese diagnóstico.']]);
        if (! $diagnosis->is_active) {
            throw ValidationException::withMessages(['diagnosis_id' => ['Ese diagnóstico está desactivado: elige otro del catálogo.']]);
        }
        $species = (string) $encounter->patient()->value('species');
        if (! $diagnosis->appliesTo($species)) {
            throw ValidationException::withMessages(['diagnosis_id' => ['Ese diagnóstico no aplica a la especie de este paciente.']]);
        }

        return $diagnosis;
    }

    /** Confirmar (o dejar de confirmar) un diagnóstico es una validación profesional. */
    private function assertMayUse(DiagnosisType $type): void
    {
        if ($type === DiagnosisType::Confirmed && Auth::user()?->can('clinical.diagnosis.validate') !== true) {
            throw new ApiProblem(403, 'Solo quien puede validar diagnósticos confirma uno. Anótalo como presuntivo o diferencial.', 'diagnosis_validation_required');
        }
    }

    private function makePrimary(Encounter $encounter, EncounterDiagnosis $row): void
    {
        EncounterDiagnosis::query()->where('encounter_id', $encounter->id)->whereKeyNot($row->id)->update(['is_primary' => false]);
        $row->forceFill(['is_primary' => true])->save();
    }

    private function openProblem(Encounter $encounter, Diagnosis $diagnosis): void
    {
        $exists = PatientDiagnosis::query()->where('patient_id', $encounter->patient_id)->where('diagnosis_id', $diagnosis->id)
            ->where('status', PatientDiagnosis::ACTIVE)->exists();
        if (! $exists) {
            (new PatientDiagnosis([
                'patient_id' => $encounter->patient_id, 'diagnosis_id' => $diagnosis->id, 'status' => PatientDiagnosis::ACTIVE,
                'onset_date' => $this->clock->local($encounter->occurred_at)->toDateString(), 'source_encounter_id' => $encounter->id, 'created_by' => Auth::id(),
            ]))->save();
        }
    }

    private function assertDraft(Encounter $encounter): void
    {
        if ($encounter->isClosed()) {
            throw new ApiProblem(409, 'La consulta ya está cerrada: usa una adenda para corregirla.', 'encounter_closed');
        }
    }

    private function clean(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
