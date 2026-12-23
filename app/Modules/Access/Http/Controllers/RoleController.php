<?php

namespace App\Modules\Access\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Access\Application\AccessRules;
use App\Modules\Access\Http\Requests\UpdateRoleRequest;
use App\Modules\Auth\Domain\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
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

    public function update(UpdateRoleRequest $request, string $role): JsonResponse
    {
        $model = Role::query()->where('organization_id', $this->tenant->organizationId())->where('name', $role)->firstOrFail();
        if ($model->name === AccessRules::ADMIN_ROLE) {
            throw new ApiProblem(403, 'El rol de administración no se puede modificar: es el que garantiza que la clínica siempre pueda administrarse.', 'role_locked', 'Rol protegido');
        }

        /** @var list<string> $permissions */
        $permissions = $request->validated('permissions');
        $model->syncPermissions($permissions);
        $count = (int) DB::table('model_has_roles')->where('role_id', $model->id)->count();

        return response()->json(['data' => $this->present($model->refresh()->load('permissions'), $count)]);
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
        ];
    }
}
