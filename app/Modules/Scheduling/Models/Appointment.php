<?php

namespace App\Modules\Scheduling\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cita. Fechas en UTC; `blocks_until` incluye el tiempo de preparación del servicio.
 *
 * @property string $id
 * @property string $branch_id
 * @property string $code
 * @property string $patient_id
 * @property string $client_id
 * @property string $service_id
 * @property string|null $staff_id
 * @property string|null $resource_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable $blocks_until
 * @property AppointmentStatus $status
 * @property string|null $status_reason
 * @property string|null $visit_reason
 * @property string|null $notes
 * @property string $priority
 * @property string $channel
 * @property string|null $rescheduled_from_id
 * @property string|null $series_id
 * @property int|null $series_position
 * @property int|null $series_total
 * @property int $lock_version
 */
#[Fillable(['code', 'patient_id', 'client_id', 'service_id', 'staff_id', 'resource_id', 'starts_at', 'ends_at', 'blocks_until', 'status', 'status_reason', 'visit_reason', 'notes', 'priority', 'channel', 'rescheduled_from_id', 'series_id', 'series_position', 'series_total', 'created_by'])]
class Appointment extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasLockVersion, HasUlids;

    /** @var list<string> */
    protected array $auditExclude = ['lock_version', 'notes', 'visit_reason'];

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'blocks_until' => 'immutable_datetime',
            'series_position' => 'integer',
            'series_total' => 'integer',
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
