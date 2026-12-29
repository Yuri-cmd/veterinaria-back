<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use App\Modules\Pharmacy\Domain\TreatmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $patient_id
 * @property string|null $encounter_id
 * @property string|null $prescription_id
 * @property string $title
 * @property string|null $instructions
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property CarbonImmutable|null $next_control_on
 * @property TreatmentStatus $status
 * @property string|null $status_reason
 * @property int $lock_version
 */
#[Fillable(['patient_id', 'encounter_id', 'prescription_id', 'title', 'instructions', 'starts_on', 'ends_on', 'next_control_on', 'status', 'status_reason', 'created_by'])]
class TreatmentPlan extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['title', 'instructions', 'status_reason'];

    protected function casts(): array
    {
        return ['status' => TreatmentStatus::class, 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'next_control_on' => 'immutable_date'];
    }

    /**
     * @return HasMany<TreatmentPlanEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(TreatmentPlanEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
