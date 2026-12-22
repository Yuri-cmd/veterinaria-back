<?php

namespace App\Modules\Organization\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Día no laborable propio de la clínica o de una sede (aniversario, feriado regional, cierre por inventario).
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $branch_id
 * @property CarbonImmutable $date
 * @property string $name
 */
#[Fillable(['branch_id', 'date', 'name'])]
class Holiday extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
