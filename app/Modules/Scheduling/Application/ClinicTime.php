<?php

namespace App\Modules\Scheduling\Application;

use App\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** La agenda se escribe en hora local de la clínica y se guarda en UTC. */
final class ClinicTime
{
    public function timezone(): string
    {
        $timezone = DB::table('organizations')->where('id', app(TenantContext::class)->organizationId())->value('timezone');

        return is_string($timezone) ? $timezone : 'America/Lima';
    }

    /** Fecha y hora locales ("2027-01-20", "09:30") → momento exacto. */
    public function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse("{$date} {$time}:00", $this->timezone());
    }

    public function local(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone($this->timezone());
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }
}
