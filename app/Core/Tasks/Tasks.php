<?php

namespace App\Core\Tasks;

use App\Core\States\StateMachine;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Crea y avanza tareas de la bandeja (R7). Con `dedupeKey` es idempotente: si ya hay una tarea pendiente con esa
 * clave (p. ej. "credential:{id}:expiring") devuelve esa en lugar de duplicarla, así un job diario no repite.
 */
final class Tasks
{
    public function __construct(private readonly StateMachine $states) {}

    public function open(
        string $type,
        string $title,
        Assignee $assignee,
        ?Model $subject = null,
        TaskPriority $priority = TaskPriority::Normal,
        ?DateTimeInterface $dueAt = null,
        ?string $description = null,
        ?string $branchId = null,
        ?string $dedupeKey = null,
        ?string $createdBy = null,
    ): Task {
        return DB::transaction(function () use ($type, $title, $assignee, $subject, $priority, $dueAt, $description, $branchId, $dedupeKey, $createdBy): Task {
            if ($dedupeKey !== null) {
                $existing = Task::query()->where('dedupe_key', $dedupeKey)->whereIn('status', TaskStatus::pendingValues())->lockForUpdate()->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            return Task::query()->create([
                'branch_id' => $branchId,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject === null ? null : (string) $subject->getKey(),
                'type' => $type,
                'title' => $title,
                'description' => $description,
                'priority' => $priority,
                'status' => TaskStatus::Open,
                'assignee_user_id' => $assignee->userId,
                'assignee_role' => $assignee->role,
                'due_at' => $dueAt,
                'created_by' => $createdBy,
                'dedupe_key' => $dedupeKey,
            ]);
        });
    }

    public function start(Task $task, string $userId, ?int $expectedVersion = null): void
    {
        $this->states->transition($task, 'status', TaskStatus::InProgress, "Tomada por {$userId}", $expectedVersion);
    }

    public function complete(Task $task, string $userId, ?int $expectedVersion = null): void
    {
        $task->completed_at = now()->toImmutable();
        $task->completed_by = $userId;
        $this->states->transition($task, 'status', TaskStatus::Done, null, $expectedVersion);
    }

    public function cancel(Task $task, string $userId, string $note, ?int $expectedVersion = null): void
    {
        $task->completed_at = now()->toImmutable();
        $task->completed_by = $userId;
        $this->states->transition($task, 'status', TaskStatus::Cancelled, $note, $expectedVersion);
    }

    /** Cierra la tarea pendiente de una clave cuando el motivo desaparece (p. ej. se renovó la credencial). */
    public function resolveByKey(string $dedupeKey, ?string $userId = null): void
    {
        $task = Task::query()->where('dedupe_key', $dedupeKey)->whereIn('status', TaskStatus::pendingValues())->first();
        if ($task !== null) {
            $task->completed_at = now()->toImmutable();
            $task->completed_by = $userId;
            $this->states->transition($task, 'status', TaskStatus::Done, 'Resuelta automáticamente');
        }
    }
}
