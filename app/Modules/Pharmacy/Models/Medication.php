<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Medicamento del catálogo de la clínica. `active_ingredient_key` es el principio activo normalizado: con él se
 * cruza la receta contra las alergias del paciente (R4).
 *
 * @property string $id
 * @property string $name
 * @property string $active_ingredient
 * @property string $active_ingredient_key
 * @property string $form
 * @property string|null $concentration
 * @property string|null $presentation
 * @property bool $is_controlled
 * @property bool $is_active
 */
#[Fillable(['name', 'active_ingredient', 'active_ingredient_key', 'form', 'concentration', 'presentation', 'is_controlled', 'is_active'])]
class Medication extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected $table = 'medications';

    protected function casts(): array
    {
        return ['is_controlled' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<MedicationDoseLimit, $this>
     */
    public function doseLimits(): HasMany
    {
        return $this->hasMany(MedicationDoseLimit::class)->orderBy('species');
    }
}
