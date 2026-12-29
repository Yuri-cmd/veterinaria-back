<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Pharmacy\Domain\AdministrationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Toma efectivamente dada (o no dada) a un paciente, con su hora real y quién la registró. Solo se agregan; un error se
 * anula con motivo y conserva el registro original.
 *
 * @property string $id
 * @property string $prescription_id
 * @property string $prescription_item_id
 * @property string $patient_id
 * @property string|null $encounter_id
 * @property AdministrationStatus $status
 * @property CarbonImmutable $administered_at
 * @property string|null $dose_amount
 * @property string|null $dose_unit
 * @property string|null $route
 * @property string|null $reason
 * @property string|null $note
 * @property string|null $administered_by
 * @property CarbonImmutable|null $voided_at
 * @property string|null $voided_by
 * @property string|null $void_reason
 */
#[Fillable([
    'prescription_id', 'prescription_item_id', 'patient_id', 'encounter_id', 'status', 'administered_at', 'dose_amount', 'dose_unit', 'route',
    'reason', 'note', 'administered_by', 'voided_at', 'voided_by', 'void_reason',
])]
class MedicationAdministration extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasUlids;

    /** @var list<string> El texto libre clínico no viaja a la bitácora. */
    protected array $auditExclude = ['reason', 'note', 'void_reason'];

    protected function casts(): array
    {
        return ['status' => AdministrationStatus::class, 'administered_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime'];
    }
}
