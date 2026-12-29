<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Admission\Models\VitalSign;
use App\Modules\Clinical\Domain\EncounterKind;
use App\Modules\Clinical\Domain\EncounterStatus;
use App\Modules\Clinical\Http\Requests\ExportHistoryRequest;
use App\Modules\Clinical\Http\Resources\EncounterResource;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterDiagnosis;
use App\Modules\Documents\Domain\DocumentStatus;
use App\Modules\Documents\Models\Document;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Pharmacy\Domain\PrescriptionStatus;
use App\Modules\Pharmacy\Http\Resources\AdverseReactionResource;
use App\Modules\Pharmacy\Models\AdverseReaction;
use App\Modules\Pharmacy\Models\MedicationAdministration;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Historia clínica del paciente: línea de tiempo de sus consultas con filtros, últimos signos vitales y curva de peso. */
class PatientHistoryController extends Controller
{
    public function __construct(private readonly ClinicTime $clock) {}

    public function show(Request $request, string $patient, AccessLogger $access): JsonResponse
    {
        $request->validate([
            'kind' => ['nullable', Rule::in(array_map(fn (EncounterKind $kind): string => $kind->value, EncounterKind::cases()))],
            'status' => ['nullable', Rule::in(array_map(fn (EncounterStatus $status): string => $status->value, EncounterStatus::cases()))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'diagnosis' => ['nullable', 'string', 'max:80'],
            'staff_id' => ['nullable', 'string', 'max:26'],
        ]);
        $found = Patient::query()->whereKey($patient)->firstOrFail();

        $query = Encounter::query()->with(['staff:id,full_name', 'diagnoses.diagnosis'])->where('patient_id', $found->id);
        $total = (clone $query)->count();
        $query
            ->when($request->filled('kind'), fn ($inner) => $inner->where('kind', (string) $request->query('kind')))
            ->when($request->filled('staff_id'), fn ($inner) => $inner->where('staff_id', (string) $request->query('staff_id')))
            ->when($request->filled('status'), fn ($inner) => $inner->where('status', (string) $request->query('status')))
            ->when($request->filled('from'), fn ($inner) => $inner->where('occurred_at', '>=', $this->clock->at((string) $request->query('from'), '00:00')->utc()))
            ->when($request->filled('to'), fn ($inner) => $inner->where('occurred_at', '<', $this->clock->at((string) $request->query('to'), '00:00')->addDay()->utc()))
            ->when($request->filled('diagnosis'), function ($inner) use ($request): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('diagnosis'))).'%';
                $inner->whereHas('diagnoses.diagnosis', fn ($match) => $match->where('name', 'like', $like)->orWhere('synonyms', 'like', $like));
            });
        $encounters = $query->orderByDesc('occurred_at')->limit(100)->get();

        $access->record(AccessLogger::VIEW, 'patient_history', $found->id);
        $staffOptions = Staff::query()->whereIn('id', Encounter::query()->where('patient_id', $found->id)->select('staff_id'))->orderBy('full_name')->get(['id', 'full_name'])
            ->map(fn (Staff $staff): array => ['id' => $staff->id, 'name' => $staff->full_name])->all();

        $latest = VitalSign::query()->where('patient_id', $found->id)->orderByDesc('measured_at')->first();
        $weights = PatientWeight::query()->where('patient_id', $found->id)->orderByDesc('measured_at')->limit(30)->get()->reverse()->values();

        return response()->json(['data' => [
            'patient' => ['id' => $found->id, 'name' => $found->name, 'code' => $found->code, 'species' => $found->species, 'status' => $found->status],
            'total' => $total,
            'staff_options' => $staffOptions,
            'latest_vitals' => $latest === null ? null : EncounterResource::vitalShape($latest),
            'active_medications' => $this->activeMedications($found->id),
            'adverse_reactions' => AdverseReaction::query()->with(['medication', 'recorder'])->where('patient_id', $found->id)->orderByDesc('occurred_on')->limit(50)->get()
                ->map(fn (AdverseReaction $row): array => AdverseReactionResource::shape($row))->all(),
            'prescriptions' => $this->prescriptionEvents($request, $found->id),
            'documents' => $this->documentEvents($request, $found->id),
            'weights' => $weights->map(fn (PatientWeight $weight): array => ['id' => $weight->id, 'measured_at' => $weight->measured_at->toIso8601String(), 'weight_kg' => (float) $weight->weight_kg])->all(),
            'encounters' => $encounters->map(fn (Encounter $encounter): array => [
                'id' => $encounter->id,
                'code' => $encounter->code,
                'status' => $encounter->status->value,
                'status_label' => $encounter->status->label(),
                'kind' => $encounter->kind->value,
                'kind_label' => $encounter->kind->label(),
                'occurred_at' => $encounter->occurred_at->toIso8601String(),
                'is_late' => $encounter->is_late,
                'staff' => $encounter->staff?->full_name,
                'reason' => $encounter->reason,
                'severity' => $encounter->severity,
                'diagnoses' => $encounter->diagnoses->map(fn (EncounterDiagnosis $row): array => [
                    'id' => $row->id, 'name' => $row->diagnosis->name, 'type' => $row->type->value, 'type_label' => $row->type->label(), 'is_primary' => $row->is_primary,
                ])->values()->all(),
            ])->all(),
        ]]);
    }

    /**
     * Medicación en curso: líneas de recetas emitidas cuya duración aún no termina (o sin duración fija), con su última
     * toma registrada. Las recetas anuladas o reemplazadas por una versión nueva no cuentan.
     *
     * @return list<array<string, mixed>>
     */
    private function activeMedications(string $patientId): array
    {
        $now = CarbonImmutable::now();
        $prescriptions = Prescription::query()->with(['items.medication', 'prescriber'])
            ->where('patient_id', $patientId)->where('status', PrescriptionStatus::Issued->value)
            ->orderByDesc('issued_at')->limit(50)->get();

        $last = MedicationAdministration::query()
            ->whereIn('prescription_id', $prescriptions->pluck('id'))->whereNull('voided_at')
            ->orderBy('administered_at')->get()->keyBy('prescription_item_id');

        $rows = [];
        foreach ($prescriptions as $prescription) {
            $issuedAt = $prescription->issued_at ?? $prescription->created_at;
            foreach ($prescription->items as $item) {
                $endsAt = $item->duration_days === null ? null : $issuedAt->addDays($item->duration_days);
                if ($endsAt !== null && $endsAt->lessThan($now)) {
                    continue;
                }
                $given = $last->get($item->id);
                $rows[] = [
                    'prescription_id' => $prescription->id,
                    'prescription_code' => $prescription->code,
                    'item_id' => $item->id,
                    'medication' => $item->medication?->name,
                    'dose_amount' => (float) $item->dose_amount,
                    'dose_unit' => $item->dose_unit,
                    'route' => $item->route,
                    'frequency_hours' => $item->frequency_hours,
                    'duration_days' => $item->duration_days,
                    'prescriber' => $prescription->prescriber?->full_name,
                    'started_at' => $issuedAt->toIso8601String(),
                    'ends_at' => $endsAt?->toIso8601String(),
                    'last_administration' => $given === null ? null : [
                        'status' => $given->status->value,
                        'status_label' => $given->status->label(),
                        'at' => $given->administered_at->toIso8601String(),
                    ],
                ];
            }
        }

        return $rows;
    }

    /**
     * Recetas como eventos de la línea de tiempo: las emitidas y las anuladas (una versión reemplazada ya está en la
     * nueva y un borrador aún no es receta). Los filtros propios de consultas (tipo, estado, diagnóstico) las ocultan.
     *
     * @return list<array<string, mixed>>
     */
    private function prescriptionEvents(Request $request, string $patientId): array
    {
        if ($request->filled('kind') || $request->filled('status') || $request->filled('diagnosis')) {
            return [];
        }

        return Prescription::query()->with(['items.medication', 'prescriber'])
            ->where('patient_id', $patientId)
            ->whereIn('status', [PrescriptionStatus::Issued->value, PrescriptionStatus::Void->value])
            ->when($request->filled('staff_id'), fn ($inner) => $inner->where('staff_id', (string) $request->query('staff_id')))
            ->when($request->filled('from'), fn ($inner) => $inner->where('issued_at', '>=', $this->clock->at((string) $request->query('from'), '00:00')->utc()))
            ->when($request->filled('to'), fn ($inner) => $inner->where('issued_at', '<', $this->clock->at((string) $request->query('to'), '00:00')->addDay()->utc()))
            ->orderByDesc('issued_at')->limit(100)->get()
            ->map(fn (Prescription $prescription): array => [
                'id' => $prescription->id,
                'code' => $prescription->code,
                'version' => $prescription->version,
                'status' => $prescription->status->value,
                'status_label' => $prescription->status->label(),
                'occurred_at' => ($prescription->issued_at ?? $prescription->created_at)->toIso8601String(),
                'encounter_id' => $prescription->encounter_id,
                'staff' => $prescription->prescriber?->full_name,
                'medications' => $prescription->items->map(fn ($item): string => $item->medication->name ?? 'Medicamento')->values()->all(),
            ])->values()->all();
    }

    /**
     * Documentos emitidos como eventos de la línea de tiempo (sin borradores ni sustituidos), solo para quien puede ver
     * documentos. Los filtros propios de consultas y el de profesional los ocultan.
     *
     * @return list<array<string, mixed>>
     */
    private function documentEvents(Request $request, string $patientId): array
    {
        if ($request->filled('kind') || $request->filled('status') || $request->filled('diagnosis') || $request->filled('staff_id')
            || ! $request->user()?->can('documents.document.create')) {
            return [];
        }

        return Document::query()
            ->where('patient_id', $patientId)
            ->whereIn('status', [DocumentStatus::Issued->value, DocumentStatus::Signed->value, DocumentStatus::Void->value])
            ->whereNotNull('issued_at')
            ->when($request->filled('from'), fn ($inner) => $inner->where('issued_at', '>=', $this->clock->at((string) $request->query('from'), '00:00')->utc()))
            ->when($request->filled('to'), fn ($inner) => $inner->where('issued_at', '<', $this->clock->at((string) $request->query('to'), '00:00')->addDay()->utc()))
            ->orderByDesc('issued_at')->limit(100)->get()
            ->map(fn (Document $document): array => [
                'id' => $document->id,
                'code' => $document->code,
                'title' => $document->title,
                'status' => $document->status->value,
                'status_label' => $document->status->label(),
                'occurred_at' => ($document->issued_at ?? $document->created_at)->toIso8601String(),
            ])->values()->all();
    }

    /**
     * Datos para imprimir o guardar como PDF la historia (completa o de las consultas elegidas). Pide un motivo y deja
     * constancia en `access_logs` como exportación. Solo incluye consultas cerradas y nunca las notas restringidas.
     */
    public function export(ExportHistoryRequest $request, string $patient, AccessLogger $access): JsonResponse
    {
        $found = Patient::query()->whereKey($patient)->firstOrFail();
        $ids = array_values(array_filter((array) $request->validated('encounter_ids', [])));

        $encounters = Encounter::query()->with(Encounter::DETAIL_RELATIONS)
            ->where('patient_id', $found->id)->where('status', EncounterStatus::Closed->value)
            ->when($ids !== [], fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('occurred_at')->get();
        if ($encounters->isEmpty()) {
            throw new ApiProblem(422, 'No hay consultas cerradas para exportar.', 'nothing_to_export');
        }

        $reason = trim((string) $request->validated('reason'));
        $access->record(AccessLogger::EXPORT, 'patient_history', $found->id, $reason);

        return response()->json(['data' => [
            'patient' => ['id' => $found->id, 'name' => $found->name, 'code' => $found->code, 'species' => $found->species, 'breed' => $found->breed, 'sex' => $found->sex],
            'generated_at' => CarbonImmutable::now()->toIso8601String(),
            'generated_by' => $request->user()?->name,
            'reason' => $reason,
            'encounters' => $encounters->map(function (Encounter $encounter): array {
                $detail = EncounterResource::detail($encounter, false);
                unset($detail['restricted_note'], $detail['has_restricted_note']);

                return $detail;
            })->all(),
            'prescriptions' => $this->exportedPrescriptions($found->id, $ids),
        ]]);
    }

    /**
     * Recetas vigentes (emitidas) para la exportación: las de las consultas elegidas, o todas si no se eligió ninguna.
     *
     * @param  list<string>  $encounterIds
     * @return list<array<string, mixed>>
     */
    private function exportedPrescriptions(string $patientId, array $encounterIds): array
    {
        return Prescription::query()->with(['items.medication', 'prescriber'])
            ->where('patient_id', $patientId)->where('status', PrescriptionStatus::Issued->value)
            ->when($encounterIds !== [], fn ($query) => $query->whereIn('encounter_id', $encounterIds))
            ->orderBy('issued_at')->get()
            ->map(fn (Prescription $prescription): array => [
                'code' => $prescription->code,
                'version' => $prescription->version,
                'issued_at' => ($prescription->issued_at ?? $prescription->created_at)->toIso8601String(),
                'prescriber' => $prescription->prescriber?->full_name,
                'items' => $prescription->items->map(fn ($item): array => [
                    'medication' => $item->medication?->name,
                    'dose_amount' => (float) $item->dose_amount,
                    'dose_unit' => $item->dose_unit,
                    'route' => $item->route,
                    'frequency_hours' => $item->frequency_hours,
                    'duration_days' => $item->duration_days,
                    'instructions' => $item->instructions,
                ])->values()->all(),
            ])->values()->all();
    }
}
