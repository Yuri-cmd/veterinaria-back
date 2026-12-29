<?php

namespace App\Modules\Documents\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $template_id
 * @property int $version
 * @property string $body
 */
#[Fillable(['template_id', 'version', 'body', 'created_by'])]
class DocumentTemplateVersion extends Model
{
    use BelongsToOrganization, HasUlids;
}
