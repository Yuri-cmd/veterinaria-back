<?php

namespace App\Modules\Clients\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Catalogs\Catalogs;
use App\Core\Http\ApiProblem;
use App\Core\Rules\ValidRuc;
use App\Modules\Clients\Application\ClientNormalizer;
use App\Modules\Clients\Application\DuplicateFinder;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Models\ClientAddress;
use App\Modules\Clients\Models\ClientContact;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de un cliente con sus contactos y direcciones. Valida el documento, normaliza lo que se compara
 * y avisa de posibles duplicados antes de crear (R9).
 *
 * @phpstan-type ContactInput array{type: string, value: string, label?: string|null, is_primary?: bool}
 * @phpstan-type AddressInput array{label?: string|null, line: string, ubigeo_code?: string|null, reference?: string|null, is_primary?: bool}
 */
final class SaveClient
{
    public function __construct(
        private readonly Catalogs $catalogs,
        private readonly DuplicateFinder $duplicates,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, bool $acknowledgeDuplicates): Client
    {
        $kind = (string) $data['kind'];
        $type = (string) $data['document_type'];
        $number = ClientNormalizer::document((string) $data['document_number']);
        $this->assertDocument($kind, $type, $number);

        /** @var list<ContactInput> $contactsInput */
        $contactsInput = $data['contacts'] ?? [];
        $contacts = $this->normalizeContacts($contactsInput);
        $this->assertDocumentFree($type, $number, null);

        $candidates = $this->duplicates->find($type, $number, (string) $data['full_name'], array_column($contacts, 'normalized_value'));
        if ($candidates !== [] && ! $acknowledgeDuplicates) {
            throw new ApiProblem(409, 'Hay clientes que podrían ser la misma persona. Revisa antes de crear uno nuevo.', 'possible_duplicates', 'Posibles duplicados', ['candidates' => $candidates]);
        }

        /** @var list<AddressInput> $addressesInput */
        $addressesInput = $data['addresses'] ?? [];
        $addresses = $this->normalizeAddresses($addressesInput);

        try {
            return DB::transaction(function () use ($data, $kind, $type, $number, $contacts, $addresses): Client {
                $client = Client::query()->create([
                    'kind' => $kind,
                    'full_name' => trim((string) $data['full_name']),
                    'trade_name' => $this->nullIfBlank($data['trade_name'] ?? null),
                    'document_type' => $type,
                    'document_number' => $number,
                    'name_key' => ClientNormalizer::nameKey((string) $data['full_name']),
                    'search_text' => $this->searchText((string) $data['full_name'], $this->nullIfBlank($data['trade_name'] ?? null), $number, $contacts),
                    'status' => Client::STATUS_ACTIVE,
                    'preferred_channel' => $data['preferred_channel'] ?? null,
                    'preferred_schedule' => $this->nullIfBlank($data['preferred_schedule'] ?? null),
                    'operational_opt_in' => (bool) ($data['operational_opt_in'] ?? true),
                    'marketing_opt_in' => (bool) ($data['marketing_opt_in'] ?? false),
                    'marketing_opt_in_at' => ($data['marketing_opt_in'] ?? false) ? now()->utc() : null,
                ]);
                $this->replaceContacts($client, $contacts);
                $this->replaceAddresses($client, $addresses);

                return $client->load(['contacts', 'addresses']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['document_number' => ['Ya existe un cliente con ese documento.']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Client $client, array $data, int $expectedVersion): Client
    {
        $kind = (string) ($data['kind'] ?? $client->kind);
        $type = (string) ($data['document_type'] ?? $client->document_type);
        $number = array_key_exists('document_number', $data) ? ClientNormalizer::document((string) $data['document_number']) : $client->document_number;
        if ($kind !== $client->kind || $type !== $client->document_type || $number !== $client->document_number) {
            $this->assertDocument($kind, $type, $number);
            $this->assertDocumentFree($type, $number, $client->id);
        }

        $replaceContacts = array_key_exists('contacts', $data);
        $replaceAddresses = array_key_exists('addresses', $data);
        /** @var list<ContactInput> $contactsInput */
        $contactsInput = $data['contacts'] ?? [];
        $contacts = $replaceContacts
            ? $this->normalizeContacts($contactsInput)
            : $client->contacts->map(fn (ClientContact $contact): array => ['type' => $contact->type, 'value' => $contact->value, 'normalized_value' => $contact->normalized_value, 'label' => $contact->label, 'is_primary' => $contact->is_primary])->all();
        /** @var list<AddressInput> $addressesInput */
        $addressesInput = $data['addresses'] ?? [];
        $addresses = $replaceAddresses ? $this->normalizeAddresses($addressesInput) : [];

        $fullName = trim((string) ($data['full_name'] ?? $client->full_name));
        $tradeName = array_key_exists('trade_name', $data) ? $this->nullIfBlank($data['trade_name']) : $client->trade_name;

        try {
            return DB::transaction(function () use ($client, $data, $expectedVersion, $kind, $type, $number, $fullName, $tradeName, $contacts, $addresses, $replaceContacts, $replaceAddresses): Client {
                $marketing = array_key_exists('marketing_opt_in', $data) ? (bool) $data['marketing_opt_in'] : $client->marketing_opt_in;
                $fields = [
                    'kind' => $kind,
                    'full_name' => $fullName,
                    'trade_name' => $tradeName,
                    'document_type' => $type,
                    'document_number' => $number,
                    'name_key' => ClientNormalizer::nameKey($fullName),
                    'search_text' => $this->searchText($fullName, $tradeName, $number, $contacts),
                    'marketing_opt_in' => $marketing,
                    'marketing_opt_in_at' => $marketing ? ($client->marketing_opt_in ? $client->marketing_opt_in_at : now()->utc()) : null,
                ];
                foreach (['status', 'preferred_channel', 'operational_opt_in'] as $key) {
                    if (array_key_exists($key, $data)) {
                        $fields[$key] = $data[$key];
                    }
                }
                if (array_key_exists('preferred_schedule', $data)) {
                    $fields['preferred_schedule'] = $this->nullIfBlank($data['preferred_schedule']);
                }

                $client->fill($fields);
                $client->saveWithVersion($expectedVersion, $fields);
                if ($replaceContacts) {
                    $this->replaceContacts($client, $contacts);
                    $this->audit->record('client.contacts_changed', 'client', $client->id, null, ['contacts' => count($contacts)]);
                }
                if ($replaceAddresses) {
                    $this->replaceAddresses($client, $addresses);
                    $this->audit->record('client.addresses_changed', 'client', $client->id, null, ['addresses' => count($addresses)]);
                }

                return $client->refresh()->load(['contacts', 'addresses']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['document_number' => ['Ya existe un cliente con ese documento.']]);
        }
    }

    private function assertDocument(string $kind, string $type, string $number): void
    {
        $item = $this->catalogs->find('document_type', $type);
        if ($item === null || ! $item->is_active) {
            throw ValidationException::withMessages(['document_type' => ['Elige un tipo de documento de la lista.']]);
        }
        if ($kind === Client::KIND_COMPANY && $type !== 'ruc') {
            throw ValidationException::withMessages(['document_type' => ['Una empresa se identifica con su RUC.']]);
        }
        $pattern = $item->attributes_json['pattern'] ?? null;
        if (is_string($pattern) && preg_match('/'.$pattern.'/', $number) !== 1) {
            throw ValidationException::withMessages(['document_number' => ["El número no tiene el formato de {$item->name}."]]);
        }
        if ($type === 'ruc' && ! ValidRuc::passes($number)) {
            throw ValidationException::withMessages(['document_number' => ['El RUC no es válido.']]);
        }
    }

    private function assertDocumentFree(string $type, string $number, ?string $ignoreId): void
    {
        $existing = Client::query()->where('document_type', $type)->where('document_number', $number)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))->first();
        if ($existing !== null) {
            throw ValidationException::withMessages(['document_number' => ["Ya existe un cliente con ese documento: {$existing->full_name}."]]);
        }
    }

    /**
     * @param  list<ContactInput>  $input
     * @return list<array{type: string, value: string, normalized_value: string, label: string|null, is_primary: bool}>
     */
    private function normalizeContacts(array $input): array
    {
        $result = [];
        $seen = [];
        foreach ($input as $index => $contact) {
            $value = trim($contact['value']);
            $normalized = $contact['type'] === 'email' ? ClientNormalizer::email($value) : ClientNormalizer::phone($value);
            if ($normalized === null || ($contact['type'] === 'email' && filter_var($normalized, FILTER_VALIDATE_EMAIL) === false)) {
                throw ValidationException::withMessages(["contacts.{$index}.value" => [$contact['type'] === 'email' ? 'El correo no es válido.' : 'El teléfono no es válido. Escribe el número con su código de ciudad o el celular de 9 dígitos.']]);
            }
            if (isset($seen[$contact['type'].$normalized])) {
                continue;
            }
            $seen[$contact['type'].$normalized] = true;
            $result[] = [
                'type' => $contact['type'], 'value' => $value, 'normalized_value' => $normalized,
                'label' => $this->nullIfBlank($contact['label'] ?? null), 'is_primary' => (bool) ($contact['is_primary'] ?? false),
            ];
        }

        // Un principal por tipo: el que se marcó o, si ninguno, el primero.
        foreach (['phone', 'whatsapp', 'email'] as $type) {
            $keys = array_keys(array_filter($result, fn (array $entry): bool => $entry['type'] === $type));
            if ($keys === []) {
                continue;
            }
            $chosen = collect($keys)->first(fn (int $key): bool => $result[$key]['is_primary']) ?? $keys[0];
            foreach ($keys as $key) {
                $result[$key]['is_primary'] = $key === $chosen;
            }
        }

        return $result;
    }

    /**
     * @param  list<AddressInput>  $input
     * @return list<array{label: string|null, line: string, ubigeo_code: string|null, reference: string|null, is_primary: bool}>
     */
    private function normalizeAddresses(array $input): array
    {
        $result = [];
        foreach ($input as $index => $address) {
            $code = $this->nullIfBlank($address['ubigeo_code'] ?? null);
            if ($code !== null && ! $this->ubigeoExists($code)) {
                throw ValidationException::withMessages(["addresses.{$index}.ubigeo_code" => ['El ubigeo no existe.']]);
            }
            $result[] = [
                'label' => $this->nullIfBlank($address['label'] ?? null), 'line' => trim($address['line']), 'ubigeo_code' => $code,
                'reference' => $this->nullIfBlank($address['reference'] ?? null), 'is_primary' => (bool) ($address['is_primary'] ?? false),
            ];
        }
        if ($result !== []) {
            $chosen = collect(array_keys($result))->first(fn (int $key): bool => $result[$key]['is_primary']) ?? 0;
            foreach (array_keys($result) as $key) {
                $result[$key]['is_primary'] = $key === $chosen;
            }
        }

        return $result;
    }

    /**
     * Mientras solo estén cargados los departamentos, se acepta cualquier código cuyo departamento exista; con
     * provincias y distritos cargados (CSV del INEI), el código debe existir completo.
     */
    private function ubigeoExists(string $code): bool
    {
        if (DB::table('ubigeos')->where('code', $code)->exists()) {
            return true;
        }
        if (DB::table('ubigeos')->where('level', 'district')->exists()) {
            return false;
        }

        return DB::table('ubigeos')->where('code', substr($code, 0, 2).'0000')->exists();
    }

    /**
     * @param  list<array{type: string, value: string, normalized_value: string, label: string|null, is_primary: bool}>  $contacts
     */
    private function searchText(string $fullName, ?string $tradeName, string $number, array $contacts): string
    {
        $phones = array_column(array_filter($contacts, fn (array $entry): bool => $entry['type'] !== 'email'), 'normalized_value');
        $emails = array_column(array_filter($contacts, fn (array $entry): bool => $entry['type'] === 'email'), 'normalized_value');

        return ClientNormalizer::searchText($fullName, $tradeName, $number, $phones, $emails);
    }

    /**
     * @param  list<array{type: string, value: string, normalized_value: string, label: string|null, is_primary: bool}>  $contacts
     */
    private function replaceContacts(Client $client, array $contacts): void
    {
        ClientContact::query()->where('client_id', $client->id)->delete();
        foreach ($contacts as $contact) {
            ClientContact::query()->create(['client_id' => $client->id, ...$contact]);
        }
    }

    /**
     * @param  list<array{label: string|null, line: string, ubigeo_code: string|null, reference: string|null, is_primary: bool}>  $addresses
     */
    private function replaceAddresses(Client $client, array $addresses): void
    {
        ClientAddress::query()->where('client_id', $client->id)->delete();
        foreach ($addresses as $address) {
            ClientAddress::query()->create(['client_id' => $client->id, ...$address]);
        }
    }

    private function nullIfBlank(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
