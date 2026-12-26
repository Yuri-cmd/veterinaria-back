<?php

namespace App\Modules\Staff\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Guardia: turno de un día concreto en una sede que suma disponibilidad fuera del horario semanal.
 *
 * @property string $id
 * @property string $staff_id
 * @property string $branch_id
 * @property CarbonImmutable $on_date
 * @property string $starts_time
 * @property string $ends_time
 * @property string|null $note
 * @property string $status
 */
#[Fillable(['staff_id', 'branch_id', 'on_date', 'starts_time', 'ends_time', 'note', 'status', 'created_by'])]
class StaffOnCall extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected $table = 'staff_on_call';

    protected function casts(): array
    {
        return ['on_date' => 'immutable_date:Y-m-d'];
    }
}
