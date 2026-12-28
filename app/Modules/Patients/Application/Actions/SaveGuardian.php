<?php

namespace App\Modules\Patients\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Application\GuardianAccess;
use App\Modules\Patients\Domain\GuardianScope;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Responsables alternos de un paciente: quién más puede recoger, recibir información o resultados, o autorizar procedimientos,
 * con qué respaldo y hasta cuándo. El titular principal no se toca aquí (se cambia al editar el paciente). Nada se borra:
 * un vínculo se termina con fecha para que quede el historial.
 */
final class SaveGuardian
{
    public function __construct(private readonly AuditLogger $audit, private readonly GuardianAccess $access) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function add(Patient $patient, array $data): PatientOwner
    {
        $this->assertWritable($patient);
        $clientId = (string) $data['client_id'];
        $client = Client::query()->whereKey($clientId)->first(['id', 'status']);
        if ($client === null || $client->status !== Client::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['client_id' => ['La persona no existe o está inactiva. Regístrala primero en Clientes.']]);
        }
        if (PatientOwner::query()->where('patient_id', $patient->id)->where('client_id', $clientId)->exists()) {
            throw new ApiProblem(409, 'Esa persona ya figura como responsable de este paciente: edita su autorización.', 'already_linked');
        }
        $fields = $this->fields($data);
        if ($fields['ends_at'] !== null && $fields['ends_at'] < $this->access->today()->toDateString()) {
            throw ValidationException::withMessages(['ends_at' => ['La fecha de término ya pasó.']]);
        }

        return DB::transaction(function () use ($patient, $clientId, $fields): PatientOwner {
            $link = new PatientOwner([...$fields, 'client_id' => $clientId, 'patient_id' => $patient->id, 'is_primary' => false, 'granted_by' => Auth::id()]);
            $link->save();
            $this->audit->record('patient.guardian_added', 'patient', $patient->id, null, $this->summary($link));

            return $link->load('client');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Patient $patient, string $clientId, array $data): PatientOwner
    {
        $this->assertWritable($patient);
        $link = $this->find($patient, $clientId);
        $fields = $this->fields($data);

        return DB::transaction(function () use ($patient, $link, $fields): PatientOwner {
            $before = $this->summary($link);
            // Editar es volver a conceder: si estaba terminada, vuelve a regir con las fechas nuevas.
            $link->fill([...$fields, 'granted_by' => Auth::id()]);
            $link->ended_at = null;
            $link->save();
            $this->audit->record('patient.guardian_changed', 'patient', $patient->id, $before, $this->summary($link));

            return $link->refresh()->load('client');
        });
    }

    /** Termina la autorización ahora mismo, aunque su vigencia pactada siga. Queda en el historial. */
    public function end(Patient $patient, string $clientId): PatientOwner
    {
        $this->assertWritable($patient);
        $link = $this->find($patient, $clientId);
        $today = $this->access->today();
        if ($link->statusOn($today) === 'ended') {
            throw new ApiProblem(409, 'Esa autorización ya terminó.', 'invalid_state');
        }

        return DB::transaction(function () use ($patient, $link): PatientOwner {
            $before = $this->summary($link);
            $link->ended_at = CarbonImmutable::now();
            $link->save();
            $this->audit->record('patient.guardian_ended', 'patient', $patient->id, $before, $this->summary($link));

            return $link->refresh()->load('client');
        });
    }

    private function find(Patient $patient, string $clientId): PatientOwner
    {
        $link = PatientOwner::query()->where('patient_id', $patient->id)->where('client_id', $clientId)->firstOrFail();
        if ($link->is_primary) {
            throw new ApiProblem(409, 'El titular principal se cambia desde la edición del paciente.', 'primary_owner');
        }

        return $link;
    }

    private function assertWritable(Patient $patient): void
    {
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente está registrado como fallecido.', 'patient_deceased');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $fields = [
            'relationship' => (string) $data['relationship'],
            'evidence' => trim((string) $data['evidence']),
            'starts_at' => $this->day($data['starts_at'] ?? null),
            'ends_at' => $this->day($data['ends_at'] ?? null),
        ];
        $any = false;
        foreach (GuardianScope::cases() as $scope) {
            $fields[$scope->column()] = (bool) ($data[$scope->column()] ?? false);
            $any = $any || $fields[$scope->column()];
        }
        if (! $any) {
            throw ValidationException::withMessages(['can_pick_up' => ['Elige al menos una autorización.']]);
        }

        return $fields;
    }

    private function day(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }

    /**
     * Qué se registra en la bitácora: quién y qué alcances, no el texto libre de la evidencia.
     *
     * @return array<string, mixed>
     */
    private function summary(PatientOwner $link): array
    {
        return [
            'client_id' => $link->client_id,
            'scopes' => array_values(array_map(fn (GuardianScope $scope): string => $scope->value, array_filter(GuardianScope::cases(), fn (GuardianScope $scope): bool => (bool) $link->getAttribute($scope->column())))),
            'starts_at' => $link->starts_at?->toDateString(),
            'ends_at' => $link->ends_at?->toDateString(),
            'ended' => $link->ended_at !== null,
        ];
    }
}
