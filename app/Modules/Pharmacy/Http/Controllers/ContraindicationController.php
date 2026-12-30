<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Pharmacy\Http\Requests\ContraindicationRequest;
use App\Modules\Pharmacy\Models\Contraindication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** Contraindicaciones por condición crónica que define la clínica. */
class ContraindicationController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = Contraindication::query()->orderBy('active_ingredient')->orderBy('condition')->get();

        return response()->json(['data' => $rows->map($this->shape(...))->all()]);
    }

    public function store(ContraindicationRequest $request): JsonResponse
    {
        $data = $this->fields($request);
        $this->assertUnique($data);
        $row = new Contraindication($data + ['created_by' => Auth::id()]);
        $row->save();

        return response()->json(['data' => $this->shape($row)], 201);
    }

    public function update(ContraindicationRequest $request, string $contraindication): JsonResponse
    {
        $row = Contraindication::query()->findOrFail($contraindication);
        $data = $this->fields($request);
        $this->assertUnique($data, $row->id);
        $row->fill($data)->save();

        return response()->json(['data' => $this->shape($row)]);
    }

    public function destroy(string $contraindication): Response
    {
        Contraindication::query()->findOrFail($contraindication)->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(ContraindicationRequest $request): array
    {
        $data = $request->validated();
        $aliases = array_values(array_filter(array_map(fn (mixed $alias): string => trim((string) $alias), $data['aliases'] ?? [])));
        $note = trim((string) ($data['note'] ?? ''));

        return [
            'active_ingredient' => trim((string) $data['active_ingredient']),
            'active_ingredient_key' => SavePatientBackground::substanceKey((string) $data['active_ingredient']),
            'condition' => trim((string) $data['condition']),
            'aliases' => $aliases === [] ? null : $aliases,
            'note' => $note === '' ? null : $note,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertUnique(array $data, ?string $ignoreId = null): void
    {
        $exists = Contraindication::query()
            ->where('active_ingredient_key', $data['active_ingredient_key'])
            ->whereRaw('LOWER(`condition`) = ?', [mb_strtolower((string) $data['condition'])])
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($exists) {
            throw new ApiProblem(422, 'Ya existe esa contraindicación para el principio activo.', 'contraindication_duplicate');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(Contraindication $row): array
    {
        return [
            'id' => $row->id, 'active_ingredient' => $row->active_ingredient, 'condition' => $row->condition,
            'aliases' => $row->aliases ?? [], 'note' => $row->note,
        ];
    }
}
