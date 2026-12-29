<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $medication_id
 * @property string $species
 * @property string $unit
 * @property string $max_per_dose
 * @property string|null $max_per_day
 */
#[Fillable(['medication_id', 'species', 'unit', 'max_per_dose', 'max_per_day'])]
class MedicationDoseLimit extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;
}
