<?php

namespace App\Modules\Patients\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Paciente (§5): el animal. Siempre tiene especie y al menos un titular (`PatientOwner`). Un fallecimiento no borra el
 * expediente: cambia el estado y bloquea citas, recetas y recordatorios (R1).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $code
 * @property string $name
 * @property string $species
 * @property string|null $breed
 * @property string|null $sex
 * @property string|null $reproductive_status
 * @property CarbonImmutable|null $birth_date
 * @property string $birth_precision
 * @property bool $birth_estimated
 * @property string|null $color
 * @property string|null $microchip
 * @property string|null $tattoo
 * @property string|null $notes
 * @property string $status
 * @property CarbonImmutable|null $deceased_at
 * @property string|null $death_type
 * @property string|null $death_cause
 * @property string|null $death_place
 * @property string|null $death_registered_by
 * @property string|null $merged_into_id
 * @property bool $is_provisional
 * @property int $lock_version
 */
#[Fillable([
    'code', 'name', 'species', 'breed', 'sex', 'reproductive_status', 'birth_date', 'birth_precision', 'birth_estimated',
    'color', 'microchip', 'tattoo', 'notes', 'status', 'deceased_at', 'death_type', 'death_cause', 'death_place', 'death_registered_by',
])]
class Patient extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /** Fusionado con otro registro (R9): se conserva, pero ya no se usa. */
    public const STATUS_MERGED = 'merged';

    public const STATUS_DECEASED = 'deceased';

    /** @var list<string> */
    protected array $auditExclude = ['lock_version'];

    /** Un paciente fallecido no recibe citas, recetas ni recordatorios. */
    public function isDeceased(): bool
    {
        return $this->status === self::STATUS_DECEASED;
    }

    /**
     * @return HasMany<PatientOwner, $this>
     */
    public function owners(): HasMany
    {
        return $this->hasMany(PatientOwner::class)->orderByDesc('is_primary')->orderBy('created_at');
    }

    /**
     * @return HasMany<PatientWeight, $this>
     */
    public function weights(): HasMany
    {
        return $this->hasMany(PatientWeight::class)->orderByDesc('measured_at');
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'birth_estimated' => 'boolean',
            'is_provisional' => 'boolean',
            'deceased_at' => 'immutable_datetime',
        ];
    }
}
