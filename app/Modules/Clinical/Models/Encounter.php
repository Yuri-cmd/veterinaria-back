<?php

namespace App\Modules\Clinical\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Admission\Models\Admission;
use App\Modules\Clients\Models\Client;
use App\Modules\Clinical\Domain\EncounterKind;
use App\Modules\Clinical\Domain\EncounterStatus;
use App\Modules\Patients\Models\Patient;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Consulta clínica. Mientras está «en curso» se edita (con bloqueo optimista); cerrada, solo admite adendas.
 *
 * @property string $id
 * @property string $branch_id
 * @property string $code
 * @property string $patient_id
 * @property string|null $client_id
 * @property string|null $admission_id
 * @property string|null $appointment_id
 * @property string $staff_id
 * @property EncounterKind $kind
 * @property EncounterStatus $status
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $recorded_at
 * @property bool $is_late
 * @property string|null $late_reason
 * @property string|null $reason
 * @property string|null $reported_by
 * @property string|null $assessment
 * @property string|null $severity
 * @property string|null $prognosis
 * @property string|null $plan
 * @property string|null $restricted_note
 * @property string|null $closing_summary
 * @property string|null $copied_from_id
 * @property list<string>|null $copied_fields
 * @property CarbonImmutable|null $closed_at
 * @property string|null $closed_by
 * @property string|null $created_by
 * @property int $lock_version
 */
#[Fillable([
    'code', 'patient_id', 'client_id', 'admission_id', 'appointment_id', 'staff_id', 'kind', 'status', 'occurred_at', 'recorded_at', 'is_late', 'late_reason',
    'reason', 'reported_by', 'an_onset', 'an_evolution', 'an_symptoms', 'an_diet', 'an_water', 'an_elimination', 'an_behavior', 'an_exposure', 'an_previous_meds',
    'assessment', 'severity', 'prognosis', 'plan', 'restricted_note', 'closing_summary', 'closed_at', 'closed_by', 'created_by', 'copied_from_id', 'copied_fields',
])]
class Encounter extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasLockVersion, HasUlids;

    protected $table = 'clinical_encounters';

    /** @var list<string> */
    public const DETAIL_RELATIONS = ['patient', 'client', 'staff', 'examItems', 'addenda.author', 'admission', 'diagnoses.diagnosis'];

    /** @var list<string> El texto clínico libre no viaja a la bitácora: quién y cuándo sí. */
    protected array $auditExclude = [
        'lock_version', 'reason', 'an_onset', 'an_evolution', 'an_symptoms', 'an_diet', 'an_water', 'an_elimination', 'an_behavior', 'an_exposure',
        'an_previous_meds', 'assessment', 'plan', 'restricted_note', 'closing_summary', 'late_reason',
    ];

    /**
     * @return HasMany<EncounterDiagnosis, $this>
     */
    public function diagnoses(): HasMany
    {
        return $this->hasMany(EncounterDiagnosis::class)->orderBy('created_at');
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
     * @return BelongsTo<Admission, $this>
     */
    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return HasMany<EncounterExamItem, $this>
     */
    public function examItems(): HasMany
    {
        return $this->hasMany(EncounterExamItem::class, 'encounter_id');
    }

    /**
     * @return HasMany<EncounterAddendum, $this>
     */
    public function addenda(): HasMany
    {
        return $this->hasMany(EncounterAddendum::class, 'encounter_id')->orderBy('created_at');
    }

    public function isClosed(): bool
    {
        return $this->status === EncounterStatus::Closed;
    }

    protected function casts(): array
    {
        return [
            'copied_fields' => 'array',
            'kind' => EncounterKind::class,
            'status' => EncounterStatus::class,
            'occurred_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'is_late' => 'boolean',
        ];
    }
}
