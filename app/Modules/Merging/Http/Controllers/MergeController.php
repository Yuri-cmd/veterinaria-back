<?php

namespace App\Modules\Merging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Merging\Application\MergeRecords;
use App\Modules\Merging\Http\Requests\MergeRequest;
use App\Modules\Merging\Http\Resources\MergeLogResource;
use App\Modules\Merging\Models\MergeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Fusión de clientes y de pacientes, con su historial y la posibilidad de deshacerla (R9). */
class MergeController extends Controller
{
    public function mergeClients(MergeRequest $request, string $client, MergeRecords $merge): JsonResponse
    {
        $log = $merge->mergeClients($client, $request->string('source_id')->toString(), $request->string('reason')->toString());

        return (new MergeLogResource($log))->response()->setStatusCode(201);
    }

    public function mergePatients(MergeRequest $request, string $patient, MergeRecords $merge): JsonResponse
    {
        $log = $merge->mergePatients($patient, $request->string('source_id')->toString(), $request->string('reason')->toString());

        return (new MergeLogResource($log))->response()->setStatusCode(201);
    }

    /** Fusiones en las que participó un registro, como el que sobrevive o como el fusionado. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $entity = $request->query('entity') === MergeLog::PATIENT ? MergeLog::PATIENT : MergeLog::CLIENT;
        Gate::authorize(self::permissionFor($entity));
        $record = $request->string('record')->toString();

        return MergeLogResource::collection(
            MergeLog::query()->where('entity', $entity)
                ->when($record !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('survivor_id', $record)->orWhere('merged_id', $record)))
                ->latest('created_at')->limit(50)->get(),
        );
    }

    public function undo(string $merge, MergeRecords $records): MergeLogResource
    {
        $log = MergeLog::query()->whereKey($merge)->firstOrFail();
        Gate::authorize(self::permissionFor($log->entity));

        return new MergeLogResource($records->undo($log->id));
    }

    private static function permissionFor(string $entity): string
    {
        return $entity === MergeLog::PATIENT ? 'patients.patient.merge' : 'clients.client.merge';
    }
}
