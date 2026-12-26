<?php

namespace App\Modules\Admission\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Hoja de triaje: lo observado, quién lo evaluó y cuándo. No diagnostica.
 *
 * @property string $id
 * @property string $admission_id
 * @property string|null $consciousness
 * @property string|null $hydration
 * @property string|null $mucous
 * @property string|null $capillary_refill
 * @property int|null $pain
 * @property string|null $mobility
 * @property string|null $breathing
 * @property list<string>|null $flags
 * @property string|null $observation
 * @property string|null $assessed_by
 * @property CarbonImmutable $assessed_at
 */
#[Fillable(['admission_id', 'consciousness', 'hydration', 'mucous', 'capillary_refill', 'pain', 'mobility', 'breathing', 'flags', 'observation', 'assessed_by', 'assessed_at'])]
class TriageAssessment extends Model
{
    use BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['flags' => 'array', 'assessed_at' => 'immutable_datetime'];
    }
}
