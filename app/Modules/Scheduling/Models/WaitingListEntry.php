<?php

namespace App\Modules\Scheduling\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;
use App\Modules\Scheduling\Domain\WaitingListStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud en lista de espera: el paciente quiere atenderse en un rango de fechas y todavía no hay horario.
 *
 * @property string $id
 * @property string $branch_id
 * @property string $patient_id
 * @property string $client_id
 * @property string $service_id
 * @property string|null $staff_id
 * @property string $preferred_from
 * @property string|null $preferred_to
 * @property string $time_of_day
 * @property string $priority
 * @property string|null $notes
 * @property WaitingListStatus $status
 * @property string|null $status_reason
 * @property string|null $appointment_id
 * @property int $lock_version
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['patient_id', 'client_id', 'service_id', 'staff_id', 'preferred_from', 'preferred_to', 'time_of_day', 'priority', 'notes', 'status', 'status_reason', 'appointment_id', 'created_by'])]
class WaitingListEntry extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['lock_version', 'notes'];

    protected function casts(): array
    {
        return [
            'status' => WaitingListStatus::class,
            'lock_version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<AppointmentService, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(AppointmentService::class, 'service_id');
    }
}
