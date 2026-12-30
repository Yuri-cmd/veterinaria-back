<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Campos adicionales que la clínica pide en la consulta. Sin especies o tipos, aplica a todos.
 *
 * @property string $id
 * @property string $name
 * @property list<string>|null $species
 * @property list<string>|null $kinds
 * @property string|null $specialty_code
 * @property list<array{key: string, label: string, type: string, unit: string|null, options: list<string>, required: bool}> $fields
 * @property bool $is_active
 */
#[Fillable(['name', 'species', 'kinds', 'specialty_code', 'fields', 'is_active', 'created_by'])]
class ClinicalForm extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['species' => 'array', 'kinds' => 'array', 'fields' => 'array', 'is_active' => 'boolean'];
    }
}
