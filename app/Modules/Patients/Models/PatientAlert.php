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
 * Alerta manual del paciente (riesgo de manejo o restricción). No es información clínica: la ve todo quien ve al paciente.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $kind
 * @property string $severity
 * @property string $title
 * @property string|null $detail
 * @property string $status
 * @property string|null $status_reason
 * @property string|null $created_by
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 */
#[Fillable(['patient_id', 'kind', 'severity', 'title', 'detail', 'status', 'status_reason', 'created_by'])]
class PatientAlert extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['lock_version'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
