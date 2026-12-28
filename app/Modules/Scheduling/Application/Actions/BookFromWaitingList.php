<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Core\States\StateMachine;
use App\Core\Tasks\Tasks;
use App\Modules\Scheduling\Domain\WaitingListStatus;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\WaitingListEntry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Convierte una solicitud de la lista de espera en una cita. Todo o nada: si falla la cita, la solicitud sigue esperando. */
final class BookFromWaitingList
{
    public function __construct(private readonly BookAppointment $book, private readonly StateMachine $states, private readonly Tasks $tasks) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(WaitingListEntry $entry, array $data, int $lockVersion): Appointment
    {
        return DB::transaction(function () use ($entry, $data, $lockVersion): Appointment {
            $entry = WaitingListEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            $appointment = $this->book->create([
                'patient_id' => $entry->patient_id,
                'client_id' => $entry->client_id,
                'service_id' => $entry->service_id,
                'staff_id' => $data['staff_id'] ?? $entry->staff_id,
                'resource_id' => $data['resource_id'] ?? null,
                'date' => $data['date'],
                'start_time' => $data['start_time'],
                'priority' => $entry->priority,
                'channel' => 'phone',
                'confirm' => (bool) ($data['confirm'] ?? false),
                'notes' => $entry->notes,
            ]);

            $entry->appointment_id = $appointment->id;
            $this->states->transition($entry, 'status', WaitingListStatus::Booked, null, $lockVersion);
            // Si se ofreció el horario liberado por una cita cancelada, la tarea de recepción queda resuelta.
            if (isset($data['freed_from']) && is_string($data['freed_from'])) {
                $this->tasks->resolveByKey("waitlist:{$data['freed_from']}", Auth::id());
            }

            return $appointment;
        });
    }
}
