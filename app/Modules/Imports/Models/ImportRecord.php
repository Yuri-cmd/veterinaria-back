<?php

namespace App\Modules\Imports\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $batch_id
 * @property int $row_number
 * @property string $entity_type
 * @property string $entity_id
 * @property CarbonImmutable|null $reverted_at
 */
#[Fillable(['batch_id', 'row_number', 'entity_type', 'entity_id', 'reverted_at'])]
class ImportRecord extends Model
{
    use BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['row_number' => 'integer', 'reverted_at' => 'immutable_datetime'];
    }
}
