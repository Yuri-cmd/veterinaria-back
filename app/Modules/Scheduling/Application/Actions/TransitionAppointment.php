<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Core\Reasons\ReasonCategory;
use App\Core\Reasons\ReasonCodes;
use App\Core\States\StateMachine;
use App\Modules\Scheduling\Application\NotifyWaitingList;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;

/** Cambia el estado de una cita: confirma, la pone en espera, la cancela o marca la inasistencia (con su motivo). */
final class TransitionAppointment
{
    public function __construct(private readonly StateMachine $states, private readonly ReasonCodes $reasons, private readonly NotifyWaitingList $waitingList) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Appointment $appointment, AppointmentStatus $to, array $data, int $lockVersion): Appointment
    {
        $reason = null;
        if ($to->requiresReason()) {
            $category = $to === AppointmentStatus::NoShow ? ReasonCategory::APPOINTMENT_NO_SHOW : ReasonCategory::APPOINTMENT_CANCELLATION;
            $code = $this->reasons->resolve($category, (string) ($data['reason_code'] ?? ''), $data['reason_note'] ?? null);
            $note = trim((string) ($data['reason_note'] ?? ''));
            $reason = trim($code->label.($note !== '' ? ': '.$note : ''));
            $appointment->status_reason = $reason;
        }
        $this->states->transition($appointment, 'status', $to, $reason, $lockVersion);
        $appointment->refresh();
        if ($to === AppointmentStatus::Cancelled) {
            $this->waitingList->handle($appointment);
        }

        return $appointment;
    }
}
