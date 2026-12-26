<?php

namespace App\Modules\Admission\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Core\Catalogs\Catalogs;
use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admission\Application\AdmissionFlow;
use App\Modules\Admission\Domain\AdmissionPriority;
use App\Modules\Admission\Domain\AdmissionStatus;
use App\Modules\Admission\Domain\Destination;
use App\Modules\Admission\Domain\TriageScales;
use App\Modules\Admission\Http\Requests\ArriveRequest;
use App\Modules\Admission\Http\Requests\DestinationRequest;
use App\Modules\Admission\Http\Requests\PriorityRequest;
use App\Modules\Admission\Http\Requests\TransitionAdmissionRequest;
use App\Modules\Admission\Http\Requests\TriageRequest;
use App\Modules\Admission\Http\Requests\VitalsRequest;
use App\Modules\Admission\Models\Admission;
use App\Modules\Admission\Models\PriorityChange;
use App\Modules\Admission\Models\TriageAssessment;
use App\Modules\Admission\Models\VitalSign;
use App\Modules\Patients\Application\PatientAlerts;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Admisión y triaje: cola de la sede, llegada, hoja de triaje, prioridad, destino y cambios de estado. */
class AdmissionController extends Controller
{
    public function __construct(private readonly ClinicTime $clock) {}

    public function scales(Catalogs $catalogs): JsonResponse
    {
        return response()->json(['data' => TriageScales::describe($catalogs)]);
    }

    /** Cola del día en la sede activa, más lo que sigue abierto de días anteriores. */
    public function index(Request $request, PatientAlerts $alerts): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->filled('date') ? (string) $request->query('date') : $this->clock->today()->toDateString();
        $from = $this->clock->at($date, '00:00');
        $to = $from->addDay();

        $items = Admission::query()
            ->where(fn ($query) => $query->where(fn ($day) => $day->where('arrived_at', '>=', $from->utc())->where('arrived_at', '<', $to->utc()))->orWhereIn('status', AdmissionStatus::active()))
            ->with(['patient:id,name,code', 'client:id,full_name'])->get();
        $levels = $alerts->levels($items->pluck('patient_id')->unique()->values()->all(), Auth::user()?->can('patients.background.view') === true);
        $sorted = $items->sortBy(fn (Admission $admission): string => $admission->status->isFinal()
            ? '9'.($admission->ended_at?->format('YmdHisv') ?? '')
            : '1'.$admission->priority->rank().$admission->arrived_at->format('YmdHisv'))->values();

