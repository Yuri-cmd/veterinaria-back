<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Core\Http\ApiProblem;
use App\Http\Controllers\Controller;
use App\Modules\Patients\Application\Actions\RegisterPatientDeath;
use App\Modules\Patients\Application\Actions\SavePatient;
use App\Modules\Patients\Application\PatientAlerts;
use App\Modules\Patients\Application\PatientEmergencySummary;
use App\Modules\Patients\Application\PatientSearch;
use App\Modules\Patients\Http\Requests\AddWeightRequest;
use App\Modules\Patients\Http\Requests\RegisterDeathRequest;
use App\Modules\Patients\Http\Requests\ReverseDeathRequest;
use App\Modules\Patients\Http\Requests\StorePatientRequest;
use App\Modules\Patients\Http\Requests\StoreProvisionalPatientRequest;
use App\Modules\Patients\Http\Requests\UpdatePatientRequest;
use App\Modules\Patients\Http\Resources\PatientResource;
use App\Modules\Patients\Http\Resources\PatientSummaryResource;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientWeight;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

class PatientController extends Controller
{
    /** Lista y búsqueda (`q`): nombre, código, microchip o titular. Activos por defecto; `status=inactive|deceased|all`. */
    public function index(Request $request, PatientSearch $search, PatientAlerts $alerts): AnonymousResourceCollection
    {
        $perPage = min(max($request->integer('per_page', 25), 1), 50);
        $status = in_array($request->query('status'), ['inactive', 'deceased', 'all'], true) ? (string) $request->query('status') : 'active';

        $page = $search->query($request->string('q')->toString(), $status)->simplePaginate($perPage)->withQueryString();
        // Una sola consulta por origen para marcar la lista con la alerta más importante de cada paciente.
        $levels = $alerts->levels($page->pluck('id')->all(), $request->user()?->can('patients.background.view') === true);
        $page->getCollection()->each(fn (Patient $patient) => $patient->setAttribute('alert_level', $levels[$patient->id] ?? null));

        return PatientSummaryResource::collection($page);
    }

    public function show(string $patient, AccessLogger $access): PatientResource
    {
        $model = self::find($patient)->load(['owners.client', 'weights']);
        $access->record(AccessLogger::VIEW, 'patient', $model->id);

        return new PatientResource($model);
    }

    /** Resumen de emergencia: identidad, titular a quien llamar, alertas, alergias y condiciones crónicas. Cada consulta queda en el registro de accesos. */
    public function emergencySummary(string $patient, PatientEmergencySummary $summary, AccessLogger $access, Request $request): JsonResponse
    {
        $model = self::find($patient);
        $user = $request->user();
        $access->record(AccessLogger::VIEW, 'patient_emergency_summary', $model->id);

        return response()->json(['data' => $summary->for($model, $user?->can('patients.background.view') === true, $user?->can('clients.client.view') === true)]);
    }

    public function store(StorePatientRequest $request, SavePatient $save): JsonResponse
    {
        return (new PatientResource($save->create($request->validated())))->response()->setStatusCode(201);
    }

    /** Emergencia sin titular conocido: paciente provisional con datos mínimos. */
    public function storeProvisional(StoreProvisionalPatientRequest $request, SavePatient $save): JsonResponse
    {
        return (new PatientResource($save->createProvisional($request->validated())))->response()->setStatusCode(201);
    }

    public function update(UpdatePatientRequest $request, string $patient, SavePatient $save): PatientResource
    {
        $model = self::find($patient);

        return new PatientResource($save->update($model, $request->safe()->except('lock_version'), $request->integer('lock_version')));
    }

    /** Agrega un pesaje; no se edita ni se borra (un error se corrige con otro pesaje). */
    public function addWeight(AddWeightRequest $request, string $patient): PatientResource
    {
        $model = self::find($patient);
        if ($model->isDeceased()) {
            throw new ApiProblem(409, 'El paciente está registrado como fallecido.', 'patient_deceased');
        }
        $when = $request->filled('measured_at') ? CarbonImmutable::parse($request->string('measured_at')->toString()) : CarbonImmutable::now();
        if ($when->isFuture()) {
            throw new ApiProblem(422, 'La fecha del pesaje no puede ser futura.', 'invalid_weight_date');
        }

        PatientWeight::query()->create([
            'patient_id' => $model->id,
            'weight_kg' => $request->input('weight_kg'),
            'measured_at' => $when,
            'recorded_by' => Auth::id(),
            'note' => $request->filled('note') ? trim($request->string('note')->toString()) : null,
        ]);

        return new PatientResource($model->load(['owners.client', 'weights']));
    }

    public function registerDeath(RegisterDeathRequest $request, string $patient, RegisterPatientDeath $death): PatientResource
    {
        /** @var array{deceased_at: string, death_type: string, death_cause?: string|null, death_place?: string|null} $data */
        $data = $request->safe()->except('lock_version');

        return new PatientResource($death->register(self::find($patient), $data, $request->integer('lock_version')));
    }

    public function reverseDeath(ReverseDeathRequest $request, string $patient, RegisterPatientDeath $death): PatientResource
    {
        return new PatientResource($death->reverse(self::find($patient), $request->string('reason')->toString(), $request->integer('lock_version')));
    }

    /** Se resuelve aquí y no con el enlace automático de rutas, que corre antes de fijar la clínica activa. */
    public static function find(string $id): Patient
    {
        return Patient::query()->whereKey($id)->firstOrFail();
    }
}
