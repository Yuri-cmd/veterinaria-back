<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de una receta con posología estructurada: cantidad y unidad del catálogo, nunca texto libre.
 *
 * @property string $id
 * @property string $prescription_id
 * @property string $medication_id
 * @property string $dose_amount
 * @property string $dose_unit
 * @property string $route
 * @property int|null $frequency_hours
 * @property int|null $duration_days
 * @property string|null $quantity
 * @property string|null $quantity_unit
 * @property string|null $instructions
 * @property string|null $concentration
 * @property array<string, mixed>|null $calculation
 */
#[Fillable(['prescription_id', 'medication_id', 'concentration', 'dose_amount', 'dose_unit', 'route', 'frequency_hours', 'duration_days', 'quantity', 'quantity_unit', 'instructions', 'calculation'])]
class PrescriptionItem extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['instructions'];

    protected function casts(): array
    {
        return ['calculation' => 'array'];
    }

    /**
     * @return BelongsTo<Medication, $this>
     */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class);
    }
}
