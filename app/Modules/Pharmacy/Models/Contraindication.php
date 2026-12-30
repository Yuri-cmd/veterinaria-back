<?php

namespace App\Modules\Pharmacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Principio activo que no conviene dar a un paciente con cierta condición crónica (R4). Lo define la clínica.
 *
 * @property string $id
 * @property string $active_ingredient
 * @property string $active_ingredient_key
 * @property string $condition
 * @property list<string>|null $aliases
 * @property string|null $note
 */
#[Fillable(['active_ingredient', 'active_ingredient_key', 'condition', 'aliases', 'note', 'created_by'])]
class Contraindication extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected $table = 'medication_contraindications';

    protected function casts(): array
    {
        return ['aliases' => 'array'];
    }
}
