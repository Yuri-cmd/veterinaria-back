<?php

namespace App\Modules\Privacy\Domain;

use App\Modules\Organization\Domain\PeruHolidays;
use Carbon\CarbonImmutable;

/** Días hábiles: de lunes a viernes, sin feriados nacionales. */
final class BusinessDays
{
    public static function add(CarbonImmutable $from, int $days): CarbonImmutable
    {
        $date = $from->startOfDay();
        while ($days > 0) {
            $date = $date->addDay();
            if (self::isBusinessDay($date)) {
                $days--;
            }
        }

        return $date;
    }

    public static function isBusinessDay(CarbonImmutable $date): bool
    {
        return ! $date->isWeekend() && PeruHolidays::nameOf($date) === null;
    }

    /** Días hábiles que faltan hasta `to` (negativo si ya pasó). */
    public static function between(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $from = $from->startOfDay();
        $to = $to->startOfDay();
        if ($to->equalTo($from)) {
            return 0;
        }
        $sign = $to->greaterThan($from) ? 1 : -1;
        [$start, $end] = $sign === 1 ? [$from, $to] : [$to, $from];
        $count = 0;
        for ($day = $start->addDay(); $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            if (self::isBusinessDay($day)) {
                $count++;
            }
        }

        return $sign * $count;
    }
}
