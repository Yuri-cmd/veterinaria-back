<?php

namespace App\Modules\Merging\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Qué se movió al fusionar dos registros, para poder deshacerlo sin perder nada.
 *
 * @property string $id
 * @property string $entity client|patient
 * @property string $survivor_id
 * @property string $merged_id
 * @property string $reason
 * @property array{moved: list<array{table: string, column: string, ids: list<string>}>, adjusted: list<array{table: string, id: string, before: array<string, mixed>}>} $moved_json
 * @property list<array{table: string, rows: list<array<string, mixed>>}>|null $removed_json
 * @property array<string, mixed> $merged_snapshot_json
 * @property string|null $performed_by
 * @property CarbonImmutable|null $undone_at
 * @property string|null $undone_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['entity', 'survivor_id', 'merged_id', 'reason', 'moved_json', 'removed_json', 'merged_snapshot_json', 'performed_by', 'undone_at', 'undone_by'])]
class MergeLog extends Model
{
    use BelongsToOrganization, HasUlids;

    public const CLIENT = 'client';

    public const PATIENT = 'patient';

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'moved_json' => 'array',
            'removed_json' => 'array',
            'merged_snapshot_json' => 'array',
            'undone_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
