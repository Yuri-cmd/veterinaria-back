<?php

namespace App\Modules\Clients\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Clients\Application\Actions\SaveClient;
use App\Modules\Clients\Application\ClientHistory;
use App\Modules\Clients\Application\ClientNormalizer;
use App\Modules\Clients\Application\ClientSearch;
use App\Modules\Clients\Application\DuplicateFinder;
use App\Modules\Clients\Http\Requests\DuplicateCheckRequest;
use App\Modules\Clients\Http\Requests\StoreClientRequest;
use App\Modules\Clients\Http\Requests\UpdateClientRequest;
use App\Modules\Clients\Http\Resources\ClientResource;
use App\Modules\Clients\Http\Resources\ClientSummaryResource;
use App\Modules\Clients\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ClientController extends Controller
{
    /** Lista y búsqueda unificada (`q`): activos por defecto; `status=inactive|all` para los demás. */
    public function index(Request $request, ClientSearch $search): AnonymousResourceCollection
    {
        $perPage = min(max($request->integer('per_page', 25), 1), 50);
        $status = in_array($request->query('status'), ['inactive', 'all'], true) ? (string) $request->query('status') : 'active';

        return ClientSummaryResource::collection($search->query($request->string('q')->toString(), $status)->simplePaginate($perPage)->withQueryString());
    }

    public function show(string $client, AccessLogger $access): ClientResource
    {
        $model = self::find($client)->load(['contacts', 'addresses']);
        $access->record(AccessLogger::VIEW, 'client', $model->id);

        return new ClientResource($model);
    }

    /**
     * Historial del cliente. Cada bloque exige el permiso de su módulo: quien solo ve clientes recibe `null` en lo demás.
     */
    public function history(Request $request, string $client, ClientHistory $history, AccessLogger $access): JsonResponse
    {
        $model = self::find($client);
        $user = $request->user();
        $access->record(AccessLogger::VIEW, 'client', $model->id, 'history');

        return response()->json(['data' => [
            'pets' => $user?->can('patients.patient.view') ? $history->pets($model) : null,
            'appointments' => $user?->can('scheduling.appointment.view') ? $history->appointments($model) : null,
            'communications' => $history->communications($model),
            'consents' => $history->consents($model),
            'privacy_requests' => $user?->can('privacy.request.view') ? $history->privacyRequests($model) : null,
        ]]);
    }

    public function store(StoreClientRequest $request, SaveClient $save): JsonResponse
    {
        $client = $save->create($request->safe()->except('acknowledge_duplicates'), $request->boolean('acknowledge_duplicates'));

        return (new ClientResource($client))->response()->setStatusCode(201);
    }

    public function update(UpdateClientRequest $request, string $client, SaveClient $save): ClientResource
    {
        $model = self::find($client)->load('contacts');

        return new ClientResource($save->update($model, $request->safe()->except('lock_version'), $request->integer('lock_version')));
    }

    /** Antes de crear: ¿hay alguien que podría ser el mismo cliente? Devuelve hasta 5 coincidencias con su motivo. */
    public function duplicates(DuplicateCheckRequest $request, DuplicateFinder $finder): JsonResponse
    {
        $contacts = [];
        foreach ((array) $request->input('contacts', []) as $contact) {
            $value = (string) ($contact['value'] ?? '');
            $normalized = ($contact['type'] ?? '') === 'email' ? ClientNormalizer::email($value) : ClientNormalizer::phone($value);
            if ($normalized !== null && $normalized !== '') {
                $contacts[] = $normalized;
            }
        }
        $type = (string) $request->input('document_type', '');
        $number = ClientNormalizer::document((string) $request->input('document_number', ''));

        return response()->json(['data' => $finder->find($type, $number, $request->string('full_name')->toString(), $contacts, $request->input('ignore_id'))]);
    }

    /** Se resuelve aquí y no con el enlace automático de rutas, que corre antes de fijar la clínica activa. */
    public static function find(string $id): Client
    {
        return Client::query()->whereKey($id)->firstOrFail();
    }
}
