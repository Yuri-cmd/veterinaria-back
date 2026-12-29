<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAllergy;
use App\Modules\Pharmacy\Http\Requests\AdverseReactionRequest;
use App\Modules\Pharmacy\Http\Resources\AdverseReactionResource;
use App\Modules\Pharmacy\Models\AdverseReaction;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\Prescription;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdverseReactionController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['patient_id' => ['required', 'string']]);
        $patient = Patient::query()->findOrFail($request->string('patient_id')->toString());
        $rows = AdverseReaction::query()->with(['medication', 'recorder'])->where('patient_id', $patient->id)->orderByDesc('occurred_on')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn (AdverseReaction $row): array => AdverseReactionResource::shape($row))->all()]);
    }

    public function store(AdverseReactionRequest $request, SavePatientBackground $background): JsonResponse
    {
        $data = $request->validated();
        $patient = Patient::query()->findOrFail($data['patient_id']);
        $medication = Medication::query()->findOrFail($data['medication_id']);
        if (isset($data['prescription_id'])) {
            $prescription = Prescription::query()->where('patient_id', $patient->id)->findOrFail($data['prescription_id']);
            if (! $prescription->items()->where('medication_id', $medication->id)->exists()) {
                throw new ApiProblem(422, 'Ese medicamento no está en la receta.', 'medication_not_prescribed');
            }
        }

        $reaction = DB::transaction(function () use ($data, $patient, $medication, $background, $request): AdverseReaction {
            $reaction = AdverseReaction::query()->create([
                'patient_id' => $patient->id, 'medication_id' => $medication->id, 'prescription_id' => $data['prescription_id'] ?? null,
                'severity' => $data['severity'], 'description' => trim($data['description']), 'occurred_on' => $data['occurred_on'], 'recorded_by' => Auth::id(),
            ]);

            if ($request->boolean('also_allergy') && ! PatientAllergy::query()->where('patient_id', $patient->id)->where('category', 'drug')
                ->where('substance_key', SavePatientBackground::substanceKey($medication->active_ingredient))->where('status', 'active')->exists()) {
                // El relato queda en la reacción: no se copia a la alergia para que el texto clínico no llegue a la bitácora.
                $background->addAllergy($patient, [
                    'category' => 'drug', 'substance' => $medication->active_ingredient, 'severity' => $data['severity'],
                    'reaction' => 'Reacción adversa registrada en la clínica.', 'source' => 'own_clinic',
                ], false);
            }

            return $reaction;
        });

        return response()->json(['data' => AdverseReactionResource::shape($reaction->load(['medication', 'recorder']))], 201);
    }

    public function void(Request $request, string $reaction): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']], ['reason.required' => 'Indica el motivo.']);
        $row = AdverseReaction::query()->findOrFail($reaction);
        if ($row->voided_at !== null) {
            throw new ApiProblem(409, 'La reacción ya estaba anulada.', 'already_void');
        }
        $row->update(['voided_at' => CarbonImmutable::now('UTC'), 'voided_by' => Auth::id(), 'void_reason' => $data['reason']]);

        return response()->json(['data' => AdverseReactionResource::shape($row->load(['medication', 'recorder']))]);
    }
}
