<?php

namespace App\Core\Reasons;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Motivos disponibles para la organización activa: los del sistema más los propios; si la organización tiene uno
 * con el mismo código, el suyo manda (así puede desactivar uno del sistema).
 */
final class ReasonCodes
{
    /**
     * @return Collection<int, ReasonCode>
     */
    public function available(string $category): Collection
    {
        return ReasonCode::query()
            ->where('category', $category)
            ->orderByRaw('organization_id is null')
            ->get()
            ->unique('code')
            ->filter(fn (ReasonCode $reason): bool => $reason->is_active)
            ->sortBy([['sort_order', 'asc'], ['label', 'asc']])
            ->values();
    }

    /**
     * Motivo válido para la categoría. Si exige detalle, la nota no puede venir vacía.
     *
     * @throws ValidationException
     */
    public function resolve(string $category, string $code, ?string $note = null, string $field = 'reason_code', string $noteField = 'reason_note'): ReasonCode
    {
        $reason = $this->available($category)->firstWhere('code', $code);

        if (! $reason instanceof ReasonCode) {
            throw ValidationException::withMessages([$field => ['Elige un motivo de la lista.']]);
        }
        if ($reason->requires_note && trim((string) $note) === '') {
            throw ValidationException::withMessages([$noteField => ['Este motivo requiere que expliques el detalle.']]);
        }

        return $reason;
    }
}
