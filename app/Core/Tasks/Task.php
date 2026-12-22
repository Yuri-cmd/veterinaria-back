<?php

namespace App\Core\Tasks;

use App\Core\Audit\Auditable;
use App\Core\Concurrency\HasLockVersion;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Tarea de la bandeja de trabajo (R7). La crea un módulo (o una persona) y queda asignada a una persona o a un
 * rol; si es a un rol, la ve cualquiera que lo tenga.
 *
 * @property string $id
 * @property string|null $branch_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string $type
 * @property string $title
 * @property string|null $description
 * @property TaskPriority $priority
 * @property TaskStatus $status
 * @property string|null $assignee_user_id
 * @property string|null $assignee_role
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $completed_by
 * @property string|null $created_by
 * @property string|null $dedupe_key
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'branch_id', 'subject_type', 'subject_id', 'type', 'title', 'description', 'priority', 'status',
    'assignee_user_id', 'assignee_role', 'due_at', 'completed_at', 'completed_by', 'created_by', 'dedupe_key',
])]
class Task extends Model
{
    use Auditable, BelongsToOrganization, HasLockVersion, HasUlids;

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOverdue(): bool
    {
        return $this->status->isPending() && $this->due_at !== null && $this->due_at->isPast();
    }
}
