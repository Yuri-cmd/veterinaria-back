<?php

namespace App\Modules\Admission\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Historial de prioridad de una admisión.
 *
 * @property string $id
 * @property string $admission_id
 * @property string|null $from_priority
 * @property string $to_priority
 * @property string|null $note
 * @property string|null $changed_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['admission_id', 'from_priority', 'to_priority', 'note', 'changed_by'])]
class PriorityChange extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'admission_priority_changes';

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
