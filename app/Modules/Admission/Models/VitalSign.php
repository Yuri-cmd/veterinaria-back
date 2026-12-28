<?php

namespace App\Modules\Admission\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Toma de signos vitales, en unidades fijas (kg, °C, lpm, rpm, mmHg, %), con su hora y su autor.
 *
 * @property string $id
 * @property string $patient_id
 * @property string|null $admission_id
 * @property string|null $encounter_id
 * @property CarbonImmutable $measured_at
 * @property string|null $weight_kg
 * @property string|null $temperature_c
 * @property int|null $heart_rate
 * @property int|null $respiratory_rate
 * @property int|null $bp_systolic
 * @property int|null $bp_diastolic
 * @property int|null $spo2
 * @property string|null $note
 * @property string|null $measured_by
 */
#[Fillable(['patient_id', 'admission_id', 'encounter_id', 'measured_at', 'weight_kg', 'temperature_c', 'heart_rate', 'respiratory_rate', 'bp_systolic', 'bp_diastolic', 'spo2', 'note', 'measured_by'])]
class VitalSign extends Model
{
    use BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['measured_at' => 'immutable_datetime'];
    }
}
