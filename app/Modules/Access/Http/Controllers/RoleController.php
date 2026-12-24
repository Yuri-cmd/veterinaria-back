<?php

namespace App\Modules\Access\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Access\Application\AccessRules;
use App\Modules\Access\Application\RoleNames;
use App\Modules\Access\Http\Requests\StoreRoleRequest;
use App\Modules\Access\Http\Requests\UpdateRoleRequest;
use App\Modules\Auth\Domain\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /** Todo perfil puede consultar la bandeja y los catálogos; no es algo que la clínica deba tener que marcar. */
    private const BASELINE = ['tasks.inbox.view', 'catalogs.catalog.view'];

    public function __construct(private readonly TenantContext $tenant) {}

    /** Roles de la clínica con sus permisos y cuántas personas los tienen, más el catálogo de permisos asignables. */
    public function index(): JsonResponse
    {
        $roles = Role::query()->where('organization_id', $this->tenant->organizationId())->with('permissions')->orderBy('name')->get();
        $counts = DB::table('model_has_roles')->where('organization_id', $this->tenant->organizationId())
            ->selectRaw('role_id, count(*) as total')->groupBy('role_id')->pluck('total', 'role_id');

        return response()->json([
            'data' => $roles->map(fn (Role $role): array => $this->present($role, (int) ($counts[$role->id] ?? 0)))->values(),
            'meta' => ['permissions' => PermissionCatalog::permissions()],
        ]);
    }

    /** Crea un perfil propio de la clínica, vacío o copiando los permisos de otro. */
    public function store(StoreRoleRequest $request, RoleNames $names, AuditLogger $audit): JsonResponse
    {
        $organizationId = (string) $this->tenant->organizationId();
        $name = (string) $request->validated('name');
        $names->assertAvailable($name, $organizationId);

        $permissions = self::BASELINE;
        $copyFrom = $request->validated('copy_from');
        if (is_string($copyFrom) && $copyFrom !== '') {
            $source = $this->find($copyFrom);
            if ($source->name === AccessRules::ADMIN_ROLE) {
                throw ValidationException::withMessages(['copy_from' => ['El perfil de administración no se puede copiar.']]);
            }
            $permissions = [...$permissions, ...$source->permissions->pluck('name')->all()];
        }

        $role = DB::transaction(function () use ($name, $organizationId, $permissions, $audit): Role {
            $role = Role::query()->create(['name' => $name, 'guard_name' => 'web', 'organization_id' => $organizationId]);
            $role->syncPermissions(array_values(array_unique($permissions)));
            $audit->record('role.created', 'role', (string) $role->getKey(), null, ['name' => $name], null, $organizationId);

            return $role;
        });

        return response()->json(['data' => $this->present($role->load('permissions'), 0)], 201);
    }

    /** Cambia los permisos de un perfil y, si es propio de la clínica, también su nombre. */
    public function update(UpdateRoleRequest $request, RoleNames $names, AuditLogger $audit, string $role): JsonResponse
    {
        $model = $this->find($role);
        if ($model->name === AccessRules::ADMIN_ROLE) {
            throw new ApiProblem(403, 'El rol de administración no se puede modificar: es el que garantiza que la clínica siempre pueda administrarse.', 'role_locked', 'Rol protegido');
        }

        $newName = $request->validated('name');
        if (is_string($newName) && $newName !== $model->name) {
            if (! RoleNames::isCustom($model->name)) {
                throw new ApiProblem(422, 'Los perfiles base no se pueden renombrar. Crea un perfil propio si necesitas otro nombre.', 'role_not_renamable', 'Perfil base');
            }
            $names->assertAvailable($newName, (string) $this->tenant->organizationId(), (string) $model->getKey());
        }

        DB::transaction(function () use ($request, $model, $newName, $audit): void {
            if (is_string($newName) && $newName !== $model->name) {
                $old = $model->name;
                $model->update(['name' => $newName]);
                $audit->record('role.renamed', 'role', (string) $model->getKey(), ['name' => $old], ['name' => $newName], null, (string) $this->tenant->organizationId());
            }
            if ($request->has('permissions')) {
                /** @var list<string> $permissions */
                $permissions = $request->validated('permissions');
                $model->syncPermissions(RoleNames::isCustom($model->name) ? array_values(array_unique([...self::BASELINE, ...$permissions])) : $permissions);
            }
        });

        return response()->json(['data' => $this->present($model->refresh()->load('permissions'), $this->usersOf($model))]);
    }

    /** Borra un perfil propio. Solo si nadie lo tiene: quitarlo en silencio dejaría a esas personas sin accesos. */
    public function destroy(AuditLogger $audit, string $role): JsonResponse
    {
        $model = $this->find($role);
        if (! RoleNames::isCustom($model->name)) {
            throw new ApiProblem(403, 'Los perfiles base no se pueden eliminar.', 'role_locked', 'Perfil base');
        }
        $users = $this->usersOf($model);
        if ($users > 0) {
            throw new ApiProblem(409, "Hay {$users} persona(s) con este perfil. Cámbiales el perfil antes de eliminarlo.", 'role_in_use', 'Perfil en uso');
        }

        DB::transaction(function () use ($model, $audit): void {
            $audit->record('role.deleted', 'role', (string) $model->getKey(), ['name' => $model->name], null, null, (string) $this->tenant->organizationId());
            $model->delete();
        });

        return response()->json(null, 204);
    }

    private function find(string $name): Role
    {
        return Role::query()->where('organization_id', $this->tenant->organizationId())->where('name', $name)->with('permissions')->firstOrFail();
    }

    private function usersOf(Role $role): int
    {
        return (int) DB::table('model_has_roles')->where('role_id', $role->getKey())->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Role $role, int $users): array
    {
        return [
            'name' => $role->name,
            'permissions' => $role->permissions->pluck('name')->sort()->values(),
            'users_count' => $users,
            'locked' => $role->name === AccessRules::ADMIN_ROLE,
            'custom' => RoleNames::isCustom($role->name),
        ];
    }
}
