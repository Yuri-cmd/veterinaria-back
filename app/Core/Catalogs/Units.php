<?php

namespace App\Core\Catalogs;

use InvalidArgumentException;

/**
 * Conversión centralizada de unidades (R4): cada unidad del catálogo tiene una dimensión y su factor respecto de la
 * unidad base de esa dimensión (mg, mL, UI, mg/kg…). Solo se convierte dentro de la misma dimensión.
 */
final class Units
{
    public function __construct(private readonly Catalogs $catalogs) {}

    public function convert(float $value, string $from, string $to): float
    {
        [$fromDimension, $fromFactor] = $this->definition($from);
        [$toDimension, $toFactor] = $this->definition($to);

        if ($fromDimension !== $toDimension) {
            throw new InvalidArgumentException("No se puede convertir {$from} a {$to}: miden cosas distintas.");
        }

        return $value * $fromFactor / $toFactor;
    }

    /**
     * @return array{0: string, 1: float}
     */
    private function definition(string $code): array
    {
        $unit = $this->catalogs->find('unit', $code);
        $attributes = $unit === null ? [] : ($unit->attributes_json ?? []);
        if (! isset($attributes['dimension'], $attributes['factor'])) {
            throw new InvalidArgumentException("La unidad {$code} no existe o no es convertible.");
        }

        return [(string) $attributes['dimension'], (float) $attributes['factor']];
    }
}
