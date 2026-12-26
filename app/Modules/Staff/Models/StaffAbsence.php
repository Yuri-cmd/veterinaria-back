<?php

namespace App\Modules\Staff\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Ausencia (vacaciones, licencia, permiso, capacitación): bloquea la agenda de esa persona. No se borra, se cancela.
 *
 * @property string $id
 * @property string $staff_id
 * @property string $kind
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $starts_time
 * @property string|null $ends_time
 * @property string|null $note
 * @property string $status
 * @property string|null $cancel_reason
 */
#[Fillable(['staff_id', 'kind', 'starts_on', 'ends_on', 'starts_time', 'ends_time', 'note', 'status', 'cancel_reason', 'created_by'])]
class StaffAbsence extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    public const KINDS = ['vacation' => 'Vacaciones', 'leave' => 'Licencia', 'sick' => 'Descanso médico', 'permission' => 'Permiso', 'training' => 'Capacitación', 'other' => 'Otro'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d'];
    }
}
