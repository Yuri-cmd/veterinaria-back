<?php

namespace App\Modules\Staff\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * Baja de colaborador (C12): suspende su usuario, cierra todas sus sesiones y borra sus tokens. No borra la ficha
 * ni el usuario: todo lo que registró conserva su autoría.
 */
final class OffboardStaff
{
    public function __construct(
        private readonly SessionRegistry $sessions,
        private readonly SecurityEventLogger $security,
    ) {}

    public function handle(Staff $staff, User $actor, string $note): Staff
    {
        if (! $staff->isActive()) {
            throw new ApiProblem(409, 'Esta persona ya fue dada de baja.', 'staff_already_offboarded', 'Baja ya registrada');
        }
        if ($staff->user_id !== null && $staff->user_id === $actor->id) {
            throw new ApiProblem(403, 'No puedes darte de baja a ti mismo.', 'self_offboarding', 'Acción no permitida');
        }

        DB::transaction(function () use ($staff, $actor, $note): void {
            $staff->status = Staff::STATUS_OFFBOARDED;
            $staff->terminated_at = now()->toImmutable();
            $staff->terminated_by = $actor->id;
            $staff->termination_note = $note;
            $staff->auditNextChangeAs('staff.offboarded', $note);
            $staff->save();

            $user = $staff->user;
            if ($user === null) {
                return;
            }
            $user->status = User::STATUS_SUSPENDED;
            $user->save();
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->delete();
            $closed = $this->sessions->revokeAll($user);

            $this->security->record('staff_offboarded', 'warning', $user->id, $staff->organization_id, [
                'actor_id' => $actor->id,
                'sessions_closed' => $closed,
            ]);
        });

        return $staff->refresh();
    }
}
