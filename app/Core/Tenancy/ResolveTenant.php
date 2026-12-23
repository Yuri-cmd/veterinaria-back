<?php

namespace App\Core\Tenancy;

use App\Core\Audit\AccessLogger;
use App\Core\Http\ApiProblem;
use App\Core\Support\SupportAccess;
use App\Core\Support\SupportAccessGrant;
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
        private readonly SupportAccess $support,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        // Una cuenta suspendida (p. ej. por baja de personal, C12) no opera aunque conserve una sesión abierta.
        if (! $user->isActive()) {
            throw new ApiProblem(401, 'Tu cuenta está desactivada. Consulta con la administración de tu clínica.', 'account_inactive', 'No autenticado');
        }

        $requested = $request->header(self::BRANCH_HEADER);

        // El personal de la plataforma no pertenece a ninguna clínica: no tiene tenant ni sede, salvo con un acceso de
        // emergencia vigente (R6): entonces opera dentro de esa clínica, en solo lectura (Gate::before) y auditado.
        if ($user->organization_id === null) {
            $grant = $this->support->activeFor($user);
            if ($grant === null) {
                abort_if($requested !== null, 403, 'La sede activa no aplica a este usuario.');
                $this->tenant->clear();

                return $next($request);
            }

            $this->tenant->set($grant->organization_id, null, null);
            $this->registrar->setPermissionsTeamId($grant->organization_id);
            $this->recordSupportRequest($request, $grant);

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
                ->where('status', 'active')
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

    /** Cada petición hecha con un acceso de soporte queda en el registro de accesos de la clínica (§31). */
    private function recordSupportRequest(Request $request, SupportAccessGrant $grant): void
    {
        app(AccessLogger::class)->record(
            AccessLogger::VIEW,
            'support_request',
            mb_substr($request->method().' '.$request->path(), 0, 64),
            $grant->reason,
        );
    }
}
