<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Application\PrescriptionFlow;
use App\Modules\Pharmacy\Domain\PrescriptionStatus;
use App\Modules\Pharmacy\Http\Requests\IssuePrescriptionRequest;
use App\Modules\Pharmacy\Http\Requests\PrescriptionRequest;
use App\Modules\Pharmacy\Http\Requests\VoidPrescriptionRequest;
use App\Modules\Pharmacy\Http\Resources\PrescriptionResource;
use App\Modules\Pharmacy\Models\Prescription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Recetas de un paciente: borrador, emisión, modificación (versión nueva) y anulación. */
class PrescriptionController extends Controller
{
    public function __construct(private readonly PrescriptionFlow $flow, private readonly AccessLogger $access) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['patient_id' => ['required', 'string'], 'encounter_id' => ['nullable', 'string'], 'status' => ['nullable', 'string', 'max:15']]);

        $rows = Prescription::query()->where('patient_id', (string) $request->query('patient_id'))
            ->when($request->query('encounter_id'), fn ($query, $id) => $query->where('encounter_id', (string) $id))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', (string) $status))
            ->with(['items.medication', 'prescriber', 'overrides', 'contraindicationOverrides'])
            ->orderByDesc('created_at')->limit(100)->get();
        $this->access->record('view', 'prescriptions', (string) $request->query('patient_id'));

        return response()->json(['data' => $rows->map(fn (Prescription $row): array => PrescriptionResource::shape($row, $row->status === PrescriptionStatus::Draft ? $this->flow->warnings($row) : []))->all()]);
    }

    public function show(string $prescription): JsonResponse
    {
        $row = Prescription::query()->findOrFail($prescription);
        $this->access->record('view', 'prescription', $row->id);

        return response()->json(['data' => PrescriptionResource::shape($row, $this->flow->warnings($row))]);
    }

    public function store(PrescriptionRequest $request): JsonResponse
    {
        /** @var array{patient_id: string, encounter_id?: string|null, instructions?: string|null, items: list<array<string, mixed>>} $data */
        $data = $request->validated();
        $row = $this->flow->createDraft($data);

        return response()->json(['data' => PrescriptionResource::shape($row, $this->flow->warnings($row))], 201);
    }

    public function update(PrescriptionRequest $request, string $prescription): JsonResponse
    {
        $row = Prescription::query()->findOrFail($prescription);
        $data = $request->validated();
        $row = $this->flow->updateDraft($row, $data, (int) $data['lock_version']);

        return response()->json(['data' => PrescriptionResource::shape($row, $this->flow->warnings($row))]);
    }

    public function destroy(string $prescription): JsonResponse
    {
        $this->flow->discardDraft(Prescription::query()->findOrFail($prescription));

        return response()->json(null, 204);
    }

    public function issue(IssuePrescriptionRequest $request, string $prescription): JsonResponse
    {
        $row = Prescription::query()->findOrFail($prescription);
        /** @var list<array{medication_id: string, reason: string}> $overrides */
        $overrides = $request->validated('overrides') ?? [];
        $row = $this->flow->issue($row, $overrides, (int) $request->validated('lock_version'));

        return response()->json(['data' => PrescriptionResource::shape($row, $this->flow->warnings($row))]);
    }

    public function revise(string $prescription): JsonResponse
    {
        $draft = $this->flow->revise(Prescription::query()->findOrFail($prescription));

        return response()->json(['data' => PrescriptionResource::shape($draft, $this->flow->warnings($draft))], 201);
    }

    public function void(VoidPrescriptionRequest $request, string $prescription): JsonResponse
    {
        $row = $this->flow->void(Prescription::query()->findOrFail($prescription), (string) $request->validated('reason'));

        return response()->json(['data' => PrescriptionResource::shape($row)]);
    }
}
