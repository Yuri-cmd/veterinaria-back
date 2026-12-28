<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Patients\Application\PatientAlerts;
use App\Modules\Scheduling\Application\Actions\BookAppointment;
use App\Modules\Scheduling\Application\Actions\BookAppointmentSeries;
use App\Modules\Scheduling\Application\Actions\ChangeAppointmentSeries;
use App\Modules\Scheduling\Application\Actions\TransitionAppointment;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Http\Requests\BookAppointmentRequest;
use App\Modules\Scheduling\Http\Requests\CancelSeriesRequest;
use App\Modules\Scheduling\Http\Requests\RescheduleAppointmentRequest;
use App\Modules\Scheduling\Http\Requests\RescheduleSeriesRequest;
use App\Modules\Scheduling\Http\Requests\TransitionAppointmentRequest;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Staff\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Citas: calendario por rango de fechas, alta, cambios de estado y reprogramación. */
class AppointmentController extends Controller
{
    public function __construct(private readonly ClinicTime $clock) {}

    public function index(Request $request, PatientAlerts $alerts): JsonResponse
    {
        $request->validate([
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'staff_id' => ['nullable', 'string', 'size:26'], 'resource_id' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', 'string'], 'patient_id' => ['nullable', 'string', 'size:26'],
        ]);
        $from = $this->clock->at((string) $request->query('from'), '00:00');
        $to = $this->clock->at((string) $request->query('to'), '00:00')->addDay();
        if ($from->diffInDays($to) > 62) {
            throw ValidationException::withMessages(['to' => ['Pide como máximo 2 meses por vez.']]);
        }

        $query = Appointment::query()->where('starts_at', '>=', $from->utc())->where('starts_at', '<', $to->utc())
            ->with(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])->orderBy('starts_at');
        foreach (['staff_id', 'resource_id', 'patient_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, (string) $request->query($filter));
            }
        }
        if ($request->filled('status')) {
            $query->whereIn('status', array_filter(explode(',', (string) $request->query('status'))));
        }

        $items = $query->get();
        $levels = $alerts->levels($items->pluck('patient_id')->unique()->values()->all(), Auth::user()?->can('patients.background.view') === true);

        return response()->json(['data' => $this->shapeMany($items, $levels)]);
    }

    public function show(string $appointment, AccessLogger $access): JsonResponse
    {
        $model = self::find($appointment);
        $access->record('view', 'appointment', $model->id);

        return response()->json(['data' => $this->shapeMany(collect([$model->loadMissing(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])]), [])[0]]);
    }

    public function store(BookAppointmentRequest $request, BookAppointment $book, BookAppointmentSeries $series): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['recurrence'])) {
            $recurrence = $data['recurrence'];
            unset($data['recurrence']);
            $result = $series->create($data, ['frequency' => (string) $recurrence['frequency'], 'count' => (int) $recurrence['count']]);
            $first = $result['first']->load(['patient:id,name,code', 'client:id,full_name', 'service:id,name']);

            return response()->json([
                'data' => $this->shapeMany(collect([$first]), [])[0],
                'meta' => ['series' => ['requested' => $result['requested'], 'created' => $result['created'], 'skipped' => $result['skipped']]],
            ], 201);
        }
        $appointment = $book->create($data);

        return response()->json(['data' => $this->shapeMany(collect([$appointment->load(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])]), [])[0]], 201);
    }

    public function transition(TransitionAppointmentRequest $request, string $appointment, TransitionAppointment $transition): JsonResponse
    {
        $to = AppointmentStatus::from((string) $request->input('to'));
        $model = $transition->handle(self::find($appointment), $to, $request->safe()->except(['to', 'lock_version']), $request->integer('lock_version'));

        return response()->json(['data' => $this->shapeMany(collect([$model->load(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])]), [])[0]]);
    }

    public function reschedule(RescheduleAppointmentRequest $request, string $appointment, BookAppointment $book): JsonResponse
    {
        $new = $book->reschedule(self::find($appointment), $request->validated(), $request->integer('lock_version'));

        return response()->json(['data' => $this->shapeMany(collect([$new->load(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])]), [])[0]], 201);
    }

    /** Cancela esta cita y las siguientes de su serie, todo o nada. */
    public function cancelSeries(CancelSeriesRequest $request, string $appointment, ChangeAppointmentSeries $series): JsonResponse
    {
        $result = $series->cancelFollowing(self::find($appointment), $request->safe()->except('lock_version'), $request->integer('lock_version'));

        return response()->json(['data' => $result]);
    }

    /** Mueve esta cita y las siguientes de su serie el mismo número de días, todo o nada. */
    public function rescheduleSeries(RescheduleSeriesRequest $request, string $appointment, ChangeAppointmentSeries $series): JsonResponse
    {
        $result = $series->rescheduleFollowing(self::find($appointment), $request->safe()->except('lock_version'), $request->integer('lock_version'));

        return response()->json(['data' => $result]);
    }

    /** Se resuelve aquí (no por enlace de ruta) porque el enlace corre antes de saber la clínica activa. */
    public static function find(string $id): Appointment
    {
        return Appointment::query()->whereKey($id)->firstOrFail();
    }

    /**
     * @param  Collection<int, Appointment>  $items
     * @param  array<string, string>  $levels
     * @return list<array<string, mixed>>
     */
    private function shapeMany(Collection $items, array $levels): array
    {
        $staff = Staff::query()->whereIn('id', $items->pluck('staff_id')->filter()->unique()->all())->pluck('full_name', 'id');
        $resources = \App\Modules\Organization\Models\Resource::query()->whereIn('id', $items->pluck('resource_id')->filter()->unique()->all())->pluck('name', 'id');

        return $items->map(function (Appointment $appointment) use ($staff, $resources, $levels): array {
            $start = $this->clock->local($appointment->starts_at);
            $end = $this->clock->local($appointment->ends_at);

            return [
                'id' => $appointment->id,
                'code' => $appointment->code,
                'patient' => ['id' => $appointment->patient_id, 'name' => $appointment->patient?->name, 'code' => $appointment->patient?->code, 'alert_level' => $levels[$appointment->patient_id] ?? null],
                'client' => ['id' => $appointment->client_id, 'name' => $appointment->client?->full_name],
                'service' => ['id' => $appointment->service_id, 'name' => $appointment->service?->name],
                'staff' => $appointment->staff_id === null ? null : ['id' => $appointment->staff_id, 'name' => $staff[$appointment->staff_id] ?? null],
                'resource' => $appointment->resource_id === null ? null : ['id' => $appointment->resource_id, 'name' => $resources[$appointment->resource_id] ?? null],
                'date' => $start->toDateString(),
                'start_time' => $start->format('H:i'),
                'end_time' => $end->format('H:i'),
                'starts_at' => $appointment->starts_at->toIso8601String(),
                'status' => $appointment->status->value,
                'status_label' => $appointment->status->label(),
                'allowed_next' => array_map(fn (AppointmentStatus $next): array => ['value' => $next->value, 'label' => $next->label()], $appointment->status->allowedTransitions()),
                'status_reason' => $appointment->status_reason,
                'visit_reason' => $appointment->visit_reason,
                'notes' => $appointment->notes,
                'priority' => $appointment->priority,
                'channel' => $appointment->channel,
                'rescheduled_from_id' => $appointment->rescheduled_from_id,
                'series' => $appointment->series_id === null ? null : ['id' => $appointment->series_id, 'position' => $appointment->series_position, 'total' => $appointment->series_total],
                'lock_version' => $appointment->lock_version,
            ];
        })->all();
    }
}