        return response()->json(['data' => $this->shapeMany($sorted, $levels)]);
    }

    public function show(string $admission, AccessLogger $access): JsonResponse
    {
        $model = self::find($admission)->load(['patient:id,name,code', 'client:id,full_name']);
        $access->record('view', 'admission', $model->id);
        $canTriage = Auth::user()?->can('admission.triage.perform') === true;

        $data = $this->shapeMany(collect([$model]), [])[0];
        $data['priority_history'] = PriorityChange::query()->where('admission_id', $model->id)->orderBy('created_at')->get()->map(fn (PriorityChange $change): array => [
            'from' => $change->from_priority === null ? null : AdmissionPriority::from($change->from_priority)->label(),
            'to' => AdmissionPriority::from($change->to_priority)->label(), 'note' => $change->note,
            'at' => $change->created_at->toIso8601String(), 'at_time' => $this->clock->local($change->created_at)->format('H:i'),
        ])->all();
        if ($canTriage) {
            $data['vitals'] = VitalSign::query()->where('admission_id', $model->id)->orderByDesc('measured_at')->get()->map(fn (VitalSign $sign): array => self::vital($sign, $this->clock))->all();
            $data['triage'] = TriageAssessment::query()->where('admission_id', $model->id)->orderByDesc('assessed_at')->get()->map(fn (TriageAssessment $row): array => [
                'id' => $row->id, 'consciousness' => $row->consciousness, 'hydration' => $row->hydration, 'mucous' => $row->mucous,
                'capillary_refill' => $row->capillary_refill, 'pain' => $row->pain, 'mobility' => $row->mobility, 'breathing' => $row->breathing,
                'flags' => $row->flags ?? [], 'observation' => $row->observation,
                'assessed_by' => $row->assessed_by === null ? null : User::query()->whereKey($row->assessed_by)->value('name'),
                'assessed_time' => $this->clock->local($row->assessed_at)->format('H:i'),
            ])->all();
        }

        return response()->json(['data' => $data]);
    }

    public function store(ArriveRequest $request, AdmissionFlow $flow): JsonResponse
    {
        $admission = $flow->arrive($request->validated());

        return response()->json(['data' => $this->shapeMany(collect([$admission->load(['patient:id,name,code', 'client:id,full_name'])]), [])[0]], 201);
    }

    public function triage(TriageRequest $request, string $admission, AdmissionFlow $flow): JsonResponse
    {
        $model = $flow->triage(self::find($admission), $request->validated());

        return response()->json(['data' => $this->shapeMany(collect([$model->load(['patient:id,name,code', 'client:id,full_name'])]), [])[0]]);
    }

    public function vitals(VitalsRequest $request, string $admission, AdmissionFlow $flow): JsonResponse
    {
        $vitals = array_filter($request->validated(), fn (mixed $value): bool => $value !== null && $value !== '');
        if (array_diff_key($vitals, ['note' => 1]) === []) {
            throw ValidationException::withMessages(['weight_kg' => ['Anota al menos un signo vital.']]);
        }

        return response()->json(['data' => self::vital($flow->recordVitals(self::find($admission), $request->validated()), $this->clock)], 201);
    }

    public function priority(PriorityRequest $request, string $admission, AdmissionFlow $flow): JsonResponse
    {
        $model = $flow->changePriority(self::find($admission), AdmissionPriority::from((string) $request->input('priority')), $request->input('note'));

        return response()->json(['data' => $this->shapeMany(collect([$model->load(['patient:id,name,code', 'client:id,full_name'])]), [])[0]]);
    }

    public function destination(DestinationRequest $request, string $admission, AdmissionFlow $flow): JsonResponse
    {
        $model = $flow->decideDestination(self::find($admission), Destination::from((string) $request->input('destination')), $request->input('note'));

        return response()->json(['data' => $this->shapeMany(collect([$model->load(['patient:id,name,code', 'client:id,full_name'])]), [])[0]]);
    }

    public function transition(TransitionAdmissionRequest $request, string $admission, AdmissionFlow $flow): JsonResponse
    {
        $to = AdmissionStatus::from((string) $request->input('to'));
        $needed = $to === AdmissionStatus::Cancelled ? 'admission.admission.manage' : 'admission.triage.perform';
        if (Auth::user()?->can($needed) !== true) {
            throw new ApiProblem(403, 'No tienes permiso para este cambio.', 'forbidden');
        }
        $model = $flow->transition(self::find($admission), $to, $request->safe()->except(['to', 'lock_version']), $request->integer('lock_version'));

        return response()->json(['data' => $this->shapeMany(collect([$model->load(['patient:id,name,code', 'client:id,full_name'])]), [])[0]]);
    }

    /** Se resuelve aquí (no por enlace de ruta) porque el enlace corre antes de saber la clínica activa. */
    public static function find(string $id): Admission
    {
        return Admission::query()->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private static function vital(VitalSign $sign, ClinicTime $clock): array
    {
        return [
            'id' => $sign->id, 'time' => $clock->local($sign->measured_at)->format('H:i'),
            'weight_kg' => $sign->weight_kg, 'temperature_c' => $sign->temperature_c, 'heart_rate' => $sign->heart_rate,
            'respiratory_rate' => $sign->respiratory_rate, 'bp_systolic' => $sign->bp_systolic, 'bp_diastolic' => $sign->bp_diastolic,
            'spo2' => $sign->spo2, 'note' => $sign->note,
            'measured_by' => $sign->measured_by === null ? null : User::query()->whereKey($sign->measured_by)->value('name'),
        ];
    }

    /**
     * @param  Collection<int, Admission>  $items
     * @param  array<string, string>  $levels
     * @return list<array<string, mixed>>
     */
    private function shapeMany(Collection $items, array $levels): array
    {
        $ids = $items->pluck('id')->all();
        $rows = TriageAssessment::query()->whereIn('admission_id', $ids)->orderBy('assessed_at')->get(['admission_id', 'flags'])->groupBy('admission_id');
        $triaged = $rows->map(fn (Collection $group): bool => true)->all();
        // Las banderas clínicas solo las ve quien hace triaje.
        $flags = Auth::user()?->can('admission.triage.perform') === true ? $rows->map(fn (Collection $group) => $group->last()->flags ?? [])->all() : [];
        $appointments = Appointment::query()->whereIn('id', $items->pluck('appointment_id')->filter()->all())->pluck('code', 'id');
        $staff = Staff::query()->whereIn('id', $items->pluck('staff_id')->filter()->unique()->all())->pluck('full_name', 'id');
        $now = CarbonImmutable::now();

        return $items->map(function (Admission $admission) use ($levels, $triaged, $flags, $appointments, $staff, $now): array {
            $until = $admission->ended_at ?? $admission->care_started_at ?? $now;

            return [
                'id' => $admission->id, 'code' => $admission->code,
                'status' => $admission->status->value, 'status_label' => $admission->status->label(),
                'allowed_next' => array_map(fn (AdmissionStatus $next): array => ['value' => $next->value, 'label' => $next->label()], $admission->status->allowedTransitions()),
                'priority' => $admission->priority->value, 'priority_label' => $admission->priority->label(),
                'patient' => ['id' => $admission->patient_id, 'name' => $admission->patient?->name, 'code' => $admission->patient?->code, 'alert_level' => $levels[$admission->patient_id] ?? null],
                'client' => ['id' => $admission->client_id, 'name' => $admission->client?->full_name],
                'appointment' => $admission->appointment_id === null ? null : ['id' => $admission->appointment_id, 'code' => $appointments[$admission->appointment_id] ?? null],
                'staff' => $admission->staff_id === null ? null : ['id' => $admission->staff_id, 'name' => $staff[$admission->staff_id] ?? null],
                'visit_reason' => $admission->visit_reason,
                'destination' => $admission->destination?->value, 'destination_label' => $admission->destination?->label(), 'destination_note' => $admission->destination_note,
                'status_reason' => $admission->status_reason,
                'triaged' => $triaged[$admission->id] ?? false,
                'flags' => $flags[$admission->id] ?? [],
                'arrived_at' => $admission->arrived_at->toIso8601String(),
                'arrived_time' => $this->clock->local($admission->arrived_at)->format('H:i'),
                'waiting_minutes' => max(0, (int) $admission->arrived_at->diffInMinutes($until)),
                'lock_version' => $admission->lock_version,
            ];
        })->all();
    }
}
