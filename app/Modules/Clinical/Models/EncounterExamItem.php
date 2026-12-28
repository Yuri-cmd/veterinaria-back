<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Un ítem del examen físico. `not_evaluated` es el valor inicial: «normal» solo se registra si alguien lo examinó.
 *
 * @property string $id
 * @property string $encounter_id
 * @property string $section
 * @property string $item
 * @property string $status
 * @property string $source
 * @property string|null $finding
 */
#[Fillable(['encounter_id', 'section', 'item', 'status', 'source', 'finding'])]
class EncounterExamItem extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['finding'];
}
