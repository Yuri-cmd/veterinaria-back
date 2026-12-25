<?php

namespace App\Modules\Clients\Application;

use App\Modules\Clients\Models\Client;
use Illuminate\Database\Eloquent\Builder;

/**
 * Búsqueda unificada de clientes (R9): por nombre, documento, teléfono o correo en una sola caja.
 * Un texto con forma de teléfono o documento busca por dígitos; el resto, en el texto normalizado con FULLTEXT ngram,
 * que ignora tildes y tolera apellidos mal escritos.
 */
final class ClientSearch
{
    /**
     * @return Builder<Client>
     */
    public function query(?string $text, string $status): Builder
    {
        $query = Client::query()->with(['contacts'])->orderBy('full_name');
        if ($status !== 'all') {
            $query->where('status', $status === 'inactive' ? Client::STATUS_INACTIVE : Client::STATUS_ACTIVE);
        }

        $text = trim((string) $text);
        if ($text === '') {
            return $query;
        }

        $digits = (string) preg_replace('/\D/', '', $text);
        if (preg_match('/^[\d\s+().\-]+$/', $text) === 1 && strlen($digits) >= 6) {
            return $query->where(function (Builder $inner) use ($digits): void {
                $inner->where('document_number', 'like', $digits.'%')
                    ->orWhereHas('contacts', fn (Builder $contacts) => $contacts->where('normalized_value', 'like', '%'.ltrim($digits, '0').'%'));
            });
        }

        $tokens = array_values(array_filter(explode(' ', ClientNormalizer::text($text)), fn (string $token): bool => strlen($token) >= 2));
        if ($tokens === []) {
            return $query->whereRaw('1 = 0');
        }

        // El FULLTEXT acota rápido los candidatos (el analizador ngram es laxo: puede traer filas que solo comparten
        // alguna sílaba) y el LIKE sobre el texto ya normalizado exige que cada palabra escrita aparezca de verdad.
        $query->whereRaw('MATCH(search_text) AGAINST (? IN BOOLEAN MODE)', [implode(' ', array_map(fn (string $token): string => '+"'.$token.'"', $tokens))]);
        foreach ($tokens as $token) {
            $query->where('search_text', 'like', '%'.$token.'%');
        }

        return $query;
    }
}
