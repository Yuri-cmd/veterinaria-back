<?php

namespace App\Modules\Documents\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Texto propio de una sede para una plantilla: qué versión usa esa sede en vez de la general.
 *
 * @property string $id
 * @property string $template_id
 * @property string $branch_id
 * @property int $current_version
 */
#[Fillable(['template_id', 'branch_id', 'current_version'])]
class DocumentTemplateVariant extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['current_version' => 'integer'];
    }
}
