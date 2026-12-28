<?php

namespace App\Modules\Privacy\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Core\Sequences\Sequences;
use App\Core\States\StateMachine;
use App\Core\Tasks\Assignee;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Core\Tenancy\TenantContext;
use App\Modules\Clients\Models\Client;
use App\Modules\Privacy\Domain\BusinessDays;
use App\Modules\Privacy\Domain\PrivacyRequestStatus;
use App\Modules\Privacy\Domain\PrivacyRequestType;
use App\Modules\Privacy\Models\PrivacyRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registrar y resolver solicitudes de datos personales (ARCO). Registrar calcula el plazo y abre la tarea de atenderla;
 * resolver (o retirar) la cierra. Atender no ejecuta el cambio en los datos: lo decide y lo hace quien administra.
 */
class SavePrivacyRequest
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly Sequences $sequences,
        private readonly StateMachine $states,
        private readonly Tasks $tasks,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?string $userId): PrivacyRequest
    {
        $client = Client::query()->whereKey((string) $data['client_id'])->first()
            ?? throw ValidationException::withMessages(['client_id' => ['No encontramos a ese cliente.']]);
        $type = PrivacyRequestType::from((string) $data['type']);
        $receivedOn = CarbonImmutable::parse((string) $data['received_on'])->startOfDay();
        if ($receivedOn->greaterThan($this->today())) {
            throw ValidationException::withMessages(['received_on' => ['La fecha de recepción no puede ser futura.']]);
        }

        return DB::transaction(function () use ($data, $client, $type, $receivedOn, $userId): PrivacyRequest {
            $request = new PrivacyRequest([
                'client_id' => $client->id,
                'code' => $this->sequences->next('privacy_request', null, true)->formatted('SOL'),
                'type' => $type,
                'channel' => (string) $data['channel'],
                'received_on' => $receivedOn,
                'due_on' => BusinessDays::add($receivedOn, $type->termDays()),
                'requester_name' => $data['requester_name'] ?? null,
                'detail' => (string) $data['detail'],
                'identity_check' => (string) $data['identity_check'],
                'status' => PrivacyRequestStatus::Received,
                'created_by' => $userId,
            ]);
            $request->save();

            $this->tasks->open(
                'privacy.request',
                sprintf('Atender la solicitud de datos %s (%s)', $request->code, $this->shortLabel($type)),
                Assignee::role((string) config('privacy.task_role')),
                $request,
                priority: TaskPriority::High,
                dueAt: $request->due_on,
                description: "El cliente {$client->full_name} pidió ejercer un derecho sobre sus datos personales. Debe responderse antes del {$request->due_on->format('d/m/Y')}.",
                dedupeKey: "privacy:{$request->id}",
                createdBy: $userId,
            );
            $this->audit->record('privacy.request_created', $request->getMorphClass(), $request->id, null, [
                'client_id' => $client->id, 'type' => $type->value, 'channel' => $request->channel, 'due_on' => $request->due_on->toDateString(), 'identity_check' => $request->identity_check,
            ]);

            return $request;
        });
    }

    /** Pasa la solicitud a revisión, la atiende, la rechaza o la da por retirada. Atender y rechazar exigen dejar por escrito el motivo. */
    public function transition(PrivacyRequest $request, PrivacyRequestStatus $to, ?string $resolution, int $lockVersion, ?string $userId): PrivacyRequest
    {
        $resolution = $resolution === null ? null : trim($resolution);
        if ($to->needsResolution() && ($resolution === null || mb_strlen($resolution) < 10)) {
            throw ValidationException::withMessages(['resolution' => [$to === PrivacyRequestStatus::Fulfilled ? 'Cuenta qué se hizo (al menos 10 letras).' : 'Explica por qué se rechaza (al menos 10 letras).']]);
        }
        if (! $request->status->isOpen()) {
            throw new ApiProblem(409, 'Esta solicitud ya está cerrada.', 'invalid_state');
        }

        DB::transaction(function () use ($request, $to, $resolution, $lockVersion, $userId): void {
            if (! $to->isOpen()) {
                $request->resolution = $resolution;
                $request->resolved_at = CarbonImmutable::now();
                $request->resolved_by = $userId;
            }
            $this->states->transition($request, 'status', $to, null, $lockVersion);
            if (! $to->isOpen()) {
                $this->tasks->resolveByKey("privacy:{$request->id}", $userId);
            }
        });

        return $request->refresh();
    }

    private function shortLabel(PrivacyRequestType $type): string
    {
        return match ($type) {
            PrivacyRequestType::Access => 'acceso',
            PrivacyRequestType::Rectification => 'rectificación',
            PrivacyRequestType::Cancellation => 'cancelación',
            PrivacyRequestType::Opposition => 'oposición',
        };
    }

    /** «Hoy» según la zona horaria de la clínica, como fecha (sin hora). */
    public function today(): CarbonImmutable
    {
        $timezone = DB::table('organizations')->where('id', $this->tenant->organizationId())->value('timezone');

        return CarbonImmutable::parse(CarbonImmutable::now(is_string($timezone) ? $timezone : 'UTC')->toDateString());
    }
}
