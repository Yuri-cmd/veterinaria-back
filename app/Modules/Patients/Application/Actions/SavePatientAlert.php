<?php

namespace App\Modules\Patients\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAlert;
use Illuminate\Support\Facades\Auth;

/** Alertas manuales del paciente. Nada se borra: se resuelven, se reactivan o se marcan como error con su motivo. */
final class SavePatientAlert
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function add(Patient $patient, array $data): PatientAlert
    {
        $this->assertWritable($patient);

        $alert = new PatientAlert($this->fields($data));
        $alert->patient_id = $patient->id;
        $alert->status = 'active';
        $alert->created_by = Auth::id();
        $alert->save();

        return $alert->load('creator');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PatientAlert $alert, array $data, int $lockVersion): PatientAlert
    {
        $this->assertWritable(Patient::query()->whereKey($alert->patient_id)->firstOrFail());
        $alert->fill($this->fields($data));
        if (array_key_exists('status', $data)) {
            $alert->status = (string) $data['status'];
            $alert->status_reason = $alert->status === 'entered_in_error' ? trim((string) ($data['status_reason'] ?? '')) : null;
        }
        $alert->saveWithVersion($lockVersion, $data);

        return $alert->refresh()->load('creator');
    }

    private function assertWritable(Patient $patient): void
    {
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente está registrado como fallecido.', 'patient_deceased');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $detail = trim((string) ($data['detail'] ?? ''));

        return [
            'kind' => $data['kind'],
            'severity' => $data['severity'],
            'title' => trim((string) $data['title']),
            'detail' => $detail === '' ? null : $detail,
        ];
    }
}
