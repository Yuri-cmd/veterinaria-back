<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Patients\Http\Requests\ConfirmBackgroundRequest;
use App\Modules\Patients\Http\Requests\PatientAllergyRequest;
use App\Modules\Patients\Http\Requests\PatientHistoryItemRequest;
use App\Modules\Patients\Http\Resources\PatientBackgroundResource;
use App\Modules\Patients\Models\PatientAllergy;
use App\Modules\Patients\Models\PatientHistoryItem;
use Illuminate\Http\JsonResponse;

/** Antecedentes y alergias del paciente (información clínica, con permisos propios). */
class PatientBackgroundController extends Controller
{
    /** Todo lo vigente y lo histórico del paciente; quien consulta queda en el registro de accesos. */
    public function index(string $patient, AccessLogger $access): JsonResponse
    {
        $model = PatientController::find($patient);
        $access->record(AccessLogger::VIEW, 'patient_background', $model->id);

        $history = PatientHistoryItem::query()->where('patient_id', $model->id)->with(['confirmer', 'creator'])->orderByRaw("status = 'active' desc")->orderByDesc('created_at')->get();
        $allergies = PatientAllergy::query()->where('patient_id', $model->id)->with(['confirmer', 'creator'])->orderByRaw("status = 'active' desc")->orderByDesc('created_at')->get();

        return response()->json(['data' => [
            'history' => $history->map(PatientBackgroundResource::history(...))->all(),
            'allergies' => $allergies->map(PatientBackgroundResource::allergy(...))->all(),
        ]]);
    }

    public function storeHistory(PatientHistoryItemRequest $request, string $patient, SavePatientBackground $save): JsonResponse
    {
        $item = $save->addHistory(PatientController::find($patient), $request->validated(), $request->boolean('confirm'));

        return response()->json(['data' => PatientBackgroundResource::history($item)], 201);
    }

    public function updateHistory(PatientHistoryItemRequest $request, string $patient, string $item, SavePatientBackground $save): JsonResponse
    {
        $model = self::historyOf($patient, $item);
        $updated = $save->updateHistory($model, $request->safe()->except(['lock_version', 'confirm']), $request->integer('lock_version'), $request->boolean('confirm'));

        return response()->json(['data' => PatientBackgroundResource::history($updated)]);
    }

    public function confirmHistory(ConfirmBackgroundRequest $request, string $patient, string $item, SavePatientBackground $save): JsonResponse
    {
        return response()->json(['data' => PatientBackgroundResource::history($save->confirmHistory(self::historyOf($patient, $item), $request->integer('lock_version')))]);
    }

    public function storeAllergy(PatientAllergyRequest $request, string $patient, SavePatientBackground $save): JsonResponse
    {
        $allergy = $save->addAllergy(PatientController::find($patient), $request->validated(), $request->boolean('confirm'));

        return response()->json(['data' => PatientBackgroundResource::allergy($allergy)], 201);
    }

    public function updateAllergy(PatientAllergyRequest $request, string $patient, string $allergy, SavePatientBackground $save): JsonResponse
    {
        $model = self::allergyOf($patient, $allergy);
        $updated = $save->updateAllergy($model, $request->safe()->except(['lock_version', 'confirm']), $request->integer('lock_version'), $request->boolean('confirm'));

        return response()->json(['data' => PatientBackgroundResource::allergy($updated)]);
    }

    public function confirmAllergy(ConfirmBackgroundRequest $request, string $patient, string $allergy, SavePatientBackground $save): JsonResponse
    {
        return response()->json(['data' => PatientBackgroundResource::allergy($save->confirmAllergy(self::allergyOf($patient, $allergy), $request->integer('lock_version')))]);
    }

    /** El registro debe ser del paciente de la ruta y de la clínica activa; si no, responde como si no existiera. */
    private static function historyOf(string $patient, string $item): PatientHistoryItem
    {
        return PatientHistoryItem::query()->whereKey($item)->where('patient_id', PatientController::find($patient)->id)->firstOrFail();
    }

    private static function allergyOf(string $patient, string $allergy): PatientAllergy
    {
        return PatientAllergy::query()->whereKey($allergy)->where('patient_id', PatientController::find($patient)->id)->firstOrFail();
    }
}
