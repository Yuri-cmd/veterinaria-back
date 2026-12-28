<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Pharmacy\Domain\Dosage;
use App\Modules\Pharmacy\Http\Requests\MedicationRequest;
use App\Modules\Pharmacy\Http\Resources\PrescriptionResource;
use App\Modules\Pharmacy\Models\Medication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Catálogo de medicamentos de la clínica. */
class MedicationController extends Controller
{
    public function options(): JsonResponse
    {
        return response()->json(['data' => ['dose_units_per_kg' => Dosage::PER_KG, 'dose_units' => Dosage::ABSOLUTE]]);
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
            ->orderBy('name')->limit(200)->get();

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
