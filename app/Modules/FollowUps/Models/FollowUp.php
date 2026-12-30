<?php

namespace App\Modules\FollowUps\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use App\Modules\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $branch_id
 * @property string $patient_id
 * @property string $type
 * @property string $reason
 * @property string $priority
 * @property CarbonImmutable $due_on
 * @property string|null $assignee_user_id
 * @property string|null $assignee_role
 * @property string $status
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string|null $result
 */
#[Fillable(['branch_id', 'patient_id', 'type', 'reason', 'priority', 'due_on', 'assignee_user_id', 'assignee_role', 'status', 'source_type', 'source_id', 'result', 'closed_at', 'closed_by', 'created_by'])]
class FollowUp extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['reason'];

    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'closed_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    /**
     * @return HasMany<FollowUpEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(FollowUpEvent::class)->orderBy('created_at')->orderBy('id');
    }
}
