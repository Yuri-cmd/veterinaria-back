<?php

namespace App\Modules\Preventive\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $patient_id
 * @property string $application_id
 * @property string $severity
 * @property string $description
 * @property string|null $management
 * @property CarbonImmutable $occurred_on
 */
#[Fillable(['patient_id', 'application_id', 'severity', 'description', 'management', 'occurred_on', 'recorded_by'])]
class PreventiveReaction extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['description', 'management'];

    protected function casts(): array
    {
        return ['occurred_on' => 'immutable_date'];
    }

    /**
     * @return BelongsTo<PreventiveApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(PreventiveApplication::class, 'application_id');
    }
}
