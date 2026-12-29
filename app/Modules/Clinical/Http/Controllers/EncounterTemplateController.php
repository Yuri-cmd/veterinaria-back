<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Clinical\Domain\EncounterForm;
use App\Modules\Clinical\Models\EncounterTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Plantillas de consulta de la clínica: textos que se vuelcan en los campos vacíos. */
class EncounterTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = EncounterTemplate::query()->where('is_active', true)->orderBy('name')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (EncounterTemplate $row): array => $this->shape($row, $request))->all()]);
    }

    public function store(Request $request, TenantContext $tenant): JsonResponse
    {
        $allowed = ['reason', ...array_keys(EncounterForm::ANAMNESIS), 'assessment', 'plan'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('encounter_templates', 'name')->where('organization_id', $tenant->organizationId())->where('is_active', true)],
            'fields' => ['required', 'array:'.implode(',', $allowed)],
            'fields.*' => ['nullable', 'string', 'max:3000'],
        ], ['name.unique' => 'Ya existe una plantilla con ese nombre.']);

        $fields = array_filter(array_map(fn (?string $value): string => trim((string) $value), $data['fields']), fn (string $value): bool => $value !== '');
        if ($fields === []) {
            throw ValidationException::withMessages(['fields' => ['Escribe algo en la consulta antes de guardarla como plantilla.']]);
        }
        $row = EncounterTemplate::query()->create(['name' => trim($data['name']), 'fields' => $fields, 'is_active' => true, 'created_by' => $request->user()?->getKey()]);

        return response()->json(['data' => $this->shape($row, $request)], 201);
    }

    public function destroy(Request $request, string $template): JsonResponse
    {
        $row = EncounterTemplate::query()->findOrFail($template);
        if (! $this->canRemove($row, $request)) {
            throw new ApiProblem(403, 'Solo la quita quien la creó o la dirección médica.', 'not_template_owner');
        }
        $row->update(['is_active' => false]);

        return response()->json(null, 204);
    }

    private function canRemove(EncounterTemplate $row, Request $request): bool
    {
        return $row->created_by === $request->user()?->getKey() || $request->user()?->can('clinical.diagnosis.manage') === true;
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(EncounterTemplate $row, Request $request): array
    {
        return ['id' => $row->id, 'name' => $row->name, 'fields' => $row->fields, 'can_remove' => $this->canRemove($row, $request)];
    }
}
