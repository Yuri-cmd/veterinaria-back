<?php

namespace App\Modules\Clinical\Http\Resources;

use App\Modules\Admission\Models\VitalSign;
use App\Modules\Clinical\Application\ClosingRules;
use App\Modules\Clinical\Application\EncounterForms;
use App\Modules\Clinical\Domain\EncounterForm;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterAddendum;
use App\Modules\Clinical\Models\EncounterDiagnosis;
use Illuminate\Support\Facades\Auth;

/** Forma de una consulta para la API. Las notas restringidas solo salen para quien tiene ese permiso. */
final class EncounterResource
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Encounter $encounter): array
    {
        return [
            'id' => $encounter->id,
            'code' => $encounter->code,
            'status' => $encounter->status->value,
            'status_label' => $encounter->status->label(),
            'kind' => $encounter->kind->value,
            'kind_label' => $encounter->kind->label(),
            'patient' => $encounter->patient === null ? null : ['id' => $encounter->patient->id, 'name' => $encounter->patient->name, 'code' => $encounter->patient->code, 'species' => $encounter->patient->species],
            'client' => $encounter->client === null ? null : ['id' => $encounter->client->id, 'name' => $encounter->client->full_name],
            'staff' => $encounter->staff === null ? null : ['id' => $encounter->staff->id, 'name' => $encounter->staff->full_name],
            'reason' => $encounter->reason,
            'occurred_at' => $encounter->occurred_at->toIso8601String(),
            'recorded_at' => $encounter->recorded_at->toIso8601String(),
            'is_late' => $encounter->is_late,
            'closed_at' => $encounter->closed_at?->toIso8601String(),
            'lock_version' => $encounter->lock_version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Encounter $encounter, bool $withMissing = true): array
    {
        $anamnesis = [];
        foreach (array_keys(EncounterForm::ANAMNESIS) as $field) {
            $anamnesis[$field] = $encounter->getAttribute($field);
        }
        $canSeeRestricted = Auth::user()?->can('clinical.note.view_restricted') === true;

        return self::summary($encounter) + [
            'admission' => $encounter->admission === null ? null : ['id' => $encounter->admission->id, 'code' => $encounter->admission->code],
            'late_reason' => $encounter->late_reason,
            'reported_by' => $encounter->reported_by,
            'anamnesis' => $anamnesis,
            'exam' => $encounter->examItems->mapWithKeys(fn ($item): array => [
                $item->section.'.'.$item->item => ['status' => $item->status, 'source' => $item->source, 'finding' => $item->finding],
            ])->all(),
            'forms' => app(EncounterForms::class)->sheet($encounter),
            'assessment' => $encounter->assessment,
            'severity' => $encounter->severity,
            'prognosis' => $encounter->prognosis,
            'plan' => $encounter->plan,
            'restricted_note' => $canSeeRestricted ? $encounter->restricted_note : null,
            'has_restricted_note' => $encounter->restricted_note !== null,
            'closing_summary' => $encounter->closing_summary,
            'copied' => $encounter->copied_fields === null ? null : [
                'code' => Encounter::query()->whereKey($encounter->copied_from_id)->value('code'),
                'fields' => $encounter->copied_fields,
            ],
            'addenda' => $encounter->addenda->map(fn (EncounterAddendum $addendum): array => [
                'id' => $addendum->id,
                'reason' => $addendum->reason,
                'body' => $addendum->body,
                'author' => $addendum->author?->name,
                'created_at' => $addendum->created_at->toIso8601String(),
            ])->values()->all(),
            'diagnoses' => $encounter->diagnoses->map(self::diagnosisRow(...))->values()->all(),
            'vitals' => self::vitals($encounter),
            'missing' => $withMissing && ! $encounter->isClosed() ? app(ClosingRules::class)->missing($encounter) : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function diagnosisRow(EncounterDiagnosis $row): array
    {
        return [
            'id' => $row->id,
            'type' => $row->type->value,
            'type_label' => $row->type->label(),
            'is_primary' => $row->is_primary,
            'note' => $row->note,
            'diagnosis' => DiagnosisResource::shape($row->diagnosis),
        ];
    }

    /**
     * Signos vitales de la atención: los tomados en el triaje de su admisión y los de la propia consulta, del más reciente al más antiguo.
     *
     * @return list<array<string, mixed>>
     */
    private static function vitals(Encounter $encounter): array
    {
        return VitalSign::query()
            ->where(fn ($query) => $query->where('encounter_id', $encounter->id)
                ->when($encounter->admission_id !== null, fn ($inner) => $inner->orWhere('admission_id', $encounter->admission_id)))
            ->orderByDesc('measured_at')->get()
            ->map(self::vitalShape(...))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function vitalShape(VitalSign $sign): array
    {
        return [
            'id' => $sign->id,
            'source' => $sign->encounter_id !== null ? 'consulta' : 'triaje',
            'measured_at' => $sign->measured_at->toIso8601String(),
            'weight_kg' => $sign->weight_kg === null ? null : (float) $sign->weight_kg,
            'temperature_c' => $sign->temperature_c === null ? null : (float) $sign->temperature_c,
            'heart_rate' => $sign->heart_rate,
            'respiratory_rate' => $sign->respiratory_rate,
            'bp_systolic' => $sign->bp_systolic,
            'bp_diastolic' => $sign->bp_diastolic,
            'spo2' => $sign->spo2,
            'note' => $sign->note,
        ];
    }
}
