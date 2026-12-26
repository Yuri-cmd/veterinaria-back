<?php

namespace App\Modules\Admission\Application;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Quién puede escuchar la cola de una sede en tiempo real: lo mismo que puede consultarla por la API
 * (misma clínica, sede permitida y permiso de ver admisiones).
 */
final class AdmissionQueueChannel
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function authorize(User $user, string $organizationId, string $branchId): bool
    {
        if ($user->organization_id === null || $user->organization_id !== $organizationId || ! $user->isActive()) {
            return false;
        }

        $this->registrar->setPermissionsTeamId($organizationId);

        if (! $user->can('admission.admission.view')) {
            return false;
        }

        $activeBranch = DB::table('branches')
            ->where('organization_id', $organizationId)
            ->where('id', $branchId)
            ->where('status', 'active')
            ->exists();

        if (! $activeBranch) {
            return false;
        }

        return $user->can('admin.branches.all_access')
            || DB::table('user_branch_scopes')
                ->where('user_id', $user->id)
                ->where('organization_id', $organizationId)
                ->where('branch_id', $branchId)
                ->exists();
    }
}
