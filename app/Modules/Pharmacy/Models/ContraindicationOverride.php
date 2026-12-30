<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Quien prescribe pese a una contraindicación deja su motivo, con la condición que la disparó.
 *
 * @property string $id
 * @property string $prescription_id
 * @property string $medication_id
 * @property string $contraindication_id
 * @property string $condition
 * @property string $matched
 * @property string $reason
 */
#[Fillable(['prescription_id', 'patient_id', 'medication_id', 'contraindication_id', 'condition', 'matched', 'reason', 'overridden_by'])]
class ContraindicationOverride extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> El motivo y el antecedente del paciente no viajan a la bitácora. */
    protected array $auditExclude = ['reason', 'matched'];
}
