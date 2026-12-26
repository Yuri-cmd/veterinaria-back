<?php

namespace App\Modules\Merging\Http\Resources;

use App\Modules\Merging\Models\MergeLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MergeLog
 */
class MergeLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $moved = collect($this->moved_json['moved'])->map(fn (array $entry): array => ['table' => $entry['table'], 'count' => count($entry['ids'])])->groupBy('table')->map(fn ($group): int => $group->sum('count'));

        return [
            'id' => $this->id,
            'entity' => $this->entity,
            'survivor_id' => $this->survivor_id,
            'merged_id' => $this->merged_id,
            'merged_label' => $this->merged_snapshot_json['full_name'] ?? $this->merged_snapshot_json['name'] ?? null,
            'reason' => $this->reason,
            'moved' => $moved,
            'created_at' => $this->created_at->toIso8601String(),
            'undone' => $this->isUndone(),
            'undone_at' => $this->undone_at?->toIso8601String(),
        ];
    }
}
