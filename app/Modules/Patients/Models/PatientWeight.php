<?php

namespace App\Modules\Patients\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Pesaje fechado. Solo se agregan: un error se corrige con un pesaje nuevo, para no perder el histórico.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $weight_kg
 * @property CarbonImmutable $measured_at
 * @property string|null $recorded_by
 * @property string|null $note
 */
#[Fillable(['patient_id', 'weight_kg', 'measured_at', 'recorded_by', 'note'])]
class PatientWeight extends Model
{
    use BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['measured_at' => 'immutable_datetime'];
    }
}
