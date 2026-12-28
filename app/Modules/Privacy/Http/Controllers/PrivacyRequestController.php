<?php

namespace App\Modules\Privacy\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Http\Controllers\Controller;
use App\Modules\Privacy\Application\Actions\SavePrivacyRequest;
use App\Modules\Privacy\Domain\PrivacyRequestStatus;
use App\Modules\Privacy\Domain\PrivacyRequestType;
use App\Modules\Privacy\Http\Requests\StorePrivacyRequestRequest;
use App\Modules\Privacy\Http\Requests\TransitionPrivacyRequestRequest;
use App\Modules\Privacy\Http\Resources\PrivacyRequestResource;
use App\Modules\Privacy\Models\PrivacyRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PrivacyRequestController extends Controller
{
    /** Tipos de derecho, con el plazo en días hábiles de cada uno, para armar el formulario. */
    public function types(): JsonResponse
    {
        return response()->json(['data' => array_map(
            fn (PrivacyRequestType $type): array => ['code' => $type->value, 'name' => $type->label(), 'term_days' => $type->termDays()],
            PrivacyRequestType::cases(),
        )]);
    }

    /** Lista: las abiertas primero y por plazo más cercano. `state=open|closed|all`, `client_id` y `overdue=1` filtran. */
    public function index(Request $request, SavePrivacyRequest $save): AnonymousResourceCollection
    {
        $state = (string) $request->query('state', 'open');
        $query = PrivacyRequest::query()->with(['client:id,full_name,document_number', 'resolver:id,name']);
        match ($state) {
            'closed' => $query->whereNotIn('status', PrivacyRequestStatus::openValues())->orderByDesc('resolved_at'),
            'all' => $query->orderByRaw("FIELD(status, 'received', 'in_review') DESC")->orderBy('due_on'),
            default => $query->whereIn('status', PrivacyRequestStatus::openValues())->orderBy('due_on'),
        };
        if ($request->filled('client_id')) {
            $query->where('client_id', (string) $request->query('client_id'));
        }
        PrivacyRequestResource::$today = $save->today();

        return PrivacyRequestResource::collection($query->simplePaginate(min(max($request->integer('per_page', 25), 1), 50))->withQueryString());
    }

    public function show(string $privacyRequest, SavePrivacyRequest $save, AccessLogger $access): PrivacyRequestResource
    {
        $model = self::find($privacyRequest);
        $access->record(AccessLogger::VIEW, 'privacy_request', $model->id);
        PrivacyRequestResource::$today = $save->today();

        return new PrivacyRequestResource($model);
    }

    public function store(StorePrivacyRequestRequest $request, SavePrivacyRequest $save): JsonResponse
    {
        $created = $save->create($request->validated(), $request->user()?->id);
        PrivacyRequestResource::$today = $save->today();

        return (new PrivacyRequestResource($created->load(['client:id,full_name,document_number', 'resolver:id,name'])))->response()->setStatusCode(201);
    }

    public function transition(TransitionPrivacyRequestRequest $request, string $privacyRequest, SavePrivacyRequest $save): PrivacyRequestResource
    {
        $updated = $save->transition(
            self::find($privacyRequest),
            PrivacyRequestStatus::from((string) $request->validated('to')),
            $request->validated('resolution'),
            $request->integer('lock_version'),
            $request->user()?->id,
        );
        PrivacyRequestResource::$today = $save->today();

        return new PrivacyRequestResource($updated->load(['client:id,full_name,document_number', 'resolver:id,name']));
    }

    private static function find(string $id): PrivacyRequest
    {
        return PrivacyRequest::query()->with(['client:id,full_name,document_number', 'resolver:id,name'])->whereKey($id)->firstOrFail();
    }
}
