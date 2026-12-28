<?php

namespace App\Modules\Clients\Application;

use App\Core\Messaging\MessageStatus;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Tenancy\TenantContext;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Application\GuardianAccess;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Privacy\Domain\BusinessDays;
use App\Modules\Privacy\Models\PrivacyRequest;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lo que la clínica ha tenido con un cliente: sus mascotas, citas, avisos enviados y consentimientos. Cada bloque es
 * una lectura corta y acotada (lo más reciente); el detalle completo vive en el módulo dueño de cada dato.
 */
class ClientHistory
{
    private const LIMIT = 20;

    private const CONSENT_FIELDS = [
        'operational_opt_in' => 'Avisos de citas y resultados',
        'marketing_opt_in' => 'Promociones y novedades',
        'preferred_channel' => 'Canal preferido',
    ];

    public function __construct(private readonly TenantContext $tenant, private readonly GuardianAccess $guardians) {}

    /**
     * @return list<array{patient_id: string, name: string, code: string, species: string, status: string, relationship: string, is_primary: bool, link_status: string}>
     */
    public function pets(Client $client): array
    {
        $today = $this->guardians->today();
        $links = PatientOwner::query()->where('client_id', $client->id)->get();
        $patients = Patient::query()->whereIn('id', $links->pluck('patient_id'))->get()->keyBy('id');

        return $links
            ->filter(fn (PatientOwner $link): bool => $patients->has($link->patient_id))
            ->sortByDesc(fn (PatientOwner $link): bool => $link->is_primary)
            ->map(function (PatientOwner $link) use ($patients, $today): array {
                $patient = $patients->get($link->patient_id);
                assert($patient instanceof Patient);

                return [
                    'patient_id' => $patient->id,
                    'name' => $patient->name,
                    'code' => $patient->code,
                    'species' => $patient->species,
                    'status' => $patient->status,
                    'relationship' => $link->relationship,
                    'is_primary' => $link->is_primary,
                    'link_status' => $link->statusOn($today),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Las citas más recientes de sus mascotas a su nombre (la sede y el permiso de agenda ya acotan lo que se ve).
     *
     * @return list<array{id: string, code: string, starts_at: string, status: string, status_label: string, patient: string, service: string|null}>
     */
    public function appointments(Client $client): array
    {
        return Appointment::query()
            ->where('client_id', $client->id)
            ->with(['patient:id,name', 'service:id,name'])
            ->orderByDesc('starts_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Appointment $appointment): array => [
                'id' => $appointment->id,
                'code' => $appointment->code,
                'starts_at' => $appointment->starts_at->toIso8601String(),
                'status' => $appointment->status->value,
                'status_label' => $appointment->status->label(),
                'patient' => $appointment->patient->name ?? '—',
                'service' => $appointment->service->name ?? null,
            ])
            ->all();
    }

    /**
     * Avisos enviados al cliente. No se devuelve el texto: basta saber qué se le avisó, por dónde y si llegó a salir.
     *
     * @return list<array{id: string, template: string, channel: string, status: string, status_label: string, reason: string|null, is_manual: bool, at: string}>
     */
    public function communications(Client $client): array
    {
        return OutboundMessage::query()
            ->where('client_id', $client->id)
            ->latest('created_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (OutboundMessage $message): array => [
                'id' => $message->id,
                'template' => $message->template,
                'channel' => $message->channel->value,
                'status' => $message->status->value,
                'status_label' => $message->status->label(),
                'reason' => $message->status === MessageStatus::Suppressed ? $message->suppression_reason : $message->last_error,
                'is_manual' => $message->is_manual,
                'at' => ($message->sent_at ?? $message->created_at)?->toIso8601String() ?? '',
            ])
            ->all();
    }

    /**
     * Solicitudes de datos personales (ARCO) del cliente, las más recientes primero.
     *
     * @return list<array{id: string, code: string, type_label: string, status: string, status_label: string, due_on: string, overdue: bool}>
     */
    public function privacyRequests(Client $client): array
    {
        $today = CarbonImmutable::parse($this->guardians->today()->toDateString());

        return PrivacyRequest::query()
            ->where('client_id', $client->id)
            ->latest('received_on')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (PrivacyRequest $request): array => [
                'id' => $request->id,
                'code' => $request->code,
                'type_label' => $request->type->label(),
                'status' => $request->status->value,
                'status_label' => $request->status->label(),
                'due_on' => $request->due_on->toDateString(),
                'overdue' => $request->status->isOpen() && BusinessDays::between($today, $request->due_on) < 0,
            ])
            ->all();
    }

    /**
     * Lo que el cliente aceptó hoy y cada vez que cambió, con quién lo registró (sale de la bitácora de auditoría).
     *
     * @return array{current: array{operational_opt_in: bool, marketing_opt_in: bool, marketing_opt_in_at: string|null, preferred_channel: string|null}, changes: list<array{at: string, by: string|null, changes: list<array{field: string, label: string, from: mixed, to: mixed}>}>}
     */
    public function consents(Client $client): array
    {
        $rows = DB::table('audit_logs')
            ->where('organization_id', $this->tenant->organizationId())
            ->where('auditable_type', $client->getMorphClass())
            ->where('auditable_id', $client->id)
            ->whereIn('action', ['created', 'updated'])
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get(['user_id', 'action', 'old_values', 'new_values', 'occurred_at']);
        $names = DB::table('users')->whereIn('id', $rows->pluck('user_id')->filter()->all())->pluck('name', 'id');

        $changes = [];
        foreach ($rows as $row) {
            $old = json_decode((string) $row->old_values, true);
            $new = json_decode((string) $row->new_values, true);
            $old = is_array($old) ? $old : [];
            $new = is_array($new) ? $new : [];
            $fields = [];
            foreach (self::CONSENT_FIELDS as $field => $label) {
                if (array_key_exists($field, $new) && ($row->action === 'created' ? $new[$field] !== null : true)) {
                    $fields[] = ['field' => $field, 'label' => $label, 'from' => $old[$field] ?? null, 'to' => $new[$field]];
                }
            }
            if ($fields !== []) {
                $changes[] = ['at' => (string) $row->occurred_at, 'by' => $names[$row->user_id] ?? null, 'changes' => $fields];
            }
            if (count($changes) >= self::LIMIT) {
                break;
            }
        }

        return [
            'current' => [
                'operational_opt_in' => $client->operational_opt_in,
                'marketing_opt_in' => $client->marketing_opt_in,
                'marketing_opt_in_at' => $client->marketing_opt_in_at?->toIso8601String(),
                'preferred_channel' => $client->preferred_channel,
            ],
            'changes' => $changes,
        ];
    }
}
