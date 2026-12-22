<?php

namespace App\Core\Tasks;

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Bandeja de trabajo de una persona: lo asignado a ella o a alguno de sus roles, en la sede activa más lo que no
 * es de ninguna sede (organización entera).
 */
final class Inbox
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return Builder<Task> */
    public function tasks(User $user): Builder
    {
        $roles = $this->roles($user);

        return Task::query()
            ->where(fn (Builder $query) => $query->where('assignee_user_id', $user->id)->when($roles !== [], fn (Builder $q) => $q->orWhereIn('assignee_role', $roles)))
            ->where(fn (Builder $query) => $this->inBranch($query));
    }

    /**
     * Alertas vigentes: sin confirmar (o informativas sin acuse) y sin vencer.
     *
     * @return Builder<Alert>
     */
    public function alerts(User $user): Builder
    {
        $roles = $this->roles($user);

        return Alert::query()
            ->where(fn (Builder $query) => $query->where('recipient_user_id', $user->id)->when($roles !== [], fn (Builder $q) => $q->orWhereIn('recipient_role', $roles)))
            ->where(fn (Builder $query) => $this->inBranch($query))
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * @return array{pending_tasks: int, overdue_tasks: int, unacknowledged_alerts: int}
     */
    public function summary(User $user): array
    {
        $pending = $this->tasks($user)->whereIn('status', TaskStatus::pendingValues());

        return [
            'pending_tasks' => (clone $pending)->count(),
            'overdue_tasks' => (clone $pending)->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            'unacknowledged_alerts' => $this->alerts($user)->where('requires_ack', true)->whereNull('acknowledged_at')->count(),
        ];
    }

    /** @return list<string> */
    private function roles(User $user): array
    {
        return array_values(array_map('strval', $user->getRoleNames()->all()));
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    private function inBranch(Builder $query): void
    {
        $query->whereNull('branch_id');

        $active = $this->tenant->branchId();
        if ($active !== null) {
            $query->orWhere('branch_id', $active);

            return;
        }

        $allowed = $this->tenant->allowedBranchIds();
        if ($allowed === null) {
            $query->orWhereNotNull('branch_id');
        } elseif ($allowed !== []) {
            $query->orWhereIn('branch_id', $allowed);
        }
    }
}
