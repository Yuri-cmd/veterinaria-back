<?php

namespace App\Modules\FollowUps\Application;

use App\Core\Http\ApiProblem;
use App\Core\Tasks\Assignee;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Core\Tenancy\TenantContext;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\FollowUps\Domain\FollowUpVocabulary;
use App\Modules\FollowUps\Models\FollowUp;
use App\Modules\FollowUps\Models\FollowUpEvent;
use App\Modules\Patients\Models\Patient;
use App\Modules\Pharmacy\Models\TreatmentPlan;
use App\Modules\Scheduling\Application\ClinicTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Ciclo de un seguimiento. Cada pendiente tiene una tarea en la bandeja de su responsable. */
final class FollowUpFlow
{
    public function __construct(private readonly Tasks $tasks, private readonly ClinicTime $clock, private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $data  validado por FollowUpRequest
     */
    public function create(array $data, string $userId): FollowUp
    {
        return DB::transaction(function () use ($data, $userId): FollowUp {
            $patient = Patient::query()->findOrFail($data['patient_id']);
            if ($patient->isDeceased()) {
                throw new ApiProblem(409, 'El paciente figura como fallecido.', 'patient_deceased');
            }
            $this->assertSource($data['source_type'] ?? null, $data['source_id'] ?? null, $patient->id);
            $mine = $data['assignee'] === 'me';
            $followUp = FollowUp::query()->create([
                'branch_id' => $this->tenant->branchId() ?? throw new ApiProblem(422, 'Elige una sede.', 'branch_required'),
                'patient_id' => $patient->id, 'type' => $data['type'], 'reason' => trim((string) $data['reason']),
                'priority' => $data['priority'] ?? 'normal', 'due_on' => $data['due_on'],
                'assignee_user_id' => $mine ? $userId : null, 'assignee_role' => $mine ? null : $data['assignee'],
                'source_type' => $data['source_type'] ?? null, 'source_id' => $data['source_id'] ?? null, 'created_by' => $userId,
            ]);
            $this->openTask($followUp->refresh(), $patient, $userId);

            return $followUp;
        });
    }

    /**
     * @param  array{kind: string, channel?: string|null, reached?: bool|null, note?: string|null}  $data
     */
    public function record(FollowUp $followUp, array $data, string $userId): void
    {
        DB::transaction(function () use ($followUp, $data, $userId): void {
            $row = $this->lockPending($followUp);
            $this->event($row, $data['kind'], $userId, $data['note'] ?? null, $data['channel'] ?? null, $data['kind'] === 'contact' ? (bool) ($data['reached'] ?? false) : null);
        });
    }

    public function reschedule(FollowUp $followUp, string $dueOn, string $reason, string $userId): void
    {
        DB::transaction(function () use ($followUp, $dueOn, $reason, $userId): void {
            $row = $this->lockPending($followUp);
            $from = $row->due_on->format('d/m/Y');
            $row->update(['due_on' => $dueOn]);
            $this->event($row, 'rescheduled', $userId, "Antes {$from}. {$reason}");
            $this->tasks->resolveByKey($this->key($row), $userId);
            $this->openTask($row, $row->patient()->firstOrFail(), $userId);
        });
    }

    public function close(FollowUp $followUp, string $result, ?string $note, string $userId): void
    {
        DB::transaction(function () use ($followUp, $result, $note, $userId): void {
            $row = $this->lockPending($followUp);
            $evidence = $row->events()->get()->contains(fn (FollowUpEvent $event): bool => $event->kind === 'assessment' || ($event->kind === 'contact' && $event->reached === true));
            if (in_array($result, FollowUpVocabulary::NEEDS_EVIDENCE, true) && ! $evidence) {
                throw new ApiProblem(422, 'Antes de darlo por hecho, registra un contacto con respuesta o una evaluación. Un mensaje enviado no basta.', 'no_evidence');
            }
            $row->update(['status' => $result === 'cancelled' ? 'cancelled' : 'done', 'result' => $result, 'closed_at' => CarbonImmutable::now('UTC'), 'closed_by' => $userId]);
            $this->event($row, 'closed', $userId, $note);
            $this->tasks->resolveByKey($this->key($row), $userId);
        });
    }

    public function today(): CarbonImmutable
    {
        return $this->clock->today();
    }

    private function openTask(FollowUp $followUp, Patient $patient, string $userId): void
    {
        $this->tasks->open(
            type: 'follow_up',
            title: "Seguimiento de {$patient->name}",
            assignee: $followUp->assignee_user_id !== null ? Assignee::user($followUp->assignee_user_id) : Assignee::role((string) $followUp->assignee_role),
            subject: $followUp,
            priority: $followUp->priority === 'normal' ? TaskPriority::Normal : TaskPriority::High,
            dueAt: $this->clock->at($followUp->due_on->toDateString(), '23:59')->utc(),
            branchId: $followUp->branch_id,
            dedupeKey: $this->key($followUp),
            createdBy: $userId,
        );
    }

    private function key(FollowUp $followUp): string
    {
        return "followup:{$followUp->id}";
    }

    private function event(FollowUp $followUp, string $kind, string $userId, ?string $note, ?string $channel = null, ?bool $reached = null): void
    {
        FollowUpEvent::query()->create([
            'follow_up_id' => $followUp->id, 'kind' => $kind, 'channel' => $channel, 'reached' => $reached,
            'note' => $note === null || trim($note) === '' ? null : trim($note), 'created_by' => $userId,
        ]);
    }

    private function lockPending(FollowUp $followUp): FollowUp
    {
        $row = FollowUp::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();
        if ($row->status !== 'pending') {
            throw new ApiProblem(409, 'Este seguimiento ya está cerrado.', 'follow_up_closed');
        }

        return $row;
    }

    private function assertSource(?string $type, ?string $id, string $patientId): void
    {
        if ($type === null) {
            return;
        }
        $exists = match ($type) {
            'encounter' => Encounter::query()->whereKey($id)->where('patient_id', $patientId)->exists(),
            'treatment_plan' => TreatmentPlan::query()->whereKey($id)->where('patient_id', $patientId)->exists(),
            default => false,
        };
        if (! $exists) {
            throw new ApiProblem(422, 'El origen no corresponde a este paciente.', 'invalid_source');
        }
    }
}
