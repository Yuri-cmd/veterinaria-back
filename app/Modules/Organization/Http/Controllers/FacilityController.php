<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Domain\AreaKind;
use App\Modules\Organization\Domain\ResourceType;
use App\Modules\Organization\Http\Controllers\Concerns\FindsBranch;
use App\Modules\Organization\Http\Requests\SaveAreaRequest;
use App\Modules\Organization\Http\Requests\SaveResourceRequest;
use App\Modules\Organization\Http\Resources\AreaResource;
use App\Modules\Organization\Http\Resources\ResourceResource;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Resource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/** Áreas y recursos de una sede. */
class FacilityController extends Controller
{
    use FindsBranch;

    /** Tipos disponibles, con su nombre en español, para los formularios. */
    public function types(): JsonResponse
    {
        return response()->json(['data' => [
            'area_kinds' => array_map(fn (AreaKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], AreaKind::cases()),
            'resource_types' => array_map(fn (ResourceType $type): array => ['value' => $type->value, 'label' => $type->label()], ResourceType::cases()),
        ]]);
    }

    public function areas(Request $request, string $branch): AnonymousResourceCollection
    {
        $branch = $this->branch($branch);

        return AreaResource::collection(Area::query()->where('branch_id', $branch->id)
            ->when(! $request->boolean('include_inactive'), fn ($query) => $query->where('is_active', true))
            ->orderBy('name')->get());
    }

    public function storeArea(SaveAreaRequest $request, string $branch): JsonResponse
    {
        $branch = $this->branch($branch);
        $this->assertUniqueCode(Area::class, $branch->id, (string) $request->input('code'));
        $area = Area::query()->create([...$request->safe()->except('lock_version'), 'branch_id' => $branch->id]);

        return (new AreaResource($area->refresh()))->response()->setStatusCode(201);
    }

    public function updateArea(SaveAreaRequest $request, string $area): AreaResource
    {
        $model = Area::query()->whereKey($area)->firstOrFail();
        $this->branch($model->branch_id);
        $changes = $request->safe()->except('lock_version');
        if (isset($changes['code']) && $changes['code'] !== $model->code) {
            $this->assertUniqueCode(Area::class, $model->branch_id, (string) $changes['code']);
        }
        $model->fill($changes);
        $model->saveWithVersion($request->integer('lock_version'), $changes);

        return new AreaResource($model->refresh());
    }

    public function resources(Request $request, string $branch): AnonymousResourceCollection
    {
        $branch = $this->branch($branch);
        $type = $request->query('type');
        $areaId = $request->query('area_id');

        return ResourceResource::collection(Resource::query()->where('branch_id', $branch->id)
            ->when(is_string($type), fn ($query) => $query->where('type', $type))
            ->when(is_string($areaId), fn ($query) => $query->where('area_id', $areaId))
            ->when(! $request->boolean('include_inactive'), fn ($query) => $query->where('is_active', true))
            ->orderBy('name')->get());
    }

    public function storeResource(SaveResourceRequest $request, string $branch): JsonResponse
    {
        $branch = $this->branch($branch);
        $data = $request->safe()->except('lock_version');
        $this->assertUniqueCode(Resource::class, $branch->id, (string) $request->input('code'));
        $this->assertArea($data['area_id'] ?? null, $branch->id);
        $resource = Resource::query()->create([...$data, 'branch_id' => $branch->id]);

        return (new ResourceResource($resource->refresh()))->response()->setStatusCode(201);
    }

    public function updateResource(SaveResourceRequest $request, string $resource): ResourceResource
    {
        $model = Resource::query()->whereKey($resource)->firstOrFail();
        $this->branch($model->branch_id);
        $changes = $request->safe()->except('lock_version');
        if (isset($changes['code']) && $changes['code'] !== $model->code) {
            $this->assertUniqueCode(Resource::class, $model->branch_id, (string) $changes['code']);
        }
        if (array_key_exists('area_id', $changes)) {
            $this->assertArea($changes['area_id'], $model->branch_id);
        }
        $model->fill($changes);
        $model->saveWithVersion($request->integer('lock_version'), $changes);

        return new ResourceResource($model->refresh());
    }

    /**
     * @param  class-string<Area|resource>  $model
     */
    private function assertUniqueCode(string $model, string $branchId, string $code): void
    {
        if ($model::query()->where('branch_id', $branchId)->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => ['Ya existe ese código en esta sede.']]);
        }
    }

    private function assertArea(mixed $areaId, string $branchId): void
    {
        if ($areaId !== null && ! Area::query()->whereKey($areaId)->where('branch_id', $branchId)->exists()) {
            throw ValidationException::withMessages(['area_id' => ['El área no pertenece a esta sede.']]);
        }
    }
}
