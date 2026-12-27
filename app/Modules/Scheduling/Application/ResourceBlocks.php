<?php

namespace App\Modules\Scheduling\Application;

use App\Modules\Scheduling\Models\ResourceBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Qué bloqueos vigentes de un recurso se cruzan con un tramo. */
final class ResourceBlocks
{
    /**
     * @return Collection<int, ResourceBlock>
     */
    public function overlapping(string $resourceId, CarbonImmutable $start, CarbonImmutable $until): Collection
    {
        return ResourceBlock::query()
            ->where('resource_id', $resourceId)->where('status', ResourceBlock::ACTIVE)
            ->where('starts_at', '<', $until)->where('ends_at', '>', $start)
            ->orderBy('starts_at')->get();
    }
}
