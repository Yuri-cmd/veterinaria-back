<?php

namespace App\Modules\Documents\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $document_id
 * @property string $client_id
 * @property string $signer_name
 * @property string $signer_document
 * @property string $relationship
 * @property string $image
 * @property string $content_hash
 * @property CarbonImmutable $signed_at
 */
#[Fillable(['document_id', 'client_id', 'signer_name', 'signer_document', 'relationship', 'image', 'content_hash', 'ip', 'user_agent', 'signed_at', 'captured_by'])]
class DocumentSignature extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['image', 'signer_name', 'signer_document', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['signed_at' => 'immutable_datetime'];
    }
}
