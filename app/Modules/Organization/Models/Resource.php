<?php

namespace App\Modules\Organization\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Domain\ResourceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Recurso reservable de una sede (la agenda, H02, reserva contra estos).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $branch_id
 * @property string|null $area_id
 * @property string $name
 * @property string $code
 * @property ResourceType $type
 * @property int $capacity
 * @property bool $is_exclusive
 * @property bool $is_active
 * @property int $lock_version
 */
#[Fillable(['branch_id', 'area_id', 'name', 'code', 'type', 'capacity', 'is_exclusive', 'is_active'])]
class Resource extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    protected $table = 'resources';

    protected function casts(): array
    {
        return [
            'type' => ResourceType::class,
            'capacity' => 'integer',
            'is_exclusive' => 'boolean',
            'is_active' => 'boolean',
            'lock_version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
