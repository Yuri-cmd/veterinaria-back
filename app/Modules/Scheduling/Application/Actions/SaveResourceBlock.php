<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Resource;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Application\Events\ResourceBlocked;
use App\Modules\Scheduling\Models\ResourceBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/** Crea y quita bloqueos de recursos de la sede activa. */
final class SaveResourceBlock
{
    public function __construct(private readonly ClinicTime $clock, private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ResourceBlock
    {
        $branchId = $this->tenant->branchId() ?? throw new ApiProblem(422, 'Elige la sede activa antes de bloquear un recurso.', 'branch_required');
        $resource = Resource::query()->whereKey((string) $data['resource_id'])->where('branch_id', $branchId)->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['resource_id' => ['Elige un recurso activo de esta sede.']]);

        $start = $this->clock->at((string) $data['starts_on'], (string) $data['starts_time']);
        $end = $this->clock->at((string) $data['ends_on'], (string) $data['ends_time']);
        if ($end <= $start) {
            throw ValidationException::withMessages(['ends_time' => ['El fin debe ser después del inicio.']]);
        }
        if ($end < CarbonImmutable::now()) {
            throw ValidationException::withMessages(['ends_on' => ['Ese tramo ya pasó.']]);
        }
        if ($start->addDays(90) < $end) {
            throw ValidationException::withMessages(['ends_on' => ['Un bloqueo puede durar como máximo 90 días.']]);
        }

        $block = DB::transaction(function () use ($data, $resource, $branchId, $start, $end): ResourceBlock {
            $block = new ResourceBlock([
                'resource_id' => $resource->id,
                'starts_at' => $start->utc(),
                'ends_at' => $end->utc(),
                'reason' => trim((string) $data['reason']),
                'status' => ResourceBlock::ACTIVE,
                'created_by' => Auth::id(),
            ]);
            $block->branch_id = $branchId;
            $block->save();

            return $block;
        });

        Event::dispatch(new ResourceBlocked(
            (string) $this->tenant->organizationId(), $block->id, $resource->id,
            $start->utc()->toIso8601String(), $end->utc()->toIso8601String(), (string) $data['starts_on'], (string) $data['ends_on'],
        ));

        return $block->refresh();
    }

    public function remove(ResourceBlock $block, int $lockVersion): ResourceBlock
    {
        if ($block->status !== ResourceBlock::ACTIVE) {
            throw new ApiProblem(409, 'Este bloqueo ya se quitó.', 'invalid_state');
        }
        $block->status = ResourceBlock::CANCELLED;
        $block->cancelled_at = CarbonImmutable::now();
        $block->saveWithVersion($lockVersion);

        return $block->refresh();
    }
}
