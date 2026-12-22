<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Http\Requests\UpdateOrganizationSecurityRequest;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;

/**
 * Ajustes de seguridad de la organización. Hoy: minutos de inactividad antes de bloquear la pantalla (0 = nunca).
 * El cambio queda en la bitácora de auditoría porque Organization es Auditable.
 */
final class OrganizationSecurityController
{
    public function update(UpdateOrganizationSecurityRequest $request): JsonResponse
    {
        $organization = Organization::query()->findOrFail($request->user()?->organization_id);
        $organization->update(['idle_lock_minutes' => $request->integer('idle_lock_minutes')]);

        return response()->json(['data' => ['idle_lock_minutes' => $organization->idleLockMinutes()]]);
    }
}
