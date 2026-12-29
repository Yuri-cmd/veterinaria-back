<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Clinical\Application\DiagnosisFlow;
use App\Modules\Clinical\Domain\DiagnosisCatalog;
use App\Modules\Clinical\Http\Requests\DiagnosisRequest;
use App\Modules\Clinical\Http\Requests\EncounterDiagnosisRequest;
use App\Modules\Clinical\Http\Resources\DiagnosisResource;
use App\Modules\Clinical\Http\Resources\EncounterResource;
use App\Modules\Clinical\Models\Diagnosis;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\PatientDiagnosis;
use App\Modules\Patients\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Catálogo de diagnósticos, diagnósticos de la consulta y problemas del paciente. */
class DiagnosisController extends Controller
{
    public function options(): JsonResponse
    {
        return response()->json(['data' => DiagnosisCatalog::describe()]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:80'], 'species' => ['nullable', 'string', 'max:30'], 'all' => ['nullable', 'boolean']]);
        $search = trim((string) $request->query('search', ''));
        $species = (string) $request->query('species', '');

        $items = Diagnosis::query()
            ->when(! $request->boolean('all'), fn ($query) => $query->where('is_active', true))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('synonyms', 'like', $like));
            })
            ->orderBy('name')->limit(200)->get()
            ->when($species !== '', fn ($rows) => $rows->filter(fn (Diagnosis $row): bool => $row->appliesTo($species)))
            ->values();

        return response()->json(['data' => $items->map(DiagnosisResource::shape(...))->all()]);
    }

    public function store(DiagnosisRequest $request): JsonResponse
    {
        $data = $request->validated();
        if (Diagnosis::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $data['name']))])->exists()) {
            throw new ApiProblem(422, 'Ya existe un diagnóstico con ese nombre.', 'diagnosis_duplicate');
        }
        $diagnosis = new Diagnosis($this->fields($data) + ['is_active' => true]);
        $diagnosis->save();

        return response()->json(['data' => DiagnosisResource::shape($diagnosis)], 201);
    }

    public function update(DiagnosisRequest $request, string $diagnosis): JsonResponse
    {
        $model = Diagnosis::query()->whereKey($diagnosis)->firstOrFail();
        $data = $request->validated();
        if (isset($data['name']) && Diagnosis::query()->whereKeyNot($model->id)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $data['name']))])->exists()) {
            throw new ApiProblem(422, 'Ya existe un diagnóstico con ese nombre.', 'diagnosis_duplicate');
        }
        if (! empty($data['replaced_by'])) {
            if ($data['replaced_by'] === $model->id || ! Diagnosis::query()->whereKey((string) $data['replaced_by'])->where('is_active', true)->exists()) {
                throw new ApiProblem(422, 'Elige un diagnóstico activo distinto como sustituto.', 'diagnosis_replacement_invalid');
            }
            $data['is_active'] = false;
        }
        $model->fill($this->fields($data))->save();

        return response()->json(['data' => DiagnosisResource::shape($model)]);
    }

    public function addToEncounter(EncounterDiagnosisRequest $request, string $encounter, DiagnosisFlow $flow): JsonResponse
    {
        $model = EncounterController::find($encounter);
        $flow->add($model, $request->validated());

        return response()->json(['data' => EncounterResource::detail($model->refresh()->load(Encounter::DETAIL_RELATIONS))], 201);
    }

    public function changeInEncounter(EncounterDiagnosisRequest $request, string $encounter, string $row, DiagnosisFlow $flow): JsonResponse
    {
        $model = EncounterController::find($encounter);
        $flow->change($model, $row, $request->validated());

        return response()->json(['data' => EncounterResource::detail($model->refresh()->load(Encounter::DETAIL_RELATIONS))]);
    }

    public function removeFromEncounter(string $encounter, string $row, DiagnosisFlow $flow): JsonResponse
    {
        $model = EncounterController::find($encounter);
        $flow->remove($model, $row);

        return response()->json(['data' => EncounterResource::detail($model->refresh()->load(Encounter::DETAIL_RELATIONS))]);
    }

    public function problems(string $patient): JsonResponse
    {
        $found = Patient::query()->whereKey($patient)->firstOrFail();
        $rows = PatientDiagnosis::query()->with('diagnosis')->where('patient_id', $found->id)
            ->orderByRaw("status = 'active' desc")->orderByDesc('onset_date')->get();

        return response()->json(['data' => $rows->map(DiagnosisResource::problem(...))->all()]);
    }

    public function resolve(string $problem, DiagnosisFlow $flow): JsonResponse
    {
        return response()->json(['data' => DiagnosisResource::problem($flow->resolveProblem($problem))]);
    }

    public function reopen(string $problem, DiagnosisFlow $flow): JsonResponse
    {
        return response()->json(['data' => DiagnosisResource::problem($flow->reopenProblem($problem))]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $fields = array_intersect_key($data, array_flip(['name', 'classification', 'risk', 'synonyms', 'species', 'is_zoonotic', 'is_active', 'replaced_by']));
        foreach (['synonyms', 'species'] as $list) {
            if (array_key_exists($list, $fields)) {
                $clean = array_values(array_unique(array_filter(array_map(fn (mixed $value): string => trim((string) $value), (array) $fields[$list]), fn (string $value): bool => $value !== '')));
                $fields[$list] = $clean === [] ? null : $clean;
            }
        }
        if (isset($fields['name'])) {
            $fields['name'] = trim((string) $fields['name']);
        }
        unset($fields['replaced_by']);
        if (! empty($data['replaced_by'])) {
            $fields['replaced_by'] = $data['replaced_by'];
        } elseif (($data['is_active'] ?? null) === true) {
            // Al reactivarlo deja de estar sustituido.
            $fields['replaced_by'] = null;
        }

        return $fields;
    }
}
