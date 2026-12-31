<?php

namespace App\Modules\Preventive\Http\Controllers;

use App\Core\Audit\AccessLogger;
use App\Core\Messaging\MessageStatus;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Tenancy\TenantContext;
use App\Modules\Clients\Models\ClientContact;
use App\Modules\Patients\Application\BackgroundVocabulary;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Preventive\Application\PreventiveCard;
use App\Modules\Preventive\Application\PreventiveFlow;
use App\Modules\Preventive\Application\PreventiveReminders;
use App\Modules\Preventive\Domain\PreventiveKind;
use App\Modules\Preventive\Http\Requests\ApplicationRequest;
use App\Modules\Preventive\Models\PreventiveApplication;
use App\Modules\Preventive\Models\PreventiveReaction;
use App\Modules\Preventive\Models\PreventiveSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RecordController
{
    public function __construct(private readonly PreventiveFlow $flow, private readonly AccessLogger $access) {}

    public function show(string $patient): JsonResponse
    {
        $row = Patient::query()->findOrFail($patient);
        $this->access->record('view', 'patient_preventive', $row->id);
        $applications = PreventiveApplication::query()->with('professional')->where('patient_id', $row->id)->orderByDesc('applied_on')->orderByDesc('id')->limit(200)->get();
        $reactions = PreventiveReaction::query()->where('patient_id', $row->id)->orderByDesc('occurred_on')->get()->groupBy('application_id');
        $pending = PreventiveSchedule::query()->with('product')->where('patient_id', $row->id)->where('status', 'pending')->orderBy('due_on')->get();

        return response()->json(['data' => [
            'patient' => ['id' => $row->id, 'name' => $row->name, 'code' => $row->code, 'species' => $row->species, 'deceased' => $row->isDeceased()],
            'applications' => $applications->map(fn (PreventiveApplication $application): array => [
                ...$this->shape($application),
                'reactions' => $reactions->get($application->id, collect())->map(fn (PreventiveReaction $reaction): array => [
                    'id' => $reaction->id, 'severity' => $reaction->severity, 'description' => $reaction->description,
                    'management' => $reaction->management, 'occurred_on' => $reaction->occurred_on->toDateString(),
                ])->values()->all(),
            ])->all(),
            'schedules' => $pending->map(fn (PreventiveSchedule $schedule): array => $this->schedule($schedule))->all(),
        ]]);
    }

    /** Refuerzos pendientes y vencidos de la sede activa, con a quién llamar. */
    public function due(Request $request, TenantContext $tenant): JsonResponse
    {
        $data = $request->validate(['days' => ['sometimes', 'integer', 'between:0,365']]);
        $today = $this->flow->today();
        $rows = PreventiveSchedule::query()->with(['product', 'patient'])
            ->where('status', 'pending')
            ->when($tenant->branchId() !== null, fn ($query) => $query->where('branch_id', $tenant->branchId()))
            ->where('due_on', '<=', $today->addDays((int) ($data['days'] ?? 30))->toDateString())
            // A la familia de una mascota fallecida no se la llama (R1).
            ->whereHas('patient', fn ($query) => $query->where('status', Patient::STATUS_ACTIVE))
            ->orderBy('due_on')->limit(300)->get();

        $owners = PatientOwner::query()->with('client')->whereIn('patient_id', $rows->pluck('patient_id')->all())->where('is_primary', true)->get()->keyBy('patient_id');
        $phones = ClientContact::query()->whereIn('client_id', $owners->pluck('client_id')->all())->whereIn('type', ['mobile', 'phone', 'whatsapp'])
            ->orderByDesc('is_primary')->orderBy('created_at')->get()->groupBy('client_id');

        $key = fn (PreventiveSchedule $row): string => PreventiveReminders::key($row->patient_id, $row->due_on->toDateString());
        $reminders = OutboundMessage::query()->whereIn('idempotency_key', $rows->map($key)->all())->get()->keyBy('idempotency_key');

        return response()->json(['data' => $rows->map(function (PreventiveSchedule $schedule) use ($owners, $phones, $today, $reminders, $key): array {
            $owner = $owners->get($schedule->patient_id);

            return [
                ...$this->schedule($schedule),
                'overdue' => $schedule->due_on->toDateString() < $today->toDateString(),
                'patient' => ['id' => $schedule->patient_id, 'name' => $schedule->patient?->name, 'code' => $schedule->patient?->code],
                'reminder' => $this->reminder($reminders->get($key($schedule))),
                'owner' => $owner === null ? null : ['name' => $owner->client?->full_name, 'phone' => $phones->get($owner->client_id)?->first()?->value],
            ];
        })->all()]);
    }

    public function apply(ApplicationRequest $request): JsonResponse
    {
        $application = $this->flow->apply($request->validated(), (string) Auth::id());

        return response()->json(['data' => $this->shape($application->load('professional'))], 201);
    }

    public function void(Request $request, string $application): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']], ['reason.required' => 'Indica el motivo.']);
        $row = PreventiveApplication::query()->findOrFail($application);
        $this->flow->void($row, $data['reason'], (string) Auth::id());

        return response()->json(['data' => $this->shape($row->refresh()->load('professional'))]);
    }

    public function react(Request $request, string $application): JsonResponse
    {
        $row = PreventiveApplication::query()->whereNull('voided_at')->findOrFail($application);
        $data = $request->validate([
            'severity' => ['required', Rule::in(BackgroundVocabulary::SEVERITIES)],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
            'management' => ['nullable', 'string', 'max:1000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$row->applied_on->toDateString(), 'before_or_equal:'.$this->flow->today()->toDateString()],
        ], [
            'severity.required' => 'Indica la gravedad.',
            'description.required' => 'Describe lo que le pasó.',
            'occurred_on.after_or_equal' => 'La reacción no puede ser anterior a la aplicación.',
        ]);
        $reaction = PreventiveReaction::query()->create([...$data, 'patient_id' => $row->patient_id, 'application_id' => $row->id, 'recorded_by' => Auth::id()]);

        return response()->json(['data' => ['id' => $reaction->id]], 201);
    }

    public function confirm(Request $request, string $schedule): JsonResponse
    {
        $data = $request->validate(['due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->flow->today()->toDateString()], 'reason' => ['nullable', 'string', 'max:200']], ['due_on.after_or_equal' => 'La fecha no puede ser pasada.']);
        $row = $this->flow->confirm(PreventiveSchedule::query()->findOrFail($schedule), $data['due_on'], $data['reason'] ?? null, (string) Auth::id());

        return response()->json(['data' => $this->schedule($row->load('product'))]);
    }

    public function cancel(Request $request, string $schedule): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']], ['reason.required' => 'Indica el motivo.']);
        $this->flow->cancel(PreventiveSchedule::query()->findOrFail($schedule), $data['reason'], (string) Auth::id());

        return response()->json(['data' => ['id' => $schedule]]);
    }

    /** Carné de vacunación y desparasitación en PDF. */
    public function card(string $patient, PreventiveCard $card): Response
    {
        $row = Patient::query()->findOrFail($patient);
        $contents = $card->render($row);
        $this->access->record(AccessLogger::DOWNLOAD, 'patient_preventive', $row->id);

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="carne-'.$row->code.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Qué pasó con el aviso automático al tutor, en palabras para quien tiene que decidir si llama.
     *
     * @return array{status: string, label: string}|null
     */
    private function reminder(?OutboundMessage $message): ?array
    {
        if ($message === null) {
            return null;
        }
        $label = match (true) {
            $message->status === MessageStatus::Sent => 'Avisado por correo',
            $message->status === MessageStatus::Queued => 'Aviso por enviar',
            $message->status === MessageStatus::Failed => 'El aviso no salió: llamar',
            $message->suppression_reason === 'no_email' => 'Sin correo: llamar',
            $message->suppression_reason === 'client_opt_out' => 'No acepta avisos',
            default => 'No se avisó',
        };

        return ['status' => $message->status->value, 'label' => $label];
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(PreventiveApplication $application): array
    {
        return [
            'id' => $application->id, 'product_id' => $application->product_id, 'product_name' => $application->product_name,
            'kind' => $application->kind, 'kind_label' => PreventiveKind::LABELS[$application->kind] ?? $application->kind,
            'applied_on' => $application->applied_on->toDateString(), 'dose_number' => $application->dose_number, 'dose' => $application->dose,
            'route' => $application->route, 'site' => $application->site, 'lot' => $application->lot, 'expires_on' => $application->expires_on?->toDateString(),
            'weight_kg' => $application->weight_kg, 'is_external' => $application->is_external, 'professional' => $application->professional?->name,
            'notes' => $application->notes, 'voided' => $application->voided_at !== null, 'void_reason' => $application->void_reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function schedule(PreventiveSchedule $schedule): array
    {
        return [
            'id' => $schedule->id, 'product_id' => $schedule->product_id, 'product_name' => $schedule->product?->name,
            'due_on' => $schedule->due_on->toDateString(), 'confirmed' => $schedule->confirmed_at !== null, 'reason' => $schedule->reason,
        ];
    }
}
