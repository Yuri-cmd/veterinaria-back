<?php

namespace App\Modules\Preventive\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $branch_id
 * @property string $patient_id
 * @property string $product_id
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable|null $confirmed_at
 * @property string $status
 * @property string|null $source_application_id
 * @property string|null $closed_by_application_id
 * @property string|null $reason
 */
#[Fillable(['branch_id', 'patient_id', 'product_id', 'due_on', 'confirmed_at', 'status', 'source_application_id', 'closed_by_application_id', 'reason', 'updated_by'])]
class PreventiveSchedule extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['reason'];

    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'confirmed_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<PreventiveProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(PreventiveProduct::class, 'product_id');
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
