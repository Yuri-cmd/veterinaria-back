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
 * @property string $kind
 * @property string|null $status
 * @property string|null $adherence
 * @property string|null $note
 * @property CarbonImmutable $created_at
 */
#[Fillable(['treatment_plan_id', 'kind', 'status', 'adherence', 'note', 'created_by'])]
class TreatmentPlanEvent extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['note'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
