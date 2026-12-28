<?php

namespace App\Modules\Pharmacy\Domain;

/**
 * Unidades de dosis permitidas en una receta. Las «por kilo» se multiplican por el peso del paciente; las demás son
 * la cantidad por toma. Los códigos son los del catálogo de unidades (R4).
 */
final class Dosage
{
    /** @var list<string> */
    public const PER_KG = ['mcg_kg', 'mg_kg', 'g_kg', 'ml_kg', 'iu_kg'];

    /** @var list<string> */
    public const ABSOLUTE = ['mcg', 'mg', 'g', 'ml', 'iu', 'tablet', 'capsule', 'drop', 'puff', 'ampoule'];

    /** @return list<string> */
    public static function units(): array
    {
        return [...self::PER_KG, ...self::ABSOLUTE];
    }

    public static function isPerKg(string $unit): bool
    {
        return in_array($unit, self::PER_KG, true);
    }

    /** Unidad de la toma una vez multiplicada por el peso («mg_kg» → «mg»). */
    public static function totalUnit(string $unit): string
    {
        return self::isPerKg($unit) ? substr($unit, 0, -3) : $unit;
    }
}
