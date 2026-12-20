<?php

namespace App\Core\Tenancy;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fija el contexto de tenant a partir del usuario autenticado (nunca de datos que envíe el cliente):
 * organización, sedes permitidas y, si llega `X-Branch-Id`, la sede activa, validada contra esas sedes.
 *
 * Debe ejecutarse después de `auth:sanctum`.
 */
final class ResolveTenant
{
    public const BRANCH_HEADER = 'X-Branch-Id';

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PermissionRegistrar $registrar,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $requested = $request->header(self::BRANCH_HEADER);

        // El personal de la plataforma no pertenece a ninguna clínica: no tiene tenant ni sede.
        if ($user->organization_id === null) {
            abort_if($requested !== null, 403, 'La sede activa no aplica a este usuario.');
            $this->tenant->clear();

            return $next($request);
        }

        $organizationId = $user->organization_id;
        $this->registrar->setPermissionsTeamId($organizationId);

        $scopeIds = DB::table('user_branch_scopes')
            ->where('user_id', $user->id)
            ->where('organization_id', $organizationId)
            ->pluck('branch_id')
            ->all();

        $allBranches = $user->can('admin.branches.all_access');
        $allowed = $allBranches ? null : array_values($scopeIds);

        $branchId = null;

        if ($requested !== null) {
            $belongs = DB::table('branches')
                ->where('organization_id', $organizationId)
                ->where('id', $requested)
                ->exists();

            $permitted = $allowed === null || in_array($requested, $allowed, true);

            // Misma respuesta para una sede inexistente, ajena o sin permiso: no revela qué sedes existen.
            abort_unless($belongs && $permitted, 403, 'No tienes acceso a esa sede.');
            $branchId = $requested;
        } elseif (count($scopeIds) === 1) {
            $branchId = $scopeIds[0];
        }

        $this->tenant->set($organizationId, $branchId, $allowed);

        return $next($request);
    }
}
