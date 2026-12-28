<?php

namespace App\Modules\Scheduling\Application;

use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\WaitingListEntry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quién de la lista de espera podría tomar el horario que dejó una cita: mismo servicio, el profesional pedido (o
 * cualquiera), un día dentro de lo que pidió y una franja (mañana o tarde) que le sirva. Los urgentes salen primero.
 */
final class WaitingListMatcher
{
    public function __construct(private readonly ClinicTime $clock) {}

    /**
     * @return Builder<WaitingListEntry>
     */
    public function forAppointment(Appointment $appointment): Builder
    {
        $local = $this->clock->local($appointment->starts_at);
        $date = $local->toDateString();
        $half = $local->hour < 12 ? 'morning' : 'afternoon';

        return WaitingListEntry::query()->where('branch_id', $appointment->branch_id)->where('status', 'waiting')
            ->where('service_id', $appointment->service_id)
            ->where(fn ($query) => $query->whereNull('staff_id')->orWhere('staff_id', $appointment->staff_id))
            ->where('preferred_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('preferred_to')->orWhere('preferred_to', '>=', $date))
            ->whereIn('time_of_day', ['any', $half])
            ->orderByRaw("priority = 'urgent' desc")->orderBy('created_at');
    }
}
