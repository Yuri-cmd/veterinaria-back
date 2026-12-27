<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Scheduling\Models\AppointmentService;
use App\Modules\Scheduling\Models\WaitingListEntry;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Pone a un paciente en la lista de espera de la sede activa. */
final class SaveWaitingListEntry
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): WaitingListEntry
    {
        $branchId = $this->tenant->branchId();
        if ($branchId === null) {
            throw new ApiProblem(422, 'Elige la sede activa antes de usar la lista de espera.', 'branch_required');
        }

        $patient = Patient::query()->whereKey((string) $data['patient_id'])->first()
            ?? throw ValidationException::withMessages(['patient_id' => ['No encontramos a ese paciente.']]);
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente está registrado como fallecido: no se agendan citas.', 'patient_deceased');
        }
        if ($patient->status !== Patient::STATUS_ACTIVE) {
            throw new ApiProblem(409, 'El paciente está inactivo: reactívalo antes de agendar.', 'patient_inactive');
        }
        $service = AppointmentService::query()->whereKey((string) $data['service_id'])->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['service_id' => ['Elige un servicio activo.']]);
        $staffId = null;
        if (isset($data['staff_id']) && $data['staff_id'] !== '') {
            $staff = Staff::query()->whereKey((string) $data['staff_id'])->first();
            if ($staff === null || ! $staff->isActive()) {
                throw ValidationException::withMessages(['staff_id' => ['Elige un profesional activo.']]);
            }
            $staffId = $staff->id;
        }
        $owner = PatientOwner::query()->where('patient_id', $patient->id)->orderByDesc('is_primary')->first()
            ?? throw ValidationException::withMessages(['patient_id' => ['El paciente no tiene titular registrado.']]);

        $duplicate = WaitingListEntry::query()->where('patient_id', $patient->id)->where('service_id', $service->id)->where('status', 'waiting')->exists();
        if ($duplicate) {
            throw new ApiProblem(409, 'Ese paciente ya está en la lista de espera para este servicio.', 'already_waiting');
        }

        $entry = new WaitingListEntry([
            'patient_id' => $patient->id,
            'client_id' => $owner->client_id,
            'service_id' => $service->id,
            'staff_id' => $staffId,
            'preferred_from' => (string) $data['preferred_from'],
            'preferred_to' => $data['preferred_to'] ?? null,
            'time_of_day' => (string) ($data['time_of_day'] ?? 'any'),
            'priority' => (string) ($data['priority'] ?? 'normal'),
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            'status' => 'waiting',
            'created_by' => Auth::id(),
        ]);
        $entry->branch_id = $branchId;
        $entry->save();

        return $entry->refresh();
    }
}
