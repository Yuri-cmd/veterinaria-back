<?php

namespace App\Modules\Patients\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Modules\Patients\Application\Events\PatientDeceased;
use App\Modules\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fallecimiento del paciente (R1, C13). El expediente se conserva; el estado «fallecido» bloquea nuevas citas y recetas
 * y avisa a los demás módulos (`PatientDeceased`) para que cancelen citas futuras y suspendan recordatorios.
 * Revertirlo es solo de la dirección médica, con motivo: corrige un error de registro.
 */
final class RegisterPatientDeath
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{deceased_at: string, death_type: string, death_cause?: string|null, death_place?: string|null}  $data
     */
    public function register(Patient $patient, array $data, int $expectedVersion): Patient
    {
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente ya está registrado como fallecido.', 'patient_deceased');
        }
        $when = CarbonImmutable::parse($data['deceased_at']);
        if ($when->isFuture()) {
            throw new ApiProblem(422, 'La fecha de fallecimiento no puede ser futura.', 'invalid_death_date');
        }

        return DB::transaction(function () use ($patient, $data, $when, $expectedVersion): Patient {
            $fields = [
                'status' => Patient::STATUS_DECEASED,
                'deceased_at' => $when,
                'death_type' => $data['death_type'],
                'death_cause' => $this->nullIfBlank($data['death_cause'] ?? null),
                'death_place' => $this->nullIfBlank($data['death_place'] ?? null),
                'death_registered_by' => Auth::id(),
            ];
            $patient->fill($fields);
            $patient->saveWithVersion($expectedVersion, $fields);
            $this->audit->record('patient.death_registered', 'patient', $patient->id, null, ['death_type' => $data['death_type']]);
            DB::afterCommit(fn () => event(new PatientDeceased($patient->organization_id, $patient->id, $when)));

            return $patient->fresh(['owners.client', 'weights']) ?? $patient;
        });
    }

    public function reverse(Patient $patient, string $reason, int $expectedVersion): Patient
    {
        if (! $patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente no está registrado como fallecido.', 'patient_not_deceased');
        }

        return DB::transaction(function () use ($patient, $reason, $expectedVersion): Patient {
            $fields = ['status' => Patient::STATUS_ACTIVE, 'deceased_at' => null, 'death_type' => null, 'death_cause' => null, 'death_place' => null, 'death_registered_by' => null];
            $patient->fill($fields);
            $patient->saveWithVersion($expectedVersion, $fields);
            $this->audit->record('patient.death_reversed', 'patient', $patient->id, null, null, trim($reason));

            return $patient->fresh(['owners.client', 'weights']) ?? $patient;
        });
    }

    private function nullIfBlank(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : null;

        return $text === '' ? null : $text;
    }
}
