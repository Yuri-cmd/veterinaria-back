<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $patient_id
 * @property string $medication_id
 * @property string|null $prescription_id
 * @property string $severity
 * @property string $description
 * @property CarbonImmutable $occurred_on
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 */
#[Fillable(['patient_id', 'medication_id', 'prescription_id', 'severity', 'description', 'occurred_on', 'recorded_by', 'voided_at', 'voided_by', 'void_reason'])]
class AdverseReaction extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['description', 'void_reason'];

    protected function casts(): array
    {
        return ['occurred_on' => 'immutable_date', 'voided_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Medication, $this>
     */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
