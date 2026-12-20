<?php

namespace App\Modules\Auth\Application\Actions;

use App\Modules\Auth\Domain\PermissionCatalog;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea (o actualiza) el catálogo global de permisos y los roles base de una organización.
 * Es idempotente: se puede volver a ejecutar tras agregar permisos nuevos.
 */
final class SeedOrganizationRoles
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function handle(string $organizationId): void
    {
        $this->seedPermissions();

        $previousTeam = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($organizationId);

        try {
            foreach (PermissionCatalog::roleNames() as $name) {
                $role = Role::findOrCreate($name, 'web');
                $role->syncPermissions(PermissionCatalog::permissionsFor($name));
            }
        } finally {
            $this->registrar->setPermissionsTeamId($previousTeam);
        }
    }

    /**
     * Los permisos son globales (no dependen de la organización); los roles sí.
     */
    public function seedPermissions(): void
    {
        foreach ([...PermissionCatalog::permissions(), ...PermissionCatalog::PLATFORM] as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $this->registrar->forgetCachedPermissions();
    }
}
