<?php

namespace App\Core\Messaging\Models;

use App\Core\Messaging\Channel;
use App\Core\Messaging\MessageStatus;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Mensaje de la bandeja de salida.
 *
 * @property string $id
 * @property string|null $branch_id
 * @property Channel $channel
 * @property string $template
 * @property string $idempotency_key
 * @property string|null $client_id
 * @property string|null $patient_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $to_address
 * @property string|null $to_name
 * @property string|null $subject_line
 * @property string|null $body
 * @property MessageStatus $status
 * @property int $attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $sent_at
 * @property string|null $last_error
 * @property string|null $suppression_reason
 * @property bool $is_manual
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['branch_id', 'channel', 'template', 'idempotency_key', 'client_id', 'patient_id', 'subject_type', 'subject_id', 'to_address', 'to_name', 'subject_line', 'body', 'status', 'attempts', 'next_attempt_at', 'sent_at', 'last_error', 'suppression_reason', 'is_manual', 'created_by'])]
class OutboundMessage extends Model
{
    use BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'status' => MessageStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'is_manual' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
