<?php

namespace App\Core\Features;

use App\Core\Http\ApiProblem;
use Illuminate\Support\Facades\DB;

/** Límites del plan (sedes, usuarios). Se verifican al crear; nunca desactivan lo que ya existe. */
final class PlanLimits
{
    /** @var array<string, array{column: string, table: string, label: string}> */
    private const LIMITS = [
        'branches' => ['column' => 'max_branches', 'table' => 'branches', 'label' => 'sedes'],
        'users' => ['column' => 'max_users', 'table' => 'users', 'label' => 'usuarios'],
    ];

    public function assertCanAdd(string $resource, string $organizationId): void
    {
        $definition = self::LIMITS[$resource] ?? throw new \InvalidArgumentException("Límite desconocido: {$resource}");
        $limit = DB::table('organizations')->where('id', $organizationId)->value($definition['column']);
        if ($limit === null) {
            return;
        }

        $query = DB::table($definition['table'])->where('organization_id', $organizationId);
        // Solo cuentan las sedes y los usuarios activos: desactivar uno libera su lugar en el plan.
        $query->where('status', 'active');
        if ($query->count() >= (int) $limit) {
            throw new ApiProblem(403, "Tu plan permite hasta {$limit} {$definition['label']}. Para agregar más, amplía el plan.", 'plan_limit_reached', 'Límite del plan alcanzado', ['limit' => (int) $limit, 'resource' => $resource]);
        }
    }
}
