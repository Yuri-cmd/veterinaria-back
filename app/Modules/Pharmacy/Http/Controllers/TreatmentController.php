<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Application\TreatmentFlow;
use App\Modules\Pharmacy\Http\Requests\AdministerRequest;
use App\Modules\Pharmacy\Http\Requests\DispenseRequest;
use App\Modules\Pharmacy\Http\Requests\VoidPrescriptionRequest;
use App\Modules\Pharmacy\Models\MedicationAdministration;
use App\Modules\Pharmacy\Models\MedicationDispensation;
use App\Modules\Pharmacy\Models\Prescription;
use Illuminate\Http\JsonResponse;

/** Entregas y tomas de una receta emitida: lo recetado, lo entregado y lo administrado se registran por separado. */
class TreatmentController extends Controller
{
    public function __construct(private readonly TreatmentFlow $flow, private readonly AccessLogger $access) {}

    public function show(string $prescription): JsonResponse
    {
        $row = Prescription::query()->findOrFail($prescription);
        $this->access->record('view', 'prescription_treatment', $row->id);

        return response()->json(['data' => $this->flow->history($row)]);
    }

    public function dispense(DispenseRequest $request, string $prescription): JsonResponse
    {
        $row = Prescription::query()->findOrFail($prescription);
        /** @var array{prescription_item_id: string, quantity: float|int|string, quantity_unit: string, note?: string|null} $data */
        $data = $request->validated();
        $this->flow->dispense($row, $data);

        return response()->json(['data' => $this->flow->history($row)], 201);
    }

    public function administer(AdministerRequest $request, string $prescription): JsonResponse
    {
        $row = Prescription::query()->findOrFail($prescription);
        /** @var array{prescription_item_id: string, status: string, administered_at?: string|null, dose_amount?: float|int|string|null, dose_unit?: string|null, route?: string|null, reason?: string|null, note?: string|null} $data */
        $data = $request->validated();
        $result = $this->flow->administer($row, $data);

        return response()->json(['data' => $this->flow->history($row), 'warnings' => $result['warnings']], 201);
    }

    public function voidDispensation(VoidPrescriptionRequest $request, string $dispensation): JsonResponse
    {
        $row = MedicationDispensation::query()->findOrFail($dispensation);
        $this->flow->voidDispensation($row, (string) $request->validated('reason'));

        return response()->json(['data' => $this->flow->history(Prescription::query()->findOrFail($row->prescription_id))]);
    }

    public function voidAdministration(VoidPrescriptionRequest $request, string $administration): JsonResponse
    {
        $row = MedicationAdministration::query()->findOrFail($administration);
        $this->flow->void($row, (string) $request->validated('reason'));

        return response()->json(['data' => $this->flow->history(Prescription::query()->findOrFail($row->prescription_id))]);
    }
}
