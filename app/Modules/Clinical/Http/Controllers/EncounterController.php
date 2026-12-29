<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Clinical\Application\EncounterFlow;
use App\Modules\Clinical\Domain\EncounterForm;
use App\Modules\Clinical\Domain\EncounterStatus;
use App\Modules\Clinical\Http\Requests\AddendumRequest;
use App\Modules\Clinical\Http\Requests\CloseEncounterRequest;
use App\Modules\Clinical\Http\Requests\EncounterVitalsRequest;
use App\Modules\Clinical\Http\Requests\LockedRequest;
use App\Modules\Clinical\Http\Requests\OpenEncounterRequest;
use App\Modules\Clinical\Http\Requests\SaveEncounterRequest;
use App\Modules\Clinical\Http\Resources\EncounterResource;
use App\Modules\Clinical\Models\Encounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Consulta clínica: formulario, apertura, borrador, cierre y adendas. */
class EncounterController extends Controller
{
    public function form(): JsonResponse
    {
        return response()->json(['data' => EncounterForm::describe()]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['patient_id' => ['nullable', 'string'], 'status' => ['nullable', 'in:draft,closed']]);

        $items = Encounter::query()->with(['patient:id,name,code', 'client:id,full_name', 'staff:id,full_name'])
            ->when($request->filled('patient_id'), fn ($query) => $query->where('patient_id', (string) $request->query('patient_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', EncounterStatus::from((string) $request->query('status'))))
            ->orderByDesc('occurred_at')->limit(100)->get();

        return response()->json(['data' => $items->map(EncounterResource::summary(...))->all()]);
    }

    public function show(string $encounter, AccessLogger $access): JsonResponse
    {
        $model = self::find($encounter)->load(Encounter::DETAIL_RELATIONS);
        $access->record(AccessLogger::VIEW, 'clinical_encounter', $model->id);

        return response()->json(['data' => EncounterResource::detail($model)]);
    }

    public function store(OpenEncounterRequest $request, EncounterFlow $flow): JsonResponse
    {
        $encounter = $flow->open($request->validated());

        return response()->json(['data' => EncounterResource::detail($encounter)], $encounter->wasRecentlyCreated ? 201 : 200);
    }

    public function update(SaveEncounterRequest $request, string $encounter, EncounterFlow $flow): JsonResponse
    {
        $canRestricted = Auth::user()?->can('clinical.note.view_restricted') === true;
        $saved = $flow->save(self::find($encounter), $request->safe()->except('lock_version'), $request->integer('lock_version'), $canRestricted);

        return response()->json(['data' => EncounterResource::detail($saved)]);
    }

    public function allNormal(LockedRequest $request, string $encounter, EncounterFlow $flow): JsonResponse
    {
        return response()->json(['data' => EncounterResource::detail($flow->markAllNormal(self::find($encounter), $request->integer('lock_version')))]);
    }

    public function copyPrevious(LockedRequest $request, string $encounter, EncounterFlow $flow): JsonResponse
    {
        return response()->json(['data' => EncounterResource::detail($flow->copyPrevious(self::find($encounter), $request->integer('lock_version')))]);
    }

    public function close(CloseEncounterRequest $request, string $encounter, EncounterFlow $flow): JsonResponse
    {
        $closed = $flow->close(self::find($encounter), (string) $request->string('closing_summary'), $request->integer('lock_version'));

        return response()->json(['data' => EncounterResource::detail($closed)]);
    }

    public function addendum(AddendumRequest $request, string $encounter, EncounterFlow $flow): JsonResponse
    {
        $model = self::find($encounter);
        $flow->addAddendum($model, $request->validated());

        return response()->json(['data' => EncounterResource::detail($model->refresh()->load(Encounter::DETAIL_RELATIONS))], 201);
    }

    public function vitals(EncounterVitalsRequest $request, string $encounter, EncounterFlow $flow): JsonResponse
    {
        $model = self::find($encounter);
        $flow->recordVitals($model, $request->validated());

        return response()->json(['data' => EncounterResource::detail($model->refresh()->load(Encounter::DETAIL_RELATIONS))], 201);
    }

    public static function find(string $id): Encounter
    {
        return Encounter::query()->whereKey($id)->firstOrFail();
    }
}
