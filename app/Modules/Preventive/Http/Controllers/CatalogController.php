<?php

namespace App\Modules\Preventive\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Modules\Preventive\Domain\PreventiveKind;
use App\Modules\Preventive\Http\Requests\ProductRequest;
use App\Modules\Preventive\Http\Requests\ProtocolRequest;
use App\Modules\Preventive\Models\PreventiveProduct;
use App\Modules\Preventive\Models\PreventiveProtocol;
use Illuminate\Http\JsonResponse;

class CatalogController
{
    public function index(): JsonResponse
    {
        $protocols = PreventiveProtocol::query()->orderBy('name')->get()->groupBy('product_id');

        return response()->json(['data' => PreventiveProduct::query()->orderByDesc('is_active')->orderBy('name')->get()->map(fn (PreventiveProduct $product): array => [
            ...$this->shape($product),
            'protocols' => $protocols->get($product->id, collect())->map(fn (PreventiveProtocol $row): array => $this->protocol($row))->values()->all(),
        ])->all()]);
    }

    public function storeProduct(ProductRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->assertFree((string) $data['name']);
        $product = PreventiveProduct::query()->create([...$data, 'species' => $data['species'] ?? []]);

        return response()->json(['data' => $this->shape($product->refresh())], 201);
    }

    public function updateProduct(ProductRequest $request, string $product): JsonResponse
    {
        $row = PreventiveProduct::query()->findOrFail($product);
        $data = $request->validated();
        if (isset($data['name'])) {
            $this->assertFree((string) $data['name'], $row->id);
        }
        $row->update($data);

        return response()->json(['data' => $this->shape($row)]);
    }

    public function storeProtocol(ProtocolRequest $request): JsonResponse
    {
        $data = $request->validated();
        $product = PreventiveProduct::query()->findOrFail($data['product_id']);
        if ($product->species !== [] && ! in_array($data['species'], $product->species, true)) {
            throw new ApiProblem(422, 'El producto no está indicado para esa especie.', 'wrong_species');
        }
        $protocol = PreventiveProtocol::query()->create($data);

        return response()->json(['data' => $this->protocol($protocol->refresh())], 201);
    }

    public function updateProtocol(ProtocolRequest $request, string $protocol): JsonResponse
    {
        $row = PreventiveProtocol::query()->findOrFail($protocol);
        $row->update($request->validated());

        return response()->json(['data' => $this->protocol($row)]);
    }

    private function assertFree(string $name, ?string $except = null): void
    {
        if (PreventiveProduct::query()->where('name', trim($name))->when($except !== null, fn ($query) => $query->whereKeyNot($except))->exists()) {
            throw new ApiProblem(422, 'Ya existe un producto con ese nombre.', 'duplicate_product');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(PreventiveProduct $product): array
    {
        return [
            'id' => $product->id, 'name' => $product->name, 'kind' => $product->kind, 'kind_label' => PreventiveKind::LABELS[$product->kind] ?? $product->kind,
            'species' => $product->species, 'manufacturer' => $product->manufacturer, 'route' => $product->route, 'is_active' => $product->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function protocol(PreventiveProtocol $protocol): array
    {
        return [
            'id' => $protocol->id, 'product_id' => $protocol->product_id, 'name' => $protocol->name, 'species' => $protocol->species,
            'min_age_weeks' => $protocol->min_age_weeks, 'series_doses' => $protocol->series_doses, 'dose_interval_days' => $protocol->dose_interval_days,
            'booster_interval_days' => $protocol->booster_interval_days, 'condition_note' => $protocol->condition_note, 'is_active' => $protocol->is_active,
        ];
    }
}
