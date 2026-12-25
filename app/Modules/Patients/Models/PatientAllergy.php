<?php

namespace App\Modules\Patients\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alergia o contraindicación del paciente. `substance_key` es el nombre normalizado para detectar duplicados y,
 * más adelante, cruzar con el principio activo de las recetas (R4).
 *
 * @property string $id
 * @property string $patient_id
 * @property string $category
 * @property string $substance
 * @property string $substance_key
 * @property string $severity
 * @property string|null $reaction
 * @property string $source
 * @property string $status
 * @property string|null $status_reason
 * @property CarbonImmutable|null $confirmed_at
 * @property string|null $confirmed_by
 * @property string|null $created_by
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 */
#[Fillable(['patient_id', 'category', 'substance', 'substance_key', 'severity', 'reaction', 'source', 'status', 'status_reason', 'confirmed_at', 'confirmed_by', 'created_by'])]
class PatientAllergy extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> El texto libre clínico no viaja a la bitácora. */
    protected array $auditExclude = ['lock_version', 'reaction'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function casts(): array
    {
        return ['confirmed_at' => 'immutable_datetime'];
    }
}
