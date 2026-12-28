<?php

namespace App\Modules\Patients\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Modules\Clients\Application\ClientNormalizer;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Models\ClientContact;
use App\Modules\Patients\Application\GuardianAccess;
use App\Modules\Patients\Domain\GuardianScope;
use App\Modules\Patients\Models\IdentityVerification;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Antes de dar información de un paciente por teléfono, WhatsApp o en persona se registra quién la pide y cómo se comprobó.
 * El sistema responde si esa persona puede recibirla (C08): tiene que figurar como responsable, con vigencia y con ese alcance.
 */
final class RecordIdentityVerification
{
    public function __construct(private readonly AuditLogger $audit, private readonly GuardianAccess $access) {}

    /**
     * @param  array<string, mixed>  $data  client_id (opcional), scope, channel, method, caller_phone, note
     */
    public function handle(Patient $patient, array $data): IdentityVerification
    {
        $scope = GuardianScope::from((string) $data['scope']);
        $clientId = isset($data['client_id']) && is_string($data['client_id']) && $data['client_id'] !== '' ? $data['client_id'] : null;
        if ($clientId !== null && ! Client::query()->whereKey($clientId)->exists()) {
            throw ValidationException::withMessages(['client_id' => ['La persona no existe.']]);
        }
        $phone = $this->phone($data['caller_phone'] ?? null);

        [$allowed, $reason] = $this->decide($patient, $clientId, $scope);
        $record = new IdentityVerification([
            'patient_id' => $patient->id,
            'client_id' => $clientId,
            'scope' => $scope->value,
            'channel' => (string) $data['channel'],
            'method' => (string) $data['method'],
            'caller_phone' => $phone,
            'phone_matches' => $phone !== null && $clientId !== null ? $this->phoneMatches($clientId, $phone) : null,
            'outcome' => $allowed ? IdentityVerification::OUTCOME_VERIFIED : IdentityVerification::OUTCOME_DENIED,
            'reason' => $reason,
            'note' => $this->text($data['note'] ?? null),
            'verified_by' => Auth::id(),
        ]);
        $record->save();

        // En la bitácora va el resultado y a quién, no el texto libre ni el teléfono.
        $this->audit->record($allowed ? 'patient.identity_verified' : 'patient.identity_denied', 'patient', $patient->id, null, [
            'client_id' => $clientId, 'scope' => $scope->value, 'channel' => $record->channel, 'method' => $record->method, 'phone_matches' => $record->phone_matches,
        ]);

        return $record->load(['client', 'verifier']);
    }

    /**
     * @return array{0: bool, 1: string|null}
     */
    private function decide(Patient $patient, ?string $clientId, GuardianScope $scope): array
    {
        if ($clientId === null) {
            return [false, 'No figura como responsable de este paciente: no se le puede dar información.'];
        }
        $link = PatientOwner::query()->where('patient_id', $patient->id)->where('client_id', $clientId)->first();
        if ($link === null) {
            return [false, 'No figura como responsable de este paciente.'];
        }
        if (! $link->isActiveOn($this->access->today())) {
            return [false, 'Su autorización no está vigente.'];
        }
        if (! $this->access->allows($patient->id, $clientId, $scope)) {
            return [false, "No tiene autorización para: {$scope->label()}."];
        }

        return [true, null];
    }

    private function phoneMatches(string $clientId, string $phone): bool
    {
        return ClientContact::query()->where('client_id', $clientId)->whereIn('type', ['phone', 'whatsapp'])->where('normalized_value', $phone)->exists();
    }

    private function phone(mixed $value): ?string
    {
        $text = $this->text($value);
        if ($text === null) {
            return null;
        }
        $phone = ClientNormalizer::phone($text);
        if ($phone === null) {
            throw ValidationException::withMessages(['caller_phone' => ['Ese teléfono no parece válido.']]);
        }

        return $phone;
    }

    private function text(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
