<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Clinical\Domain\FormField;
use App\Modules\Clinical\Http\Requests\ClinicalFormRequest;
use App\Modules\Clinical\Models\ClinicalForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Campos adicionales de la consulta que define la dirección médica. No se borran: se desactivan. */
class ClinicalFormController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => ClinicalForm::query()->orderBy('name')->get()->map($this->shape(...))->all()]);
    }

    public function store(ClinicalFormRequest $request): JsonResponse
    {
        $form = new ClinicalForm($this->attributes($request) + ['is_active' => true, 'created_by' => Auth::id()]);
        $form->save();

        return response()->json(['data' => $this->shape($form)], 201);
    }

    public function update(ClinicalFormRequest $request, string $form): JsonResponse
    {
        $row = ClinicalForm::query()->findOrFail($form);
        $row->fill($this->attributes($request))->save();

        return response()->json(['data' => $this->shape($row)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(ClinicalFormRequest $request): array
    {
        $data = $request->validated();
        $fields = [];
        foreach (array_values($data['fields']) as $field) {
            $options = $field['type'] === FormField::CHOICE ? array_values(array_filter(array_map(trim(...), $field['options'] ?? []))) : [];
            if ($field['type'] === FormField::CHOICE && count($options) < 2) {
                throw new ApiProblem(422, "La lista «{$field['label']}» necesita al menos dos opciones.", 'form_options_required');
            }
            $unit = $field['type'] === FormField::NUMBER ? trim((string) ($field['unit'] ?? '')) : '';
            $fields[] = [
                'key' => (string) ($field['key'] ?? '') !== '' ? (string) $field['key'] : Str::lower(Str::random(10)),
                'label' => trim((string) $field['label']),
                'type' => (string) $field['type'],
                'unit' => $unit === '' ? null : $unit,
                'options' => $options,
                'required' => (bool) ($field['required'] ?? false),
            ];
        }

        return [
            'name' => trim((string) $data['name']),
            'species' => $data['species'] === [] ? null : array_values($data['species']),
            'kinds' => $data['kinds'] === [] ? null : array_values($data['kinds']),
            'specialty_code' => $data['specialty_code'] ?? null,
            'fields' => $fields,
        ] + (array_key_exists('is_active', $data) ? ['is_active' => (bool) $data['is_active']] : []);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(ClinicalForm $form): array
    {
        return [
            'id' => $form->id, 'name' => $form->name, 'species' => $form->species ?? [], 'kinds' => $form->kinds ?? [],
            'specialty_code' => $form->specialty_code, 'fields' => $form->fields, 'is_active' => $form->is_active,
        ];
    }
}
