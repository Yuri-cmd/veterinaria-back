<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Esta y las siguientes» de una serie de controles periódicos: cancelarlas o moverlas juntas. Todo o nada: si una de las
 * citas no se puede cambiar, no se cambia ninguna y se explica cuál y por qué. Las que ya se atendieron, se cancelaron o
 * están en atención no se tocan.
 */
final class ChangeAppointmentSeries
{
    public function __construct(
        private readonly TransitionAppointment $transition,
        private readonly BookAppointment $book,
        private readonly ClinicTime $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $data  reason_code y reason_note
     * @return array{changed: int, untouched: int}
     */
    public function cancelFollowing(Appointment $anchor, array $data, int $lockVersion): array
    {
        return DB::transaction(function () use ($anchor, $data, $lockVersion): array {
            $tail = $this->tail($anchor);
            $cancelable = $tail->filter(fn (Appointment $item): bool => in_array(AppointmentStatus::Cancelled, $item->status->allowedTransitions(), true))->values();
            $this->assertAnchorIncluded($anchor, $cancelable, 'cancelar');

            foreach ($cancelable as $item) {
                $this->transition->handle($item, AppointmentStatus::Cancelled, $data, $item->id === $anchor->id ? $lockVersion : $item->lock_version);
            }

            return ['changed' => $cancelable->count(), 'untouched' => $tail->count() - $cancelable->count()];
        });
    }

    /**
     * Mueve esta cita al día y la hora elegidos y las siguientes el mismo número de días (con la misma hora nueva).
     *
     * @param  array<string, mixed>  $data  date, start_time, reason_code, reason_note
     * @return array{changed: int, untouched: int}
     */
    public function rescheduleFollowing(Appointment $anchor, array $data, int $lockVersion): array
    {
        return DB::transaction(function () use ($anchor, $data, $lockVersion): array {
            $tail = $this->tail($anchor);
            $movable = $tail->filter(fn (Appointment $item): bool => in_array(AppointmentStatus::Rescheduled, $item->status->allowedTransitions(), true))->values();
            $this->assertAnchorIncluded($anchor, $movable, 'reprogramar');

            $delta = (int) $this->clock->local($anchor->starts_at)->startOfDay()->diffInDays(CarbonImmutable::parse((string) $data['date'], $this->clock->timezone())->startOfDay(), false);
            // Si se adelantan, primero las primeras; si se atrasan, primero las últimas: así la nueva fecha de una nunca choca con la vieja de otra.
            $ordered = $delta > 0 ? $movable->reverse()->values() : $movable;

            foreach ($ordered as $item) {
                $oldDate = $this->clock->local($item->starts_at)->toDateString();
                $newDate = $item->id === $anchor->id ? (string) $data['date'] : CarbonImmutable::parse($oldDate)->addDays($delta)->toDateString();
                try {
                    $this->book->reschedule($item, [
                        'date' => $newDate, 'start_time' => $data['start_time'],
                        'reason_code' => $data['reason_code'], 'reason_note' => $data['reason_note'] ?? null,
                    ], $item->id === $anchor->id ? $lockVersion : $item->lock_version);
                } catch (ValidationException|ApiProblem $problem) {
                    $why = $problem instanceof ValidationException ? (string) $problem->validator->errors()->first() : $problem->getMessage();

                    throw new ApiProblem(409, "No se pudo mover la cita del {$oldDate} al {$newDate}: {$why} No se cambió ninguna cita de la serie.", 'series_conflict', 'No se pudo mover la serie', ['date' => $oldDate]);
                }
            }

            return ['changed' => $movable->count(), 'untouched' => $tail->count() - $movable->count()];
        });
    }

    /**
     * @return Collection<int, Appointment>
     */
    private function tail(Appointment $anchor): Collection
    {
        if ($anchor->series_id === null) {
            throw new ApiProblem(409, 'Esta cita no es parte de una serie.', 'not_in_series');
        }

        return Appointment::query()->where('series_id', $anchor->series_id)->where('starts_at', '>=', $anchor->starts_at)
            ->orderBy('starts_at')->lockForUpdate()->get();
    }

    /**
     * @param  Collection<int, Appointment>  $changeable
     */
    private function assertAnchorIncluded(Appointment $anchor, Collection $changeable, string $verb): void
    {
        if (! $changeable->contains('id', $anchor->id)) {
            throw new ApiProblem(409, "Esta cita ya no se puede {$verb}.", 'invalid_transition');
        }
    }
}
