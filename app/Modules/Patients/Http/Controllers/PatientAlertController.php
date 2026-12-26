<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Patients\Application\Actions\SavePatientAlert;
use App\Modules\Patients\Application\PatientAlerts;
use App\Modules\Patients\Http\Requests\PatientAlertRequest;
use App\Modules\Patients\Models\PatientAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Alertas del paciente para agenda, admisión, consulta y hospitalización. Las manuales las ve todo quien ve al
 * paciente; las de alergia y enfermedad crónica, solo quien puede ver antecedentes clínicos.
 */
class PatientAlertController extends Controller
{
    public function index(string $patient, PatientAlerts $alerts): JsonResponse
    {
        $model = PatientController::find($patient);
        $clinical = Auth::user()?->can('patients.background.view') === true;

        return response()->json(['data' => $alerts->for($model, $clinical)]);
    }

    /** Todas las alertas manuales (también las resueltas y las marcadas como error), para quien las administra. */
    public function manage(string $patient): JsonResponse
    {
        $model = PatientController::find($patient);
        $items = PatientAlert::query()->where('patient_id', $model->id)->with('creator')->orderByRaw("status = 'active' desc")->orderByDesc('created_at')->get();

        return response()->json(['data' => $items->map(fn (PatientAlert $alert): array => self::shape($alert))->all()]);
    }

    public function store(PatientAlertRequest $request, string $patient, SavePatientAlert $save): JsonResponse
    {
        return response()->json(['data' => self::shape($save->add(PatientController::find($patient), $request->validated()))], 201);
    }

    public function update(PatientAlertRequest $request, string $patient, string $alert, SavePatientAlert $save): JsonResponse
    {
        $model = PatientAlert::query()->whereKey($alert)->where('patient_id', PatientController::find($patient)->id)->firstOrFail();

        return response()->json(['data' => self::shape($save->update($model, $request->safe()->except('lock_version'), $request->integer('lock_version')))]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function shape(PatientAlert $alert): array
    {
        return [
            'id' => $alert->id,
            'kind' => $alert->kind,
            'severity' => $alert->severity,
            'title' => $alert->title,
            'detail' => $alert->detail,
            'status' => $alert->status,
            'status_reason' => $alert->status_reason,
            'created_by' => $alert->created_by === null ? null : ['id' => $alert->created_by, 'name' => $alert->creator?->name],
            'created_at' => $alert->created_at->toIso8601ZuluString('microsecond'),
            'lock_version' => $alert->lock_version,
        ];
    }
}
