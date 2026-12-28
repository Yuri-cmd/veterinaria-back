<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Core\States\StateMachine;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Resource;
use App\Modules\Patients\Application\PatientAlerts;
use App\Modules\Scheduling\Application\Actions\BookFromWaitingList;
use App\Modules\Scheduling\Application\Actions\SaveWaitingListEntry;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Application\Conflicts;
use App\Modules\Scheduling\Application\ResourceBlocks;
use App\Modules\Scheduling\Application\WaitingListMatcher;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Domain\WaitingListStatus;
use App\Modules\Scheduling\Http\Requests\BookFromWaitingListRequest;
use App\Modules\Scheduling\Http\Requests\CancelWaitingListEntryRequest;
use App\Modules\Scheduling\Http\Requests\SaveWaitingListEntryRequest;
use App\Modules\Scheduling\Models\WaitingListEntry;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Lista de espera de la sede activa: quién quiere cita y aún no hay horario. */
class WaitingListController extends Controller
{
    public function __construct(private readonly ClinicTime $clock) {}

    public function index(Request $request, PatientAlerts $alerts): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:waiting,booked,cancelled']]);
        $status = (string) $request->query('status', 'waiting');

        $items = WaitingListEntry::query()->where('status', $status)->with(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])
            ->orderByRaw("priority = 'urgent' desc")->orderBy('created_at')->limit(200)->get();
        $levels = $alerts->levels($items->pluck('patient_id')->unique()->values()->all(), Auth::user()?->can('patients.background.view') === true);

        return response()->json(['data' => $this->shapeMany($items, $levels)]);
    }

    public function store(SaveWaitingListEntryRequest $request, SaveWaitingListEntry $save): JsonResponse
    {
        $entry = $save->create($request->validated())->load(['patient:id,name,code', 'client:id,full_name', 'service:id,name']);

        return response()->json(['data' => $this->shapeMany(collect([$entry]), [])[0]], 201);
    }

    /**
     * El horario que dejó una cita cancelada y quién de la lista de espera podría tomarlo. `free` dice si ese horario
     * sigue libre ahora (nadie más lo ocupó ni se bloqueó el recurso).
     */
    public function freedSlot(string $appointment, PatientAlerts $alerts, WaitingListMatcher $matcher, Conflicts $conflicts, ResourceBlocks $blocks): JsonResponse
    {
        $cancelled = AppointmentController::find($appointment)->load('service:id,name');
        if ($cancelled->status !== AppointmentStatus::Cancelled) {
            throw new ApiProblem(409, 'Esa cita no está cancelada: no dejó ningún horario libre.', 'invalid_state');
        }
        $start = $this->clock->local($cancelled->starts_at);
        $taken = $conflicts->find($cancelled->starts_at, $cancelled->blocks_until, $cancelled->staff_id, $cancelled->resource_id, $cancelled->patient_id)
            ->contains(fn (array $item): bool => $item['kind'] !== 'patient');
        $blocked = $cancelled->resource_id !== null && $blocks->overlapping($cancelled->resource_id, $cancelled->starts_at, $cancelled->blocks_until)->isNotEmpty();
        $staffName = $cancelled->staff_id === null ? null : Staff::query()->whereKey($cancelled->staff_id)->value('full_name');
        $resourceName = $cancelled->resource_id === null ? null : Resource::query()->whereKey($cancelled->resource_id)->value('name');

        $items = $matcher->forAppointment($cancelled)->with(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])->limit(50)->get();
        $levels = $alerts->levels($items->pluck('patient_id')->unique()->values()->all(), Auth::user()?->can('patients.background.view') === true);

        return response()->json(['data' => [
            'slot' => [
                'appointment_id' => $cancelled->id,
                'service' => ['id' => $cancelled->service_id, 'name' => $cancelled->service?->name],
                'date' => $start->toDateString(),
                'start_time' => $start->format('H:i'),
                'end_time' => $this->clock->local($cancelled->ends_at)->format('H:i'),
                'staff' => $cancelled->staff_id === null ? null : ['id' => $cancelled->staff_id, 'name' => is_string($staffName) ? $staffName : null],
                'resource' => $cancelled->resource_id === null ? null : ['id' => $cancelled->resource_id, 'name' => is_string($resourceName) ? $resourceName : null],
                'free' => ! $taken && ! $blocked && $cancelled->starts_at > CarbonImmutable::now(),
            ],
            'entries' => $this->shapeMany($items, $levels),
        ]]);
    }

    public function book(BookFromWaitingListRequest $request, string $entry, BookFromWaitingList $book): JsonResponse
    {
        $appointment = $book->handle(self::find($entry), $request->safe()->except('lock_version'), $request->integer('lock_version'));
        $local = $this->clock->local($appointment->starts_at);

        return response()->json(['data' => ['id' => $appointment->id, 'code' => $appointment->code, 'date' => $local->toDateString(), 'start_time' => $local->format('H:i')]], 201);
    }

    public function cancel(CancelWaitingListEntryRequest $request, string $entry, StateMachine $states): JsonResponse
    {
        $model = self::find($entry);
        $note = trim((string) $request->input('note', ''));
        $model->status_reason = $note !== '' ? $note : null;
        $states->transition($model, 'status', WaitingListStatus::Cancelled, $model->status_reason, $request->integer('lock_version'));

        return response()->json(['data' => $this->shapeMany(collect([$model->refresh()->load(['patient:id,name,code', 'client:id,full_name', 'service:id,name'])]), [])[0]]);
    }

    /** Se resuelve aquí (no por enlace de ruta) porque el enlace corre antes de saber la clínica activa. */
    public static function find(string $id): WaitingListEntry
    {
        return WaitingListEntry::query()->whereKey($id)->firstOrFail();
    }

    /**
     * @param  Collection<int, WaitingListEntry>  $items
     * @param  array<string, string>  $levels
     * @return list<array<string, mixed>>
     */
    private function shapeMany(Collection $items, array $levels): array
    {
        $staff = Staff::query()->whereIn('id', $items->pluck('staff_id')->filter()->unique()->all())->pluck('full_name', 'id');

        return $items->map(fn (WaitingListEntry $entry): array => [
            'id' => $entry->id,
            'patient' => ['id' => $entry->patient_id, 'name' => $entry->patient?->name, 'code' => $entry->patient?->code, 'alert_level' => $levels[$entry->patient_id] ?? null],
            'client' => ['id' => $entry->client_id, 'name' => $entry->client?->full_name],
            'service' => ['id' => $entry->service_id, 'name' => $entry->service?->name],
            'staff' => $entry->staff_id === null ? null : ['id' => $entry->staff_id, 'name' => $staff[$entry->staff_id] ?? null],
            'preferred_from' => $entry->preferred_from,
            'preferred_to' => $entry->preferred_to,
            'time_of_day' => $entry->time_of_day,
            'priority' => $entry->priority,
            'notes' => $entry->notes,
            'status' => $entry->status->value,
            'status_label' => $entry->status->label(),
            'status_reason' => $entry->status_reason,
            'appointment_id' => $entry->appointment_id,
            'created_at' => $entry->created_at?->toIso8601String(),
            'lock_version' => $entry->lock_version,
        ])->all();
    }
}
