<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Catalogs\CatalogDefinition;
use App\Core\Catalogs\CatalogItem;
use App\Core\Catalogs\Catalogs;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Requests\StoreCatalogItemRequest;
use App\Modules\Catalog\Http\Requests\UpdateCatalogItemRequest;
use App\Modules\Catalog\Http\Requests\VersionedCatalogRequest;
use App\Modules\Catalog\Http\Resources\CatalogItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CatalogController extends Controller
{
    public function __construct(private readonly Catalogs $catalogs) {}

    /** Catálogos disponibles. */
    public function catalogs(): JsonResponse
    {
        $data = [];
        foreach (CatalogDefinition::CATALOGS as $key => $definition) {
            $data[] = ['key' => $key, 'label' => $definition['label'], 'parent' => $definition['parent'], 'clinic_editable' => $definition['clinic_editable']];
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Elementos activos de un catálogo. `parent` filtra por el padre (razas de una especie). Quien administra
     * catálogos puede pedir también los inactivos con `include_inactive=1`.
     */
    public function index(Request $request, string $catalog): AnonymousResourceCollection
    {
        $includeInactive = $request->boolean('include_inactive') && (bool) $request->user()?->can('admin.catalogs.manage');
        $parent = $request->query('parent');

        return CatalogItemResource::collection($this->catalogs->items($catalog, is_string($parent) ? $parent : null, $includeInactive));
    }

    public function store(StoreCatalogItemRequest $request, string $catalog): JsonResponse
    {
        /** @var array{code: string, name: string, parent_code?: string|null, sort_order?: int} $data */
        $data = $request->validated();

        return (new CatalogItemResource($this->catalogs->create($catalog, $data)))->response()->setStatusCode(201);
    }

    public function update(UpdateCatalogItemRequest $request, string $catalog, string $code): JsonResponse
    {
        /** @var array{name?: string, sort_order?: int} $changes */
        $changes = $request->safe()->only(['name', 'sort_order']);

        return $this->ok($this->catalogs->update($catalog, $code, $changes, $request->expectedVersion()));
    }

    public function activate(VersionedCatalogRequest $request, string $catalog, string $code): JsonResponse
    {
        return $this->ok($this->catalogs->setActive($catalog, $code, true, $request->expectedVersion()));
    }

    public function deactivate(VersionedCatalogRequest $request, string $catalog, string $code): JsonResponse
    {
        return $this->ok($this->catalogs->setActive($catalog, $code, false, $request->expectedVersion()));
    }

    /** Editar un elemento del sistema crea la fila de la clínica, pero para quien edita sigue siendo una edición. */
    private function ok(CatalogItem $item): JsonResponse
    {
        return (new CatalogItemResource($item))->response()->setStatusCode(200);
    }

    public function destroy(string $catalog, string $code): Response
    {
        CatalogDefinition::get($catalog);
        $this->catalogs->delete($catalog, $code);

        return response()->noContent();
    }
}
