<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Patients\Models\Patient;
use App\Modules\Pharmacy\Domain\PrescriptionStatus;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Receta. El número legal se asigna al emitir y se conserva al anularla; modificar una emitida crea una versión nueva
 * con el mismo número (R8). Lo emitido no se edita.
 *
 * @property string $id
 * @property string $branch_id
 * @property string|null $code
 * @property int $version
 * @property string|null $replaces_id
 * @property string $patient_id
 * @property string|null $encounter_id
 * @property string $staff_id
 * @property PrescriptionStatus $status
 * @property string|null $weight_kg
 * @property CarbonImmutable|null $weight_measured_at
 * @property string|null $weight_source
 * @property string|null $instructions
 * @property CarbonImmutable|null $issued_at
 * @property string|null $issued_by
 * @property CarbonImmutable|null $voided_at
 * @property string|null $voided_by
 * @property string|null $void_reason
 * @property string|null $created_by
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'code', 'version', 'replaces_id', 'patient_id', 'encounter_id', 'staff_id', 'status', 'weight_kg', 'weight_measured_at', 'weight_source',
    'instructions', 'issued_at', 'issued_by', 'voided_at', 'voided_by', 'void_reason', 'created_by',
])]
class Prescription extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> El texto clínico libre no viaja a la bitácora. */
    protected array $auditExclude = ['instructions', 'void_reason'];

    protected function casts(): array
    {
        return [
            'status' => PrescriptionStatus::class,
            'weight_measured_at' => 'immutable_datetime',
            'issued_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<PrescriptionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<AllergyOverride, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(AllergyOverride::class);
    }

    /**
     * @return HasMany<ContraindicationOverride, $this>
     */
    public function contraindicationOverrides(): HasMany
    {
        return $this->hasMany(ContraindicationOverride::class);
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function prescriber(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }
}
