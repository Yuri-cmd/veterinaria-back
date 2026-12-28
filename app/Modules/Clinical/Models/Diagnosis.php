<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Diagnóstico del catálogo de la clínica. `species` vacío significa «todas las especies».
 *
 * @property string $id
 * @property string $name
 * @property list<string>|null $synonyms
 * @property string $classification
 * @property list<string>|null $species
 * @property bool $is_zoonotic
 * @property string $risk
 * @property bool $is_active
 * @property string|null $replaced_by
 */
#[Fillable(['name', 'synonyms', 'classification', 'species', 'is_zoonotic', 'risk', 'is_active', 'replaced_by'])]
class Diagnosis extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected $table = 'diagnoses';

    protected function casts(): array
    {
        return ['synonyms' => 'array', 'species' => 'array', 'is_zoonotic' => 'boolean', 'is_active' => 'boolean'];
    }

    public function appliesTo(string $species): bool
    {
        return $this->species === null || $this->species === [] || in_array($species, $this->species, true);
    }
}
