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
 * @property string|null $evidence
 * @property string|null $granted_by
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'patient_id', 'client_id', 'is_primary', 'relationship', 'can_pick_up', 'can_receive_info', 'can_receive_results',
    'can_authorize_procedures', 'evidence', 'granted_by', 'starts_at', 'ends_at',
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

    /**
     * El vínculo vale ese día: ya empezó y todavía no terminó (el último día de vigencia cuenta). Se comparan fechas
     * (`Y-m-d`), no instantes, porque la vigencia es por día de la clínica y no por hora.
     */
    public function isActiveOn(CarbonImmutable $day): bool
    {
        return $this->statusOn($day) === 'active';
    }

    /** `active` vigente, `scheduled` aún no empieza, `ended` ya terminó (por fecha o porque se terminó a mano). */
    public function statusOn(CarbonImmutable $day): string
    {
        $date = $day->toDateString();
        if ($this->ended_at !== null || ($this->ends_at !== null && $this->ends_at->toDateString() < $date)) {
            return 'ended';
        }

        return $this->starts_at !== null && $this->starts_at->toDateString() > $date ? 'scheduled' : 'active';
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
            'ended_at' => 'immutable_datetime',
        ];
    }
}
