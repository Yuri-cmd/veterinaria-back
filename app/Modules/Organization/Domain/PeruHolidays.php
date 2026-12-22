<?php

namespace App\Modules\Organization\Domain;

use Carbon\CarbonImmutable;

/**
 * Feriados nacionales del Perú (régimen laboral privado), calculados por año para no depender de una carga anual.
 * Incluye Jueves y Viernes Santo (según la Pascua). Si el Gobierno declara un feriado extraordinario, la clínica lo
 * registra como día no laborable propio. Validar la lista contra El Peruano ante cambios de ley.
 */
final class PeruHolidays
{
    /** @var array<string, string> MM-DD => nombre */
    private const FIXED = [
        '01-01' => 'Año Nuevo',
        '05-01' => 'Día del Trabajo',
        '06-07' => 'Batalla de Arica y Día de la Bandera',
        '06-29' => 'San Pedro y San Pablo',
        '07-23' => 'Día de la Fuerza Aérea del Perú',
        '07-28' => 'Fiestas Patrias',
        '07-29' => 'Fiestas Patrias',
        '08-06' => 'Batalla de Junín',
        '08-30' => 'Santa Rosa de Lima',
        '10-08' => 'Combate de Angamos',
        '11-01' => 'Día de Todos los Santos',
        '12-08' => 'Inmaculada Concepción',
        '12-09' => 'Batalla de Ayacucho',
        '12-25' => 'Navidad',
    ];

    /**
     * @return array<string, string> Y-m-d => nombre, ordenado por fecha
     */
    public static function forYear(int $year): array
    {
        $holidays = [];
        foreach (self::FIXED as $monthDay => $name) {
            $holidays["{$year}-{$monthDay}"] = $name;
        }
        $easter = self::easter($year);
        $holidays[$easter->subDays(3)->toDateString()] = 'Jueves Santo';
        $holidays[$easter->subDays(2)->toDateString()] = 'Viernes Santo';
        ksort($holidays);

        return $holidays;
    }

    public static function nameOf(CarbonImmutable $date): ?string
    {
        return self::forYear($date->year)[$date->toDateString()] ?? null;
    }

    /** Domingo de Pascua (algoritmo anónimo gregoriano), sin depender de la extensión calendar. */
    public static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day);
    }
}
