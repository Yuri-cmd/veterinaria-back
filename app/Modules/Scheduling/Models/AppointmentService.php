<?php

namespace App\Modules\Scheduling\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Domain\ResourceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Servicio agendable: duración, tiempo de preparación y tipo de recurso que necesita.
 *
 * @property string $id
 * @property string $name
 * @property int $duration_minutes
 * @property int $buffer_minutes
 * @property ResourceType|null $resource_type
 * @property bool $is_active
 * @property int $lock_version
 */
#[Fillable(['name', 'duration_minutes', 'buffer_minutes', 'resource_type', 'is_active'])]
class AppointmentService extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['lock_version'];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'buffer_minutes' => 'integer',
            'resource_type' => ResourceType::class,
            'is_active' => 'boolean',
            'lock_version' => 'integer',
        ];
    }
}
