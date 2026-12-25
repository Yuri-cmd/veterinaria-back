<?php

namespace App\Modules\Patients\Models;

use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Clients\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vínculo entre un paciente y un cliente. Recoger, recibir información, recibir resultados y autorizar procedimientos
 * son permisos distintos: tener uno no implica los demás.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $client_id
 * @property bool $is_primary
 * @property string $relationship
 * @property bool $can_pick_up
 * @property bool $can_receive_info
 * @property bool $can_receive_results
 * @property bool $can_authorize_procedures
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 */
#[Fillable([
    'patient_id', 'client_id', 'is_primary', 'relationship', 'can_pick_up', 'can_receive_info', 'can_receive_results',
    'can_authorize_procedures', 'starts_at', 'ends_at',
])]
class PatientOwner extends Model
{
    use BelongsToOrganization, HasUlids;

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'can_pick_up' => 'boolean',
            'can_receive_info' => 'boolean',
            'can_receive_results' => 'boolean',
            'can_authorize_procedures' => 'boolean',
            'starts_at' => 'immutable_date',
            'ends_at' => 'immutable_date',
        ];
    }
}
