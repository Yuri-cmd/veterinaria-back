<?php

namespace App\Modules\FollowUps\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Core\Catalogs\Catalogs;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Tenancy\TenantContext;
use App\Modules\FollowUps\Application\FollowUpFlow;
use App\Modules\FollowUps\Application\FollowUpMessages;
use App\Modules\FollowUps\Domain\FollowUpVocabulary;
use App\Modules\FollowUps\Http\Requests\FollowUpEventRequest;
use App\Modules\FollowUps\Http\Requests\FollowUpRequest;
use App\Modules\FollowUps\Models\FollowUp;
use App\Modules\FollowUps\Models\FollowUpEvent;
use App\Modules\Patients\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class FollowUpController
{
    public function __construct(private readonly FollowUpFlow $flow, private readonly Catalogs $catalogs, private readonly AccessLogger $access, private readonly FollowUpMessages $messages) {}

    /** Pendientes de la sede (los vencidos primero) o cerrados; con `patient_id`, los de ese paciente en cualquier sede. */
    public function index(Request $request, TenantContext $tenant): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', Rule::in(['pending', 'closed'])], 'patient_id' => ['sometimes', 'string']]);
        $closed = ($data['status'] ?? 'pending') === 'closed';
        $patientId = $data['patient_id'] ?? null;
        if ($patientId !== null) {
            Patient::query()->findOrFail($patientId);
        }

        $rows = FollowUp::query()->with(['patient', 'assignee'])
            ->when($closed, fn ($query) => $query->where('status', '!=', 'pending')->latest('closed_at'), fn ($query) => $query->where('status', 'pending')->orderBy('due_on'))
            ->when($patientId !== null, fn ($query) => $query->where('patient_id', $patientId))
            ->when($patientId === null && $tenant->branchId() !== null, fn ($query) => $query->where('branch_id', $tenant->branchId()))
            // A la familia de una mascota fallecida no se la llama (R1).
            ->when($patientId === null && ! $closed, fn ($query) => $query->whereHas('patient', fn ($inner) => $inner->where('status', Patient::STATUS_ACTIVE)))
            ->limit(300)->get();

        return response()->json(['data' => $rows->map(fn (FollowUp $row): array => $this->shape($row))->all()]);
    }

    public function show(string $followUp): JsonResponse
    {
        $row = FollowUp::query()->with(['patient', 'assignee'])->findOrFail($followUp);
        $this->access->record('view', 'follow_up', $row->id);

        $events = $row->events()->with('author')->get();
        $delivery = OutboundMessage::query()->whereIn('id', $events->pluck('outbound_message_id')->filter()->all())->get()->keyBy('id');

        return response()->json(['data' => [
            ...$this->shape($row),
            'recipient' => $row->patient === null ? null : $this->messages->recipient($row->patient),
            'events' => $events->map(fn (FollowUpEvent $event): array => [
                'delivery' => ($sent = $delivery->get((string) $event->outbound_message_id)) === null ? null : FollowUpMessages::deliveryLabel($sent->status),
                'id' => $event->id, 'kind' => $event->kind, 'channel' => $event->channel, 'reached' => $event->reached,
                'note' => $event->note, 'author' => $event->author?->name, 'created_at' => $event->created_at->toIso8601ZuluString(),
            ])->all(),
        ]]);
    }

    public function store(FollowUpRequest $request): JsonResponse
    {
        $row = $this->flow->create($request->validated(), (string) Auth::id());

        return response()->json(['data' => $this->shape($row->load(['patient', 'assignee']))], 201);
    }

    public function record(FollowUpEventRequest $request, string $followUp): JsonResponse
    {
        $this->flow->record(FollowUp::query()->findOrFail($followUp), $request->validated(), (string) Auth::id());

        return $this->show($followUp);
    }

    public function message(Request $request, string $followUp): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:10', 'max:1000']], ['message.required' => 'Escribe el mensaje.', 'message.min' => 'El mensaje es muy corto.']);
        $this->messages->send(FollowUp::query()->findOrFail($followUp), trim($data['message']), (string) Auth::id());

        return $this->show($followUp);
    }

    public function reschedule(Request $request, string $followUp): JsonResponse
    {
        $data = $request->validate(
            ['due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->flow->today()->toDateString()], 'reason' => ['required', 'string', 'min:5', 'max:200']],
            ['due_on.after_or_equal' => 'La fecha no puede ser pasada.', 'reason.required' => 'Indica el motivo.'],
        );
        $this->flow->reschedule(FollowUp::query()->findOrFail($followUp), $data['due_on'], $data['reason'], (string) Auth::id());

        return $this->show($followUp);
    }

    public function close(Request $request, string $followUp): JsonResponse
    {
        $data = $request->validate(
            ['result' => ['required', Rule::in(array_keys(FollowUpVocabulary::RESULTS))], 'note' => ['required', 'string', 'min:5', 'max:1000']],
            ['result.required' => 'Elige el resultado.', 'note.required' => 'Escribe cómo terminó.'],
        );
        $this->flow->close(FollowUp::query()->findOrFail($followUp), $data['result'], $data['note'], (string) Auth::id());

        return $this->show($followUp);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(FollowUp $row): array
    {
        return [
            'id' => $row->id,
            'patient' => ['id' => $row->patient_id, 'name' => $row->patient?->name, 'code' => $row->patient?->code],
            'type' => $row->type, 'type_label' => $this->catalogs->find('follow_up_type', $row->type)->name ?? $row->type,
            'reason' => $row->reason, 'priority' => $row->priority, 'due_on' => $row->due_on->toDateString(),
            'overdue' => $row->status === 'pending' && $row->due_on->toDateString() < $this->flow->today()->toDateString(),
            'status' => $row->status, 'result' => $row->result, 'result_label' => $row->result === null ? null : FollowUpVocabulary::RESULTS[$row->result] ?? $row->result,
            'assignee' => $row->assignee?->name, 'assignee_role' => $row->assignee_role,
        ];
    }
}
