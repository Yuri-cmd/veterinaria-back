<?php

namespace App\Modules\Documents\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * PDF archivado de un documento, con la huella de sus bytes.
 *
 * @property string $id
 * @property string $document_id
 * @property string $kind
 * @property string $path
 * @property string $sha256
 * @property int $size
 */
#[Fillable(['document_id', 'kind', 'path', 'sha256', 'size'])]
class DocumentFile extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    public const ISSUED = 'issued';

    public const SIGNED = 'signed';
}
