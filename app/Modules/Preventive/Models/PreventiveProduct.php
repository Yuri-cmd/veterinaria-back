<?php

namespace App\Modules\Preventive\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string $kind
 * @property list<string> $species
 * @property string|null $manufacturer
 * @property string|null $route
 * @property bool $is_active
 */
#[Fillable(['name', 'kind', 'species', 'manufacturer', 'route', 'is_active'])]
class PreventiveProduct extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['species' => 'array', 'is_active' => 'boolean'];
    }
}
