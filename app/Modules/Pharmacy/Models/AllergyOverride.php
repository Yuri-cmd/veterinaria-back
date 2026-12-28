<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Quien prescribe pese a una alergia deja su motivo y queda registrado aparte, para poder revisarlo (C14).
 *
 * @property string $id
 * @property string $prescription_id
 * @property string $patient_id
 * @property string $allergy_id
 * @property string $medication_id
 * @property string $reason
 * @property string|null $overridden_by
 */
#[Fillable(['prescription_id', 'patient_id', 'allergy_id', 'medication_id', 'reason', 'overridden_by'])]
class AllergyOverride extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['reason'];
}
