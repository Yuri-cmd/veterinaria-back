<?php

namespace App\Modules\Documents\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Documents\Domain\DocumentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Documento de un paciente. Lo emitido no se edita: su texto queda fijado con su huella y se anula o sustituye.
 *
 * @property string $id
 * @property string $branch_id
 * @property string|null $code
 * @property string $template_id
 * @property int $template_version
 * @property string $patient_id
 * @property string $title
 * @property string $body
 * @property DocumentStatus $status
 * @property string|null $content_hash
 * @property string|null $replaces_id
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 */
#[Fillable(['code', 'template_id', 'template_version', 'patient_id', 'title', 'body', 'status', 'content_hash', 'replaces_id', 'issued_at', 'issued_by', 'voided_at', 'voided_by', 'void_reason', 'created_by'])]
class Document extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> El contenido del documento no viaja a la bitácora. */
    protected array $auditExclude = ['body', 'void_reason'];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'template_version' => 'integer',
            'issued_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<DocumentTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template_id');
    }

    /**
     * @return HasOne<DocumentSignature, $this>
     */
    public function signature(): HasOne
    {
        return $this->hasOne(DocumentSignature::class);
    }
}
