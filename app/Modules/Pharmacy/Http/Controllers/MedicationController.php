<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Core\Catalogs\InCatalog;
use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Pharmacy\Application\AdverseReactions;
use App\Modules\Pharmacy\Application\Contraindications;
use App\Modules\Pharmacy\Domain\Dosage;
use App\Modules\Pharmacy\Http\Requests\MedicationRequest;
use App\Modules\Pharmacy\Http\Resources\PrescriptionResource;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationDoseLimit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Catálogo de medicamentos de la clínica. */
class MedicationController extends Controller
{
    public function options(): JsonResponse
    {
        return response()->json(['data' => ['dose_units_per_kg' => Dosage::PER_KG, 'dose_units' => Dosage::ABSOLUTE]]);
    }

    /** Lo que la calculadora de la receta necesita del paciente: último peso y máximos de su especie. */
    public function doseContext(Request $request, AdverseReactions $reactions, Contraindications $contraindications): JsonResponse
    {
        $request->validate(['patient_id' => ['required', 'string']]);
        $patient = Patient::query()->findOrFail($request->string('patient_id')->toString());
        $weight = PatientWeight::query()->where('patient_id', $patient->id)->orderByDesc('measured_at')->first();
        $staleDays = (int) config('pharmacy.stale_weight_days', 30);

        $active = Medication::query()->where('is_active', true)->get();
        $blocked = [];
        foreach ($contraindications->conflicts($patient->id, $active) as $conflict) {
            $blocked[$conflict['medication_id']] ??= "No se recomienda con «{$conflict['matched']}». Al emitir se pedirá el motivo.";
        }

        return response()->json(['data' => [
            'contraindications' => (object) $blocked,
            'weight_kg' => $weight === null ? null : (float) $weight->weight_kg,
            'weight_measured_at' => $weight?->measured_at->toIso8601String(),
            'weight_stale' => $weight !== null && $weight->measured_at->lt(CarbonImmutable::now('UTC')->subDays($staleDays)),
            'reactions' => (object) $reactions->warningsFor($patient->id, $active),
            'limits' => MedicationDoseLimit::query()->where('species', $patient->species)->get()->map(fn (MedicationDoseLimit $limit): array => [
                'medication_id' => $limit->medication_id,
                'unit' => $limit->unit,
                'max_per_dose' => (float) $limit->max_per_dose,
                'max_per_day' => $limit->max_per_day === null ? null : (float) $limit->max_per_day,
            ])->values()->all(),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:80'], 'all' => ['nullable', 'boolean']]);
        $search = trim((string) $request->query('search', ''));

        $items = Medication::query()
            ->when(! $request->boolean('all'), fn ($query) => $query->where('is_active', true))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('active_ingredient', 'like', $like));
            })
            ->with('doseLimits')->orderBy('name')->limit(200)->get();

        return response()->json(['data' => $items->map(PrescriptionResource::medication(...))->all()]);
    }

    public function store(MedicationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->assertUnique($data);
        $medication = new Medication($this->fields($data) + ['is_active' => true]);
        $medication->save();

        return response()->json(['data' => PrescriptionResource::medication($medication)], 201);
    }

    public function update(MedicationRequest $request, string $medication): JsonResponse
    {
        $row = Medication::query()->findOrFail($medication);
        $data = $request->validated();
        $this->assertUnique($data + ['name' => $row->name, 'form' => $row->form, 'concentration' => $row->concentration], $row->id);
        $row->fill($this->fields($data))->save();

        return response()->json(['data' => PrescriptionResource::medication($row)]);
    }

    /** Reemplaza los máximos por especie de un medicamento. */
    public function limits(Request $request, string $medication): JsonResponse
    {
        $row = Medication::query()->findOrFail($medication);
        $data = $request->validate([
            'limits' => ['present', 'array', 'max:20'],
            'limits.*.species' => ['required', 'string', 'distinct', new InCatalog('species')],
            'limits.*.unit' => ['required', Rule::in(Dosage::PER_KG)],
            'limits.*.max_per_dose' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'limits.*.max_per_day' => ['nullable', 'numeric', 'gte:limits.*.max_per_dose', 'max:1000000'],
        ], ['limits.*.species.distinct' => 'Hay dos máximos para la misma especie.', 'limits.*.max_per_day.gte' => 'El máximo por día no puede ser menor que el de una toma.']);

        DB::transaction(function () use ($row, $data): void {
            $row->doseLimits()->get()->each->delete();
            foreach ($data['limits'] as $limit) {
                $row->doseLimits()->create($limit);
            }
        });

        return response()->json(['data' => PrescriptionResource::medication($row->load('doseLimits'))]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $fields = array_intersect_key($data, array_flip(['name', 'active_ingredient', 'form', 'concentration', 'presentation', 'is_controlled', 'is_active']));
        if (isset($fields['active_ingredient'])) {
            $fields['active_ingredient_key'] = SavePatientBackground::substanceKey((string) $fields['active_ingredient']);
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertUnique(array $data, ?string $ignoreId = null): void
    {
        $exists = Medication::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $data['name']))])
            ->where('form', (string) $data['form'])
            ->where('concentration', $data['concentration'] ?? null)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($exists) {
            throw new ApiProblem(422, 'Ya existe un medicamento con ese nombre, forma y concentración.', 'medication_duplicate');
        }
    }
}
