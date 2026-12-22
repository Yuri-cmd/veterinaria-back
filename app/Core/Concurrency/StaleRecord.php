<?php

namespace App\Core\Concurrency;

use App\Core\Http\ApiProblem;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * 409 cuando otra persona guardó el registro primero. Incluye la versión vigente y, por cada campo que envió la
 * persona, el valor actual si es distinto: la interfaz puede mostrar ambos y dejarla decidir.
 */
final class StaleRecord
{
    /**
     * @param  array<string, mixed>  $submitted
     */
    public static function for(Model $current, int $expected, array $submitted = []): ApiProblem
    {
        return new ApiProblem(
            409,
            'Otra persona modificó este registro mientras lo editabas. Revisa los cambios y vuelve a guardar.',
            'stale_record',
            'Conflicto de edición',
            [
                'current_version' => (int) $current->getAttribute('lock_version'),
                'your_version' => $expected,
                'conflicts' => self::conflicts($current, $submitted),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $submitted
     * @return array<string, array{yours: mixed, current: mixed}>
     */
    private static function conflicts(Model $current, array $submitted): array
    {
        $hidden = array_flip([...$current->getHidden(), 'lock_version', 'organization_id', 'id']);
        $conflicts = [];

        foreach ($submitted as $field => $yours) {
            if (isset($hidden[$field]) || ! array_key_exists($field, $current->getAttributes())) {
                continue;
            }
            $value = self::plain($current->getAttributeValue($field));
            if ($value != $yours) {
                $conflicts[$field] = ['yours' => $yours, 'current' => $value];
            }
        }

        return $conflicts;
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            default => $value,
        };
    }
}
