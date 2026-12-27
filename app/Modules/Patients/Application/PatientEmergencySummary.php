<?php

namespace App\Modules\Patients\Application;

use App\Modules\Clients\Models\ClientContact;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAllergy;
use App\Modules\Patients\Models\PatientHistoryItem;
use Illuminate\Support\Carbon;

/**
 * Resumen de una pantalla para una urgencia: quién es el paciente, a quién llamar y lo que no se debe pasar por alto.
 *
 * Lo clínico (alergias y condiciones crónicas vigentes) solo se incluye para quien puede ver antecedentes; el teléfono
 * del titular, solo para quien puede ver clientes. El texto libre de detalle y reacción nunca se incluye: es un resumen.
 *
 * @phpstan-type Summary array{
 *     patient: array<string, mixed>,
 *     owner: array{client_id: string, full_name: string|null, phone: string|null}|null,
 *     alerts: list<array<string, mixed>>,
 *     allergies: list<array{substance: string, severity: string}>,
 *     conditions: list<string>,
 *     clinical_included: bool,
 *     generated_at: string
 * }
 */
final class PatientEmergencySummary
{
    public function __construct(private readonly PatientAlerts $alerts) {}

    /**
     * @return Summary
     */
    public function for(Patient $patient, bool $includeClinical, bool $includePhone): array
    {
        $patient->loadMissing(['owners.client', 'weights']);
        $weight = $patient->weights->sortByDesc('measured_at')->first();
        $primary = $patient->owners->first(fn ($owner): bool => $owner->ends_at === null || ! $owner->ends_at->isPast());

        $phone = null;
        if ($primary !== null && $includePhone) {
            $contacts = ClientContact::query()->where('client_id', $primary->client_id)->where('type', 'phone')->orderByDesc('is_primary')->orderBy('created_at')->first();
            $phone = $contacts?->value;
        }

        $allergies = [];
        $conditions = [];
        if ($includeClinical) {
            $allergies = PatientAllergy::query()->where('patient_id', $patient->id)->where('status', 'active')->orderBy('substance')->get()
                ->map(fn (PatientAllergy $allergy): array => ['substance' => $allergy->substance, 'severity' => $allergy->severity])->values()->all();
            $conditions = PatientHistoryItem::query()->where('patient_id', $patient->id)->where('status', 'active')->where('kind', 'chronic')->orderBy('title')->get()
                ->map(fn (PatientHistoryItem $item): string => $item->title)->values()->all();
        }

        return [
            'patient' => [
                'id' => $patient->id,
                'code' => $patient->code,
                'name' => $patient->name,
                'species' => $patient->species,
                'breed' => $patient->breed,
                'sex' => $patient->sex,
                'reproductive_status' => $patient->reproductive_status,
                'age' => PatientAge::label($patient->birth_date, $patient->birth_precision, $patient->deceased_at, $patient->organization_id),
                'color' => $patient->color,
                'microchip' => $patient->microchip,
                'status' => $patient->status,
                'is_provisional' => (bool) $patient->is_provisional,
                'last_weight_kg' => $weight?->weight_kg,
                'last_weight_at' => $weight?->measured_at->toIso8601ZuluString('microsecond'),
            ],
            'owner' => $primary === null ? null : ['client_id' => $primary->client_id, 'full_name' => $primary->client?->full_name, 'phone' => $phone],
            'alerts' => $this->alerts->for($patient, $includeClinical),
            'allergies' => $allergies,
            'conditions' => $conditions,
            'clinical_included' => $includeClinical,
            'generated_at' => Carbon::now()->toIso8601ZuluString('microsecond'),
        ];
    }
}
