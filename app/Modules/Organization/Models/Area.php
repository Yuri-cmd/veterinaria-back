<?php

namespace App\Modules\Organization\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Domain\AreaKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Área de una sede.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $branch_id
 * @property string $name
 * @property string $code
 * @property AreaKind $kind
 * @property bool $is_active
 * @property int $lock_version
 */
#[Fillable(['branch_id', 'name', 'code', 'kind', 'is_active'])]
class Area extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    protected $table = 'areas';

    protected function casts(): array
    {
        return [
            'kind' => AreaKind::class,
            'is_active' => 'boolean',
            'lock_version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
