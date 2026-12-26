<?php

namespace App\Modules\Admission\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Admission\Application\Events\AdmissionQueueChanged;
use App\Modules\Admission\Domain\AdmissionPriority;
use App\Modules\Admission\Domain\AdmissionStatus;
use App\Modules\Admission\Domain\Destination;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Llegada física del paciente. Una cita puede originarla; sin cita también se admite.
 *
 * @property string $id
 * @property string $branch_id
 * @property string $code
 * @property string $patient_id
 * @property string $client_id
 * @property string|null $appointment_id
 * @property string|null $service_id
 * @property string|null $staff_id
 * @property AdmissionStatus $status
 * @property AdmissionPriority $priority
 * @property string|null $visit_reason
 * @property Destination|null $destination
 * @property string|null $destination_note
 * @property string|null $destination_by
 * @property CarbonImmutable|null $destination_at
 * @property string|null $status_reason
 * @property CarbonImmutable $arrived_at
 * @property CarbonImmutable|null $care_started_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $received_by
 * @property int $lock_version
 */
#[Fillable(['code', 'patient_id', 'client_id', 'appointment_id', 'service_id', 'staff_id', 'status', 'priority', 'visit_reason', 'destination', 'destination_note', 'destination_by', 'destination_at', 'status_reason', 'arrived_at', 'care_started_at', 'ended_at', 'received_by'])]
class Admission extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasLockVersion, HasUlids;

    /** Ya hay un aviso programado para esta instancia: varios guardados en una transacción emiten uno solo. */
    private bool $queueNoticePending = false;

    /** Cada cambio de la admisión avisa a las pantallas abiertas de la sede para que refresquen la cola. */
    protected static function booted(): void
    {
        static::saved(function (self $admission): void {
            if ($admission->queueNoticePending) {
                return;
            }
            $admission->queueNoticePending = true;
            AdmissionQueueChanged::notify($admission->organization_id, $admission->branch_id, $admission->id, function () use ($admission): void {
                $admission->queueNoticePending = false;
            });
        });
    }

    /** @var list<string> */
    protected array $auditExclude = ['lock_version', 'visit_reason', 'destination_note'];

    protected function casts(): array
    {
        return [
            'status' => AdmissionStatus::class,
            'priority' => AdmissionPriority::class,
            'destination' => Destination::class,
            'arrived_at' => 'immutable_datetime',
            'care_started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'destination_at' => 'immutable_datetime',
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
}
