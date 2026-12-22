<?php

namespace App\Modules\Organization\Models;

use App\Core\Audit\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Clínica o grupo veterinario (el tenant). Es la raíz del aislamiento, por eso no usa BelongsToOrganization.
 */
#[Fillable(['legal_name', 'trade_name', 'ruc', 'timezone', 'currency', 'locale', 'status', 'idle_lock_minutes'])]
class Organization extends Model
{
    use Auditable, HasUlids;

    public const STATUS_ACTIVE = 'active';

    /**
     * Una organización se audita en su propia cadena.
     */
    public function auditOrganizationId(): string
    {
        return (string) $this->getKey();
    }

    /**
     * Minutos de inactividad antes de bloquear la pantalla (0 = nunca), o null si no se fijó.
     */
    public function idleLockMinutes(): ?int
    {
        $value = $this->getAttribute('idle_lock_minutes');

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
