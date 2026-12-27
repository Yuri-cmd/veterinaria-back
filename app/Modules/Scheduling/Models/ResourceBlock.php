<?php

namespace App\Modules\Scheduling\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Resource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un recurso (consultorio, quirófano, equipo) que no se puede reservar entre dos momentos. No cancela las citas que ya
 * tenía: abre una tarea para reubicarlas. Un bloqueo no se borra: se quita y queda su rastro.
 *
 * @property string $id
 * @property string $branch_id
 * @property string $resource_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $reason
 * @property string $status
 * @property CarbonImmutable|null $cancelled_at
 * @property int $lock_version
 */
#[Fillable(['resource_id', 'starts_at', 'ends_at', 'reason', 'status', 'cancelled_at', 'created_by'])]
class ResourceBlock extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasLockVersion, HasUlids;

    public const ACTIVE = 'active';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'lock_version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<resource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }
}
