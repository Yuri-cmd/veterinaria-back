<?php

namespace App\Modules\Access\Application;

use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Domain\PermissionCatalog;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Reglas que protegen a la clínica de quedarse sin administración o de que alguien se quite sus propios accesos.
 */
final class AccessRules
{
    public const ADMIN_ROLE = 'clinic_admin';

    /**
     * Nadie cambia sus propios roles, sedes ni estado: lo hace otra persona de la administración.
     */
    public function assertNotSelf(User $actor, User $target, string $what): void
    {
        if ($actor->is($target)) {
            throw new ApiProblem(403, "No puedes cambiar tu propio {$what}. Pídeselo a otra persona de la administración.", 'self_change', 'Acción no permitida');
        }
    }

    /**
     * La clínica siempre conserva al menos un administrador activo, distinto de `$leaving`.
     */
    public function assertAnotherAdminRemains(User $leaving, string $organizationId): void
    {
        $other = User::query()
            ->where('organization_id', $organizationId)
            ->where('status', User::STATUS_ACTIVE)
            ->where('is_platform_admin', false)
            ->whereKeyNot($leaving->getKey())
            ->role(self::ADMIN_ROLE)
            ->exists();

        if (! $other) {
            throw new ApiProblem(409, 'La clínica debe conservar al menos un administrador activo.', 'last_admin', 'Último administrador');
        }
    }

    /**
     * Quien no ve todas las sedes por su rol necesita al menos una sede asignada.
     *
     * @param  list<string>  $roles
     * @param  list<string>  $branchIds
     */
    public function assertBranchesAssigned(array $roles, array $branchIds, string $organizationId): void
    {
        if ($branchIds !== []) {
            return;
        }

        $seesAll = Role::query()
            ->where('organization_id', $organizationId)
            ->whereIn('name', $roles)
            ->whereHas('permissions', fn ($query) => $query->where('name', PermissionCatalog::ALL_BRANCHES))
            ->exists();

        if (! $seesAll) {
            throw ValidationException::withMessages(['branch_ids' => ['Asigna al menos una sede: ninguno de los roles elegidos ve todas las sedes.']]);
        }
    }
}
