<?php

namespace App\Modules\Inbox\Http\Resources;

use App\Core\Tasks\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
final class TaskResource extends JsonResource
{
    /**
     * @return array{id: string, type: string, title: string, description: string|null, priority: string, status: string, assignee_user_id: string|null, assignee_role: string|null, due_at: string|null, overdue: bool, completed_at: string|null, subject_type: string|null, subject_id: string|null, created_at: string|null, lock_version: int}
     */
    public function toArray(Request $request): array
    {
        /** @var Task $task */
        $task = $this->resource;

        return [
            'id' => $task->id,
            'type' => $task->type,
            'title' => $task->title,
            'description' => $task->description,
            'priority' => $task->priority->value,
            'status' => $task->status->value,
            'assignee_user_id' => $task->assignee_user_id,
            'assignee_role' => $task->assignee_role,
            'due_at' => $task->due_at?->toIso8601String(),
            'overdue' => $task->isOverdue(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'subject_type' => $task->subject_type,
            'subject_id' => $task->subject_id,
            'created_at' => $task->created_at?->toIso8601String(),
            'lock_version' => $task->lockVersion(),
        ];
    }
}
