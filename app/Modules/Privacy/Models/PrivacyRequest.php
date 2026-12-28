<?php

namespace App\Modules\Privacy\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use App\Modules\Clients\Models\Client;
use App\Modules\Privacy\Domain\PrivacyRequestStatus;
use App\Modules\Privacy\Domain\PrivacyRequestType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud de un cliente sobre sus datos personales (derechos ARCO). El plazo se calcula al registrarla.
 *
 * @property string $id
 * @property string $client_id
 * @property string $code
 * @property PrivacyRequestType $type
 * @property string $channel
 * @property CarbonImmutable $received_on
 * @property CarbonImmutable $due_on
 * @property string|null $requester_name
 * @property string $detail
 * @property string $identity_check
 * @property PrivacyRequestStatus $status
 * @property string|null $resolution
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $resolved_by
 * @property int $lock_version
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['client_id', 'code', 'type', 'channel', 'received_on', 'due_on', 'requester_name', 'detail', 'identity_check', 'status', 'resolution', 'resolved_at', 'resolved_by', 'created_by'])]
class PrivacyRequest extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    /**
     * El texto libre describe datos de la persona: no se copia a la bitácora.
     *
     * @var list<string>
     */
    protected array $auditExclude = ['lock_version', 'detail', 'resolution', 'requester_name'];

    protected function casts(): array
    {
        return [
            'type' => PrivacyRequestType::class,
            'status' => PrivacyRequestStatus::class,
            'received_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'resolved_at' => 'immutable_datetime',
            'lock_version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
