<?php

namespace Tests\Support;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Records\HasAddenda;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de ejemplo, solo para pruebas.
 *
 * @property string $id
 * @property string $title
 * @property string|null $notes
 * @property TestDocumentStatus $status
 */
#[Fillable(['title', 'notes', 'status'])]
class TestDocument extends Model
{
    use Auditable, BelongsToOrganization, HasAddenda, HasLockVersion, HasUlids;

    protected function casts(): array
    {
        return ['status' => TestDocumentStatus::class];
    }
}
