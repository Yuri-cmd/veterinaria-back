<?php

namespace App\Modules\Imports\Models;

use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use App\Modules\Imports\Domain\ImportType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string|null $branch_id
 * @property ImportType $type
 * @property string $file_name
 * @property string $status
 * @property int $imported_count
 * @property int $skipped_count
 * @property int $error_count
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['branch_id', 'type', 'file_name', 'status', 'imported_count', 'skipped_count', 'error_count', 'created_by'])]
class ImportBatch extends Model
{
    use BelongsToOrganization, HasUlids;

    public const IMPORTED = 'imported';

    public const PARTIALLY_REVERTED = 'partially_reverted';

    public const REVERTED = 'reverted';

    protected function casts(): array
    {
        return ['type' => ImportType::class, 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return HasMany<ImportRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(ImportRecord::class, 'batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
