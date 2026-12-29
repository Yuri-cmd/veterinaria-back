<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Entrega de un medicamento recetado. No es una administración: que se haya entregado no significa que se haya dado.
 *
 * @property string $id
 * @property string $prescription_id
 * @property string $prescription_item_id
 * @property string $patient_id
 * @property string $quantity
 * @property string $quantity_unit
 * @property string|null $note
 * @property CarbonImmutable $dispensed_at
 * @property string|null $dispensed_by
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property string|null $voided_by
 */
#[Fillable(['prescription_id', 'prescription_item_id', 'patient_id', 'quantity', 'quantity_unit', 'note', 'dispensed_at', 'dispensed_by', 'voided_at', 'voided_by', 'void_reason'])]
class MedicationDispensation extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['note', 'void_reason'];

    protected function casts(): array
    {
        return ['dispensed_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime'];
    }
}
