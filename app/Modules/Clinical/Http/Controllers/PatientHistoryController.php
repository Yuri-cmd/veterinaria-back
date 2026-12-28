<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Admission\Models\VitalSign;
use App\Modules\Clinical\Domain\EncounterKind;
use App\Modules\Clinical\Domain\EncounterStatus;
use App\Modules\Clinical\Http\Resources\EncounterResource;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterDiagnosis;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Scheduling\Application\ClinicTime;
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
        ]);
        $found = Patient::query()->whereKey($patient)->firstOrFail();

        $query = Encounter::query()->with(['staff:id,full_name', 'diagnoses.diagnosis'])->where('patient_id', $found->id);
        $total = (clone $query)->count();
        $query
            ->when($request->filled('kind'), fn ($inner) => $inner->where('kind', (string) $request->query('kind')))
            ->when($request->filled('status'), fn ($inner) => $inner->where('status', (string) $request->query('status')))
            ->when($request->filled('from'), fn ($inner) => $inner->where('occurred_at', '>=', $this->clock->at((string) $request->query('from'), '00:00')->utc()))
            ->when($request->filled('to'), fn ($inner) => $inner->where('occurred_at', '<', $this->clock->at((string) $request->query('to'), '00:00')->addDay()->utc()))
            ->when($request->filled('diagnosis'), function ($inner) use ($request): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('diagnosis'))).'%';
                $inner->whereHas('diagnoses.diagnosis', fn ($match) => $match->where('name', 'like', $like)->orWhere('synonyms', 'like', $like));
            });
        $encounters = $query->orderByDesc('occurred_at')->limit(100)->get();

        $access->record(AccessLogger::VIEW, 'patient_history', $found->id);

        $latest = VitalSign::query()->where('patient_id', $found->id)->orderByDesc('measured_at')->first();
        $weights = PatientWeight::query()->where('patient_id', $found->id)->orderByDesc('measured_at')->limit(30)->get()->reverse()->values();

        return response()->json(['data' => [
            'patient' => ['id' => $found->id, 'name' => $found->name, 'code' => $found->code, 'species' => $found->species, 'status' => $found->status],
            'total' => $total,
            'latest_vitals' => $latest === null ? null : EncounterResource::vitalShape($latest),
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
}
