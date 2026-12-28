<?php

namespace App\Modules\Patients\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Catalogs\Catalogs;
use App\Core\Http\ApiProblem;
use App\Core\Sequences\Sequences;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de pacientes. Valida contra los catálogos (especie, raza, sexo), normaliza el nacimiento parcial (R20)
 * y el microchip, emite el código con el numerador (R8) y deja al menos un titular.
 *
 * @phpstan-type OwnerInput array{client_id: string, is_primary?: bool, relationship?: string, can_pick_up?: bool, can_receive_info?: bool, can_receive_results?: bool, can_authorize_procedures?: bool, starts_at?: string|null, ends_at?: string|null}
 */
final class SavePatient
{
    public function __construct(
        private readonly Catalogs $catalogs,
        private readonly Sequences $sequences,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Patient
    {
        $species = (string) $data['species'];
        $fields = $this->fields($data, $species);
        /** @var list<OwnerInput> $ownersInput */
        $ownersInput = $data['owners'] ?? [];
        $owners = $this->normalizeOwners($ownersInput);
        $this->assertMicrochipFree($fields['microchip'], null);

        try {
            return DB::transaction(function () use ($fields, $owners): Patient {
                $patient = Patient::query()->create([
                    ...$fields,
                    'code' => $this->sequences->next('patient', null, false)->formatted('PAC'),
                    'status' => Patient::STATUS_ACTIVE,
                ]);
                $this->replaceOwners($patient, $owners);

                return $patient->load(['owners.client', 'weights']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['microchip' => ['Ese microchip ya está registrado.']]);
        }
    }

    /**
     * Emergencia: llega un animal sin dueño conocido. Se crea con datos mínimos y se fusiona después con su expediente.
     *
     * @param  array<string, mixed>  $data
     */
    public function createProvisional(array $data): Patient
    {
        return DB::transaction(function () use ($data): Patient {
            $code = $this->sequences->next('patient', null, false)->formatted('PAC');
            $patient = new Patient([
                'code' => $code, 'name' => 'Provisional '.$code, 'species' => (string) $data['species'],
                'sex' => $data['sex'] ?? null, 'color' => $data['color'] ?? null, 'notes' => $data['notes'] ?? null,
                'birth_precision' => 'unknown', 'status' => Patient::STATUS_ACTIVE,
            ]);
            $patient->forceFill(['is_provisional' => true])->save();
            $this->audit->record('patient.provisional_created', 'patient', $patient->id);

            return $patient->load(['owners.client', 'weights']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Patient $patient, array $data, int $expectedVersion): Patient
    {
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente está registrado como fallecido. Su ficha ya no se modifica.', 'patient_deceased');
        }

        $species = (string) ($data['species'] ?? $patient->species);
        $current = [
            'name' => $patient->name, 'species' => $patient->species, 'breed' => $patient->breed, 'sex' => $patient->sex,
            'reproductive_status' => $patient->reproductive_status, 'birth_date' => $patient->birth_date?->toDateString(),
            'birth_precision' => $patient->birth_precision, 'birth_estimated' => $patient->birth_estimated, 'color' => $patient->color,
            'microchip' => $patient->microchip, 'tattoo' => $patient->tattoo, 'notes' => $patient->notes,
        ];
        $fields = $this->fields([...$current, ...array_diff_key($data, ['owners' => 1, 'lock_version' => 1])], $species);
        $this->assertMicrochipFree($fields['microchip'], $patient->id);

        $replaceOwners = array_key_exists('owners', $data);
        /** @var list<OwnerInput> $ownersInput */
        $ownersInput = $data['owners'] ?? [];
        $owners = $replaceOwners ? $this->normalizeOwners($ownersInput) : [];
        if (array_key_exists('status', $data) && in_array($data['status'], [Patient::STATUS_ACTIVE, Patient::STATUS_INACTIVE], true)) {
            $fields['status'] = $data['status'];
        }

        try {
            return DB::transaction(function () use ($patient, $fields, $expectedVersion, $replaceOwners, $owners): Patient {
                $patient->fill($fields);
                $patient->saveWithVersion($expectedVersion, $fields);
                if ($replaceOwners) {
                    $this->replaceOwners($patient, $owners);
                    $this->audit->record('patient.owners_changed', 'patient', $patient->id, null, ['owners' => count($owners)]);
                }

                return $patient->fresh(['owners.client', 'weights']) ?? $patient;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['microchip' => ['Ese microchip ya está registrado.']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, species: string, breed: string|null, sex: string|null, reproductive_status: string|null, birth_date: string|null, birth_precision: string, birth_estimated: bool, color: string|null, microchip: string|null, tattoo: string|null, notes: string|null}
     */
    private function fields(array $data, string $species): array
    {
        if (! $this->catalogs->isValid('species', $species)) {
            throw ValidationException::withMessages(['species' => ['La especie no existe o está desactivada.']]);
        }
        $breed = $this->nullIfBlank($data['breed'] ?? null);
        if ($breed !== null && ! $this->catalogs->isValid('breed', $breed, $species)) {
            throw ValidationException::withMessages(['breed' => ['Esa raza no corresponde a la especie elegida.']]);
        }
        $sex = $this->nullIfBlank($data['sex'] ?? null);
        if ($sex !== null && ! $this->catalogs->isValid('sex', $sex)) {
            throw ValidationException::withMessages(['sex' => ['El sexo no existe.']]);
        }
        $reproductive = $this->nullIfBlank($data['reproductive_status'] ?? null);
        if ($reproductive !== null && ! $this->catalogs->isValid('reproductive_status', $reproductive)) {
            throw ValidationException::withMessages(['reproductive_status' => ['El estado reproductivo no existe.']]);
        }
        [$birthDate, $precision] = $this->birth($data);

        return [
            'name' => trim((string) $data['name']),
            'species' => $species,
            'breed' => $breed,
            'sex' => $sex,
            'reproductive_status' => $reproductive,
            'birth_date' => $birthDate,
            'birth_precision' => $precision,
            'birth_estimated' => $precision === 'unknown' ? false : (bool) ($data['birth_estimated'] ?? false),
            'color' => $this->nullIfBlank($data['color'] ?? null),
            'microchip' => $this->microchip($data['microchip'] ?? null),
            'tattoo' => $this->nullIfBlank($data['tattoo'] ?? null),
            'notes' => $this->nullIfBlank($data['notes'] ?? null),
        ];
    }

    /**
     * Con mes o año como precisión, la fecha guarda el día 1 y la edad se muestra como aproximada.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string|null, 1: string}
     */
    private function birth(array $data): array
    {
        $precision = (string) ($data['birth_precision'] ?? 'unknown');
        $raw = $this->nullIfBlank($data['birth_date'] ?? null);
        if ($raw === null || $precision === 'unknown') {
            return [null, 'unknown'];
        }

        $date = CarbonImmutable::parse($raw);
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['birth_date' => ['La fecha de nacimiento no puede ser futura.']]);
        }
        $date = match ($precision) {
            'year' => $date->startOfYear(),
            'month' => $date->startOfMonth(),
            default => $date,
        };

        return [$date->toDateString(), $precision];
    }

    private function microchip(mixed $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) < 9 || strlen($digits) > 15) {
            throw ValidationException::withMessages(['microchip' => ['El microchip tiene entre 9 y 15 dígitos.']]);
        }

        return $digits;
    }

    private function assertMicrochipFree(?string $microchip, ?string $ignoreId): void
    {
        if ($microchip === null) {
            return;
        }
        $owner = Patient::query()->where('microchip', $microchip)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->first(['name', 'code']);
        if ($owner !== null) {
            throw ValidationException::withMessages(['microchip' => ["Ese microchip ya está registrado en {$owner->name} ({$owner->code})."]]);
        }
    }

    /**
     * @param  list<OwnerInput>  $input
     * @return list<array{client_id: string, is_primary: bool, relationship: string, can_pick_up: bool, can_receive_info: bool, can_receive_results: bool, can_authorize_procedures: bool, starts_at: string|null, ends_at: string|null}>
     */
    private function normalizeOwners(array $input): array
    {
        if ($input === []) {
            throw ValidationException::withMessages(['owners' => ['El paciente necesita al menos un titular.']]);
        }
        $ids = array_values(array_unique(array_column($input, 'client_id')));
        if (count($ids) !== count($input)) {
            throw ValidationException::withMessages(['owners' => ['No repitas al mismo cliente.']]);
        }
        $clients = Client::query()->whereIn('id', $ids)->get(['id', 'status'])->keyBy('id');
        foreach ($ids as $index => $id) {
            $client = $clients->get($id);
            if ($client === null || $client->status !== Client::STATUS_ACTIVE) {
                throw ValidationException::withMessages(["owners.{$index}.client_id" => ['El cliente no existe o está inactivo.']]);
            }
        }

        $primary = collect(array_keys($input))->first(fn (int $key): bool => (bool) ($input[$key]['is_primary'] ?? false)) ?? 0;
        $result = [];
        foreach ($input as $key => $owner) {
            $isPrimary = $key === $primary;
            $result[] = [
                'client_id' => $owner['client_id'],
                'is_primary' => $isPrimary,
                'relationship' => $owner['relationship'] ?? ($isPrimary ? 'owner' : 'family'),
                // El titular puede todo; para los demás, cada permiso se concede por separado.
                'can_pick_up' => $isPrimary || (bool) ($owner['can_pick_up'] ?? false),
                'can_receive_info' => $isPrimary || (bool) ($owner['can_receive_info'] ?? false),
                'can_receive_results' => $isPrimary || (bool) ($owner['can_receive_results'] ?? false),
                'can_authorize_procedures' => $isPrimary || (bool) ($owner['can_authorize_procedures'] ?? false),
                'starts_at' => $this->nullIfBlank($owner['starts_at'] ?? null),
                'ends_at' => $this->nullIfBlank($owner['ends_at'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $owners
     */
    private function replaceOwners(Patient $patient, array $owners): void
    {
        // Quien ya tenía respaldo (evidencia y quién lo concedió) lo conserva aunque se reescriba la lista de titulares.
        $previous = PatientOwner::query()->where('patient_id', $patient->id)->get()->keyBy('client_id');
        PatientOwner::query()->where('patient_id', $patient->id)->delete();
        foreach ($owners as $owner) {
            $before = $previous->get($owner['client_id']);
            PatientOwner::query()->create([...$owner, 'patient_id' => $patient->id, 'evidence' => $before?->evidence, 'granted_by' => $before?->granted_by]);
        }
    }

    private function nullIfBlank(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : null;

        return $text === '' ? null : $text;
    }
}
