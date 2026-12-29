<?php

namespace App\Modules\Pharmacy\Application;

use App\Core\Http\ApiProblem;
use App\Core\States\StateMachine;
use App\Core\Tasks\Assignee;
use App\Core\Tasks\Tasks;
use App\Core\Tenancy\TenantContext;
use App\Modules\Pharmacy\Domain\TreatmentStatus;
use App\Modules\Pharmacy\Models\TreatmentPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Alta, cambios y seguimiento de un plan de tratamiento. Todo cambio queda en su historial. */
final class TreatmentPlanFlow
{
    public function __construct(private readonly StateMachine $states, private readonly Tasks $tasks, private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): TreatmentPlan
    {
        return DB::transaction(function () use ($data): TreatmentPlan {
            $today = CarbonImmutable::now('America/Lima')->toDateString();
            $plan = TreatmentPlan::query()->create([
                ...$data,
                'status' => $data['starts_on'] <= $today ? TreatmentStatus::InProgress : TreatmentStatus::Pending,
                'created_by' => Auth::id(),
            ]);
            $this->event($plan, 'created', status: $plan->status->value);
            $this->scheduleControl($plan);

            return $plan;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TreatmentPlan $plan, array $data, int $lockVersion): TreatmentPlan
    {
        $this->assertOpen($plan);

        return DB::transaction(function () use ($plan, $data, $lockVersion): TreatmentPlan {
            $plan->fill($data);
            if (! $plan->isDirty()) {
                return $plan;
            }
            $controlChanged = $plan->isDirty('next_control_on');
            $plan->saveWithVersion($lockVersion);
            $this->event($plan, 'modified');
            if ($controlChanged) {
                $this->scheduleControl($plan);
            }

            return $plan;
        });
    }

    public function changeStatus(TreatmentPlan $plan, TreatmentStatus $to, ?string $reason, int $lockVersion): TreatmentPlan
    {
        if ($to->needsReason() && $reason === null) {
            throw new ApiProblem(422, 'Indica el motivo.', 'reason_required');
        }

        return DB::transaction(function () use ($plan, $to, $reason, $lockVersion): TreatmentPlan {
            $plan->status_reason = $to->needsReason() ? $reason : null;
            // El motivo no se pasa a la máquina de estados: es texto clínico y no va a la bitácora.
            $this->states->transition($plan, 'status', $to, expectedVersion: $lockVersion);
            $this->event($plan, 'status', status: $to->value, note: $reason);

            return $plan;
        });
    }

    public function followUp(TreatmentPlan $plan, ?string $adherence, string $note): TreatmentPlan
    {
        $this->assertOpen($plan);
        $this->event($plan, 'follow_up', adherence: $adherence, note: $note);

        return $plan;
    }

    private function assertOpen(TreatmentPlan $plan): void
    {
        if (! $plan->status->isOpen()) {
            throw new ApiProblem(409, 'El plan ya terminó: no admite cambios.', 'plan_closed');
        }
    }

    private function event(TreatmentPlan $plan, string $kind, ?string $status = null, ?string $adherence = null, ?string $note = null): void
    {
        $plan->events()->create(['kind' => $kind, 'status' => $status, 'adherence' => $adherence, 'note' => $note, 'created_by' => Auth::id()]);
    }

    /** El control pactado aparece como tarea del equipo veterinario, con su fecha. */
    private function scheduleControl(TreatmentPlan $plan): void
    {
        if ($plan->next_control_on === null) {
            return;
        }

        $this->tasks->open(
            'pharmacy.treatment_control',
            "Control de tratamiento del {$plan->next_control_on->format('d/m/Y')}",
            Assignee::role('veterinarian'),
            subject: $plan,
            dueAt: CarbonImmutable::parse($plan->next_control_on->toDateString().' 09:00', 'America/Lima')->utc(),
            branchId: $this->tenant->branchId(),
            dedupeKey: "treatment-control:{$plan->id}:{$plan->next_control_on->toDateString()}",
            createdBy: (string) Auth::id(),
        );
    }
}
