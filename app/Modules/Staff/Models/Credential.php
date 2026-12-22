<?php

namespace App\Modules\Staff\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Credencial profesional. Solo cuenta si está verificada (por dirección médica o administración) y no vencida.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $staff_id
 * @property string $type
 * @property string $number
 * @property string $status
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $verified_at
 * @property string|null $verified_by
 * @property string|null $verification_note
 */
#[Fillable(['staff_id', 'type', 'number', 'expires_at'])]
class Credential extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    public const TYPE_CMVP = 'cmvp';

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_date',
            'verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(now()->startOfDay());
    }

    public function isValid(): bool
    {
        return $this->status === self::STATUS_VERIFIED && ! $this->isExpired();
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
