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
    /** Formas farmacéuticas del catálogo. */
    public const FORMS = ['tablet', 'capsule', 'oral_suspension', 'oral_solution', 'injectable', 'topical', 'ophthalmic', 'otic', 'other'];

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

    /** Cuánto es cada unidad de masa en miligramos. */
    private const MILLIGRAMS = ['mcg' => 0.001, 'mg' => 1.0, 'g' => 1000.0];

    /**
     * La dosis por toma expresada en la unidad «por kilo» de un límite, o `null` si no se pueden comparar (por ejemplo,
     * tabletas contra miligramos) o si falta el peso para una dosis absoluta.
     */
    public static function perKilo(float $amount, string $unit, ?float $weightKg, string $limitUnit): ?float
    {
        $base = self::totalUnit($unit);
        $target = self::totalUnit($limitUnit);
        if (! self::isPerKg($unit)) {
            if ($weightKg === null || $weightKg <= 0) {
                return null;
            }
            $amount /= $weightKg;
        }
        if ($base === $target) {
            return $amount;
        }
        if (! isset(self::MILLIGRAMS[$base], self::MILLIGRAMS[$target])) {
            return null;
        }

        return $amount * self::MILLIGRAMS[$base] / self::MILLIGRAMS[$target];
    }
}
