<?php

namespace App\Modules\Auth\Application;

use App\Core\Features\Features;
use App\Core\Support\SupportAccess;
use App\Models\User;
use App\Modules\Auth\Application\Mfa\MfaPolicy;
use App\Modules\Auth\Application\Sessions\IdleLockPolicy;
use App\Modules\Auth\Application\Sessions\SessionLock;
use App\Modules\Auth\Domain\PermissionCatalog;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lo que el frontend necesita saber de la sesión: usuario, organización, sedes, permisos y funciones del plan.
 * El frontend solo refleja esto; la autorización real la valida siempre el backend.
 */
final class BuildSessionPayload
{
    public function __construct(
        private readonly PermissionRegistrar $registrar,
        private readonly MfaPolicy $mfa,
        private readonly IdleLockPolicy $idle,
        private readonly SessionLock $lock,
        private readonly Request $request,
        private readonly Features $features,
        private readonly SupportAccess $support,
    ) {}

    /**
     * @return array{
     *     id: string, name: string, email: string, is_platform_admin: bool, support_access: array{id: string, organization_id: string, organization_name: string, reason: string, expires_at: string}|null,
     *     organization: array{id: string, name: string, ruc: string, timezone: string, currency: string, locale: string}|null,
     *     branches: list<array{id: string, name: string, code: string}>,
     *     active_branch_id: string|null,
     *     roles: list<string>, permissions: list<string>, features: list<string>, features_read_only: list<string>,
     *     mfa: array{enabled: bool, required: bool, enrollment_required: bool},
     *     security: array{pin_enabled: bool, idle_lock_minutes: int, locked: bool}
     * }
     */
    public function handle(User $user, ?string $activeBranchId = null): array
    {
        $organization = null;
        $branches = [];
        $roles = [];
        $permissions = [];

        if ($user->organization_id !== null) {
            $this->registrar->setPermissionsTeamId($user->organization_id);
            $user->unsetRelation('roles')->unsetRelation('permissions');

            $organization = $user->organization;
            $roles = $user->getRoleNames()->values()->all();
            $permissions = $user->getAllPermissions()->pluck('name')->sort()->values()->all();

            $query = Branch::query()->withoutGlobalScopes()->where('organization_id', $user->organization_id)
                ->where('status', Branch::STATUS_ACTIVE)->orderBy('name');

            if (! in_array('admin.branches.all_access', $permissions, true)) {
                $query->whereIn('id', $user->branchScopes()->pluck('branches.id'));
            }

            $branches = $query->get(['id', 'name', 'code'])
                ->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code])
                ->all();
        }

        // El personal de la plataforma no tiene rol de clínica: sus permisos los concede el Gate (users.is_platform_admin).
        if ($user->is_platform_admin) {
            $permissions = PermissionCatalog::PLATFORM;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_platform_admin' => (bool) $user->is_platform_admin,
            'support_access' => $this->supportAccess($user),
            'organization' => $organization === null ? null : [
                'id' => $organization->id,
                'name' => $organization->trade_name ?? $organization->legal_name,
                'ruc' => $organization->ruc,
                'timezone' => $organization->timezone,
                'currency' => $organization->currency,
                'locale' => $organization->locale,
            ],
            'branches' => $branches,
            'active_branch_id' => $activeBranchId,
            'roles' => $roles,
            'permissions' => $permissions,
            // Módulos contratados (R5): `features` los activos; `features_read_only` los desactivados que aún se consultan.
            'features' => $organization === null ? [] : $this->features->summary($organization->id)['enabled'],
            'features_read_only' => $organization === null ? [] : $this->features->summary($organization->id)['read_only'],
            // `enrollment_required`: debe activar MFA ya (exigencia encendida, rol sensible, aún sin MFA).
            'mfa' => [
                'enabled' => $user->hasMfaEnabled(),
                'required' => $this->mfa->isRequired($user),
                'enrollment_required' => $this->mfa->mustEnrollNow($user),
            ],
            // Estaciones compartidas (R13): el frontend bloquea la pantalla con estos datos; el servidor lo impone.
            'security' => [
                'pin_enabled' => $user->hasPin(),
                'idle_lock_minutes' => $this->idle->minutesFor($user),
                'locked' => $this->request->hasSession() && $this->lock->isLocked($this->request->session()),
            ],
        ];
    }

    /**
     * @return array{id: string, organization_id: string, organization_name: string, reason: string, expires_at: string}|null
     */
    private function supportAccess(User $user): ?array
    {
        $grant = $this->support->activeFor($user);

        if ($grant === null) {
            return null;
        }

        $organization = Organization::query()->find($grant->organization_id);

        return [
            'id' => $grant->id,
            'organization_id' => $grant->organization_id,
            'organization_name' => $organization instanceof Organization ? (string) ($organization->trade_name ?? $organization->legal_name) : '',
            'reason' => $grant->reason,
            'expires_at' => $grant->expires_at->toIso8601ZuluString('microsecond'),
        ];
    }
}
