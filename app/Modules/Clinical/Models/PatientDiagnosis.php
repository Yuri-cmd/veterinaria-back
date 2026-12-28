<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Problema del paciente: un diagnóstico confirmado, activo hasta que se resuelve.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $diagnosis_id
 * @property string $status
 * @property CarbonImmutable $onset_date
 * @property CarbonImmutable|null $resolved_on
 * @property string|null $source_encounter_id
 */
#[Fillable(['patient_id', 'diagnosis_id', 'status', 'onset_date', 'resolved_on', 'source_encounter_id', 'created_by'])]
class PatientDiagnosis extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    public const ACTIVE = 'active';

    public const RESOLVED = 'resolved';

    protected function casts(): array
    {
        return ['onset_date' => 'immutable_date', 'resolved_on' => 'immutable_date'];
    }

    /**
     * @return BelongsTo<Diagnosis, $this>
     */
    public function diagnosis(): BelongsTo
    {
        return $this->belongsTo(Diagnosis::class);
    }
}
