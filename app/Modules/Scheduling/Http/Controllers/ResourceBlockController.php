<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Scheduling\Application\Actions\SaveResourceBlock;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Http\Requests\RemoveResourceBlockRequest;
use App\Modules\Scheduling\Http\Requests\SaveResourceBlockRequest;
use App\Modules\Scheduling\Models\ResourceBlock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Bloqueos de recursos de la sede activa. Todos los que agendan los ven; solo quien administra los crea o quita. */
class ResourceBlockController extends Controller
{
    public function __construct(private readonly ClinicTime $clock) {}

    /** Por defecto, los vigentes y los que vienen: lo que ya terminó no sirve para decidir. Con `history=1`, también los quitados. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['resource_id' => ['nullable', 'string', 'size:26'], 'history' => ['nullable', 'boolean']]);
        $items = ResourceBlock::query()->with('resource:id,name')
            ->when($request->query('resource_id'), fn ($query, $id) => $query->where('resource_id', $id))
            ->when(! $request->boolean('history'), fn ($query) => $query->where('status', ResourceBlock::ACTIVE)->where('ends_at', '>', CarbonImmutable::now()))
            ->orderBy('starts_at')->limit(200)->get();

        return response()->json(['data' => $items->map(fn (ResourceBlock $block): array => $this->shape($block))->all()]);
    }

    public function store(SaveResourceBlockRequest $request, SaveResourceBlock $save): JsonResponse
    {
        return response()->json(['data' => $this->shape($save->create($request->validated())->load('resource:id,name'))], 201);
    }

    public function remove(RemoveResourceBlockRequest $request, string $block, SaveResourceBlock $save): JsonResponse
    {
        $model = ResourceBlock::query()->whereKey($block)->firstOrFail();

        return response()->json(['data' => $this->shape($save->remove($model, $request->integer('lock_version'))->load('resource:id,name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(ResourceBlock $block): array
    {
        $start = $this->clock->local($block->starts_at);
        $end = $this->clock->local($block->ends_at);

        return [
            'id' => $block->id,
            'resource' => ['id' => $block->resource_id, 'name' => $block->resource->name ?? null],
            'starts_on' => $start->toDateString(),
            'starts_time' => $start->format('H:i'),
            'ends_on' => $end->toDateString(),
            'ends_time' => $end->format('H:i'),
            'reason' => $block->reason,
            'status' => $block->status,
            'is_current' => $block->status === ResourceBlock::ACTIVE && $block->starts_at <= CarbonImmutable::now() && $block->ends_at > CarbonImmutable::now(),
            'lock_version' => $block->lock_version,
        ];
    }
}
