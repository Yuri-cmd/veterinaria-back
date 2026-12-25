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
 * Antecedente del paciente con su fuente y, si un profesional lo verificó, quién y cuándo.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $kind
 * @property string $title
 * @property string|null $detail
 * @property CarbonImmutable|null $occurred_on
 * @property string $source
 * @property string $status
 * @property string|null $status_reason
 * @property CarbonImmutable|null $confirmed_at
 * @property string|null $confirmed_by
 * @property string|null $created_by
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 */
#[Fillable(['patient_id', 'kind', 'title', 'detail', 'occurred_on', 'source', 'status', 'status_reason', 'confirmed_at', 'confirmed_by', 'created_by'])]
class PatientHistoryItem extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> El texto libre clínico no viaja a la bitácora. */
    protected array $auditExclude = ['lock_version', 'detail'];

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
        return ['occurred_on' => 'immutable_date', 'confirmed_at' => 'immutable_datetime'];
    }
}
