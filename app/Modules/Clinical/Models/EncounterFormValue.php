<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Respuesta a un campo adicional, con la etiqueta y la unidad que tenía al escribirla.
 *
 * @property string $id
 * @property string $encounter_id
 * @property string $form_id
 * @property string $field_key
 * @property string $form_name
 * @property string $label
 * @property string $type
 * @property string|null $unit
 * @property string $value
 */
#[Fillable(['encounter_id', 'form_id', 'field_key', 'form_name', 'label', 'type', 'unit', 'value'])]
class EncounterFormValue extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> Lo respondido es dato clínico: no viaja a la bitácora. */
    protected array $auditExclude = ['value'];
}
