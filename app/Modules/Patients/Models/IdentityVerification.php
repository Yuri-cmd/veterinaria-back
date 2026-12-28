<?php

namespace App\Modules\Patients\Models;

use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use App\Modules\Clients\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de que alguien pidió información de un paciente y cómo se comprobó quién era (R14). Solo se agrega: no se edita ni se borra.
 *
 * @property string $id
 * @property string $patient_id
 * @property string|null $client_id
 * @property string $scope
 * @property string $channel
 * @property string $method
 * @property string|null $caller_phone
 * @property bool|null $phone_matches
 * @property string $outcome
 * @property string|null $reason
 * @property string|null $note
 * @property string|null $verified_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['patient_id', 'client_id', 'scope', 'channel', 'method', 'caller_phone', 'phone_matches', 'outcome', 'reason', 'note', 'verified_by'])]
class IdentityVerification extends Model
{
    use BelongsToOrganization, HasUlids;

    public const OUTCOME_VERIFIED = 'verified';

    public const OUTCOME_DENIED = 'denied';

    public const CHANNELS = ['phone', 'whatsapp', 'in_person', 'email'];

    public const METHODS = ['document_and_pet', 'callback', 'in_person_id', 'other'];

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
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    protected function casts(): array
    {
        return ['phone_matches' => 'boolean', 'created_at' => 'immutable_datetime'];
    }
}
