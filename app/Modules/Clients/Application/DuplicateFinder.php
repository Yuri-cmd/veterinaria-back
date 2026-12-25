<?php

namespace App\Modules\Clients\Application;

use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Models\ClientContact;
use Illuminate\Database\Eloquent\Builder;

/**
 * Posibles duplicados de un cliente (R9): mismo documento, mismo teléfono o correo, o el mismo nombre con las
 * palabras en otro orden. El documento repetido es un error; lo demás es una advertencia que la persona decide.
 */
final class DuplicateFinder
{
    public const REASON_DOCUMENT = 'document';

    public const REASON_CONTACT = 'contact';

    public const REASON_NAME = 'name';

    /**
     * @param  list<string>  $normalizedContacts  E.164 y correos en minúsculas
     * @return list<array{id: string, full_name: string, document_type: string, document_number: string, status: string, reasons: list<string>}>
     */
    public function find(string $documentType, string $documentNumber, string $fullName, array $normalizedContacts, ?string $ignoreId = null): array
    {
        /** @var array<string, list<string>> $reasons */
        $reasons = [];
        $add = function (iterable $ids, string $reason) use (&$reasons): void {
            foreach ($ids as $id) {
                $reasons[(string) $id][] = $reason;
            }
        };

        $add($this->scoped($ignoreId)->where('document_type', $documentType)->where('document_number', $documentNumber)->pluck('id'), self::REASON_DOCUMENT);

        if ($normalizedContacts !== []) {
            $contactIds = ClientContact::query()->whereIn('normalized_value', $normalizedContacts)->pluck('client_id');
            $add($this->scoped($ignoreId)->whereIn('id', $contactIds)->pluck('id'), self::REASON_CONTACT);
        }

        $key = ClientNormalizer::nameKey($fullName);
        if ($key !== '') {
            $add($this->scoped($ignoreId)->where('name_key', $key)->pluck('id'), self::REASON_NAME);
        }

        if ($reasons === []) {
            return [];
        }

        return Client::query()->whereIn('id', array_keys($reasons))->orderBy('full_name')->limit(5)->get()
            ->map(fn (Client $client): array => [
                'id' => $client->id,
                'full_name' => $client->full_name,
                'document_type' => $client->document_type,
                'document_number' => $client->document_number,
                'status' => $client->status,
                'reasons' => array_values(array_unique($reasons[$client->id])),
            ])->all();
    }

    /**
     * @return Builder<Client>
     */
    private function scoped(?string $ignoreId): Builder
    {
        return Client::query()->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId));
    }
}
