<?php

namespace App\Core\Tasks;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Alerta para una persona o un rol (R7). Si pide acuse de recibo, sigue en la bandeja hasta que alguien la
 * confirme; queda registrado quién y cuándo.
 *
 * @property string $id
 * @property string|null $branch_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string $type
 * @property string $source
 * @property AlertSeverity $severity
 * @property string $title
 * @property string|null $body
 * @property string|null $recipient_user_id
 * @property string|null $recipient_role
 * @property bool $requires_ack
 * @property CarbonImmutable|null $acknowledged_at
 * @property string|null $acknowledged_by
 * @property CarbonImmutable|null $expires_at
 * @property string|null $dedupe_key
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'branch_id', 'subject_type', 'subject_id', 'type', 'source', 'severity', 'title', 'body', 'recipient_user_id',
    'recipient_role', 'requires_ack', 'acknowledged_at', 'acknowledged_by', 'expires_at', 'dedupe_key',
])]
class Alert extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return [
            'severity' => AlertSeverity::class,
            'requires_ack' => 'boolean',
            'acknowledged_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged_at !== null;
    }
}
