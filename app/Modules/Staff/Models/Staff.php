<?php

namespace App\Modules\Staff\Models;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Colaborador de la clínica (§27). La baja no borra nada: deja la ficha "offboarded", suspende el acceso y conserva
 * la autoría de todo lo que registró (C12).
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $user_id
 * @property string $full_name
 * @property string $document_type
 * @property string $document_number
 * @property string|null $job_title
 * @property string $status
 * @property CarbonImmutable|null $hired_at
 * @property CarbonImmutable|null $terminated_at
 * @property string|null $termination_note
 * @property string|null $terminated_by
 * @property int $lock_version
 */
#[Fillable(['user_id', 'full_name', 'document_type', 'document_number', 'job_title', 'hired_at'])]
class Staff extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_OFFBOARDED = 'offboarded';

    protected $table = 'staff';

    protected function casts(): array
    {
        return [
            'hired_at' => 'immutable_date',
            'terminated_at' => 'immutable_datetime',
            'lock_version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Credential, $this>
     */
    public function credentials(): HasMany
    {
        return $this->hasMany(Credential::class);
    }

    /**
     * @return list<string>
     */
    public function specialtyCodes(): array
    {
        return DB::table('staff_specialties')->where('staff_id', $this->id)->orderBy('specialty_code')->pluck('specialty_code')->all();
    }

    /** Colegiatura CMVP verificada y no vencida: requisito para atribuciones profesionales (§27). */
    public function hasValidProfessionalCredential(): bool
    {
        return $this->isActive() && $this->credentials->contains(fn (Credential $credential): bool => $credential->type === Credential::TYPE_CMVP && $credential->isValid());
    }
}
