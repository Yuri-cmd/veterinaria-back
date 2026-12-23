<?php

namespace App\Modules\Access\Application;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Features\PlanLimits;
use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Suspender o reactivar un usuario. Suspender cierra todas sus sesiones y borra sus tokens: no conserva acceso alguno.
 */
final class SetUserStatus
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AccessRules $rules,
        private readonly SessionRegistry $sessions,
        private readonly SecurityEventLogger $security,
        private readonly PlanLimits $limits,
    ) {}

    public function suspend(User $actor, User $user, string $note): User
    {
        $this->rules->assertNotSelf($actor, $user, 'estado');
        if (! $user->isActive()) {
            throw new ApiProblem(409, 'Este usuario ya está suspendido.', 'user_already_suspended', 'Usuario ya suspendido');
        }
        $organizationId = (string) $this->tenant->organizationId();
        if ($user->hasRole(AccessRules::ADMIN_ROLE)) {
            $this->rules->assertAnotherAdminRemains($user, $organizationId);
        }

        DB::transaction(function () use ($actor, $user, $note, $organizationId): void {
            $user->status = User::STATUS_SUSPENDED;
            $user->auditNextChangeAs('user.suspended', $note);
            $user->save();
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->delete();
            $closed = $this->sessions->revokeAll($user);
            $this->security->record('user_suspended', SecurityEventLogger::WARNING, $user->id, $organizationId, [
                'actor_id' => $actor->id,
                'sessions_closed' => $closed,
            ]);
        });

        return $user->refresh();
    }

    public function activate(User $actor, User $user): User
    {
        if ($user->isActive()) {
            throw new ApiProblem(409, 'Este usuario ya está activo.', 'user_already_active', 'Usuario ya activo');
        }

        $this->limits->assertCanAdd('users', (string) $this->tenant->organizationId());

        $user->status = User::STATUS_ACTIVE;
        $user->auditNextChangeAs('user.reactivated');
        $user->save();
        $this->security->record('user_reactivated', SecurityEventLogger::INFO, $user->id, (string) $this->tenant->organizationId(), ['actor_id' => $actor->id]);

        return $user->refresh();
    }
}
