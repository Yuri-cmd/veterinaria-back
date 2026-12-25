<?php

namespace App\Modules\Patients\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Edad legible del paciente, calculada con la fecha de hoy en la zona horaria de la clínica (R20). Si el nacimiento se
 * conoce solo por mes o año, la edad es aproximada y se marca con «aprox.».
 */
final class PatientAge
{
    public static function label(?CarbonImmutable $birthDate, string $precision, ?CarbonImmutable $until = null, ?string $organizationId = null): ?string
    {
        if ($birthDate === null || $precision === 'unknown') {
            return null;
        }

        $timezone = $organizationId === null ? null : DB::table('organizations')->where('id', $organizationId)->value('timezone');
        $today = ($until ?? CarbonImmutable::now())->setTimezone(is_string($timezone) ? $timezone : 'UTC')->startOfDay();
        $birth = CarbonImmutable::create($birthDate->year, $birthDate->month, $birthDate->day, 0, 0, 0, $today->getTimezone());
        if ($birth->greaterThan($today)) {
            return null;
        }

        $months = (int) $birth->diffInMonths($today);
        $years = intdiv($months, 12);
        $rest = $months % 12;
        $text = match (true) {
            $years >= 1 && $rest > 0 && $precision !== 'year' => self::plural($years, 'año', 'años').' y '.self::plural($rest, 'mes', 'meses'),
            $years >= 1 => self::plural($years, 'año', 'años'),
            $months >= 1 => self::plural($months, 'mes', 'meses'),
            default => self::plural((int) $birth->diffInDays($today), 'día', 'días'),
        };

        return $precision === 'day' ? $text : "{$text} aprox.";
    }

    private static function plural(int $amount, string $one, string $many): string
    {
        return $amount.' '.($amount === 1 ? $one : $many);
    }
}
