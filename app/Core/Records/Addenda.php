<?php

namespace App\Core\Records;

use App\Core\Audit\AuditLogger;
use App\Core\Reasons\ReasonCategory;
use App\Core\Reasons\ReasonCodes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Agrega una adenda a un registro: texto, motivo de catálogo, autor y fecha del servidor. Queda en la bitácora
 * del registro sin el texto (puede ser clínico: el texto vive solo en la adenda).
 */
final class Addenda
{
    public function __construct(
        private readonly ReasonCodes $reasons,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws ValidationException
     */
    public function add(Model $record, string $body, string $authorId, string $reasonCode): Addendum
    {
        if (trim($body) === '') {
            throw ValidationException::withMessages(['body' => ['Escribe el contenido de la adenda.']]);
        }
        $reason = $this->reasons->resolve(ReasonCategory::ADDENDUM, $reasonCode, $body);

        return DB::transaction(function () use ($record, $body, $authorId, $reason): Addendum {
            $addendum = Addendum::query()->create([
                'addendable_type' => $record->getMorphClass(),
                'addendable_id' => (string) $record->getKey(),
                'reason_code_id' => $reason->id,
                'body' => $body,
                'author_id' => $authorId,
                'created_at' => now(),
            ]);

            $this->audit->record(
                'addendum.added',
                $record->getMorphClass(),
                (string) $record->getKey(),
                new: ['addendum_id' => $addendum->id, 'reason' => $reason->code],
                reason: $reason->label,
            );

            return $addendum;
        });
    }
}
