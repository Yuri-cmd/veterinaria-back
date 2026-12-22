<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Modules\Auth\Infrastructure\Notifications\ResetPasswordNotification;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'status', 'organization_id'])]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'mfa_last_timestep', 'pin_hash'])]
class User extends Authenticatable
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    /**
     * El mismo valor por defecto que la columna, para que un usuario recién creado se vea activo sin recargarlo.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => self::STATUS_ACTIVE];

    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, HasUlids, Notifiable;

    /**
     * Solo un usuario activo puede iniciar sesión (la baja revoca el acceso, ver C12).
     */
    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Sedes a las que el usuario tiene acceso explícito (user_branch_scopes).
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function branchScopes(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_branch_scopes')->withoutGlobalScopes();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * La verificación en dos pasos solo cuenta cuando el alta se confirmó con un primer código.
     */
    public function hasMfaEnabled(): bool
    {
        return $this->mfaEnabledAt() !== null && $this->mfa_secret !== null;
    }

    public function mfaEnabledAt(): ?CarbonInterface
    {
        $value = $this->getAttribute('mfa_enabled_at');

        return $value instanceof CarbonInterface ? $value : null;
    }

    /**
     * Huellas de los códigos de recuperación aún sin usar (ya descifradas).
     *
     * @return list<string>
     */
    public function mfaRecoveryCodeHashes(): array
    {
        $codes = $this->getAttribute('mfa_recovery_codes');

        return is_array($codes) ? array_values(array_filter($codes, is_string(...))) : [];
    }

    public function hasPin(): bool
    {
        return is_string($this->getAttribute('pin_hash')) && $this->getAttribute('pin_hash') !== '';
    }

    public function pinSetAt(): ?CarbonInterface
    {
        $value = $this->getAttribute('pin_set_at');

        return $value instanceof CarbonInterface ? $value : null;
    }

    /**
     * El correo de recuperación lo arma el módulo Auth (enlace al frontend, en español).
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'mfa_secret' => 'encrypted',
            'mfa_enabled_at' => 'datetime',
            'mfa_recovery_codes' => 'encrypted:array',
            'pin_set_at' => 'datetime',
        ];
    }
}
