<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Patients\Models\Patient;
use App\Modules\Pharmacy\Application\TreatmentPlanFlow;
use App\Modules\Pharmacy\Domain\PrescriptionStatus;
use App\Modules\Pharmacy\Domain\TreatmentStatus;
use App\Modules\Pharmacy\Http\Requests\TreatmentPlanRequest;
use App\Modules\Pharmacy\Http\Resources\TreatmentPlanResource;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\TreatmentPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TreatmentPlanController
{
    public function __construct(private readonly TreatmentPlanFlow $flow) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['patient_id' => ['required', 'string']]);
        $patient = Patient::query()->findOrFail($request->string('patient_id')->toString());
        $plans = TreatmentPlan::query()->with(['events.author', 'author', 'prescription.items.medication'])->where('patient_id', $patient->id)
            ->orderByDesc('starts_on')->orderByDesc('id')->limit(50)->get();

        return response()->json(['data' => $plans->map(fn (TreatmentPlan $plan): array => TreatmentPlanResource::shape($plan))->all()]);
    }

    public function store(TreatmentPlanRequest $request): JsonResponse
    {
        $data = $request->validated();
        $patient = Patient::query()->findOrFail($data['patient_id']);
        if (isset($data['encounter_id'])) {
            Encounter::query()->where('patient_id', $patient->id)->findOrFail($data['encounter_id']);
        }
        $this->assertLinkable($data['prescription_id'] ?? null, $patient->id);

        return $this->respond($this->flow->create($data), 201);
    }

    public function update(TreatmentPlanRequest $request, string $plan): JsonResponse
    {
        $data = $request->validated();
        $lockVersion = (int) $data['lock_version'];
        unset($data['lock_version']);
        $row = TreatmentPlan::query()->findOrFail($plan);
        // La receta ya enlazada puede haberse anulado después: solo se revisa cuando se cambia.
        if (($data['prescription_id'] ?? null) !== $row->prescription_id) {
            $this->assertLinkable($data['prescription_id'] ?? null, $row->patient_id);
        }

        return $this->respond($this->flow->update($row, $data, $lockVersion));
    }

    public function status(Request $request, string $plan): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(TreatmentStatus::class)],
            'reason' => ['nullable', 'string', 'min:5', 'max:200'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        $row = TreatmentPlan::query()->findOrFail($plan);

        return $this->respond($this->flow->changeStatus($row, TreatmentStatus::from($data['status']), $data['reason'] ?? null, (int) $data['lock_version']));
    }

    public function followUp(Request $request, string $plan): JsonResponse
    {
        $data = $request->validate([
            'adherence' => ['nullable', Rule::in(['good', 'partial', 'poor'])],
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['note.required' => 'Escribe cómo va el tratamiento.']);

        return $this->respond($this->flow->followUp(TreatmentPlan::query()->findOrFail($plan), $data['adherence'] ?? null, $data['note']), 201);
    }

    /** Solo recetas emitidas del mismo paciente: un borrador puede descartarse y dejaría el plan colgando. */
    private function assertLinkable(?string $prescriptionId, string $patientId): void
    {
        if ($prescriptionId === null) {
            return;
        }
        $prescription = Prescription::query()->where('patient_id', $patientId)->findOrFail($prescriptionId);
        if ($prescription->status !== PrescriptionStatus::Issued) {
            throw new ApiProblem(422, 'Solo se puede enlazar una receta emitida y vigente.', 'prescription_not_issued');
        }
    }

    private function respond(TreatmentPlan $plan, int $status = 200): JsonResponse
    {
        return response()->json(['data' => TreatmentPlanResource::shape($plan->load(['events.author', 'author', 'prescription.items.medication']))], $status);
    }
}
