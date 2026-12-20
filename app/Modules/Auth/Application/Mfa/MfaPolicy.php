<?php

namespace App\Modules\Auth\Application\Mfa;

use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

/**
 * Quién debe tener la verificación en dos pasos: el personal de plataforma y los roles sensibles de cada clínica.
 */
final class MfaPolicy
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function isRequired(User $user): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        if ($user->organization_id === null) {
            return false;
        }

        $this->registrar->setPermissionsTeamId($user->organization_id);
        $user->unsetRelation('roles');

        return $user->hasAnyRole((array) config('auth.mfa_required_roles'));
    }

    public function isEnforced(): bool
    {
        return (bool) config('auth.mfa_enforced');
    }

    /** Debe activar MFA ya: la exigencia está encendida, su rol la requiere y aún no la tiene. */
    public function mustEnrollNow(User $user): bool
    {
        return $this->isEnforced() && ! $user->hasMfaEnabled() && $this->isRequired($user);
    }
}
