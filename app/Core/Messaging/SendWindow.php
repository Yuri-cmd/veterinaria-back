<?php

namespace App\Core\Messaging;

use Carbon\CarbonImmutable;

/** Horario permitido de envío en hora local de la clínica (por defecto de 08:00 a 20:00): nadie recibe un aviso de madrugada. */
final class SendWindow
{
    public function allows(CarbonImmutable $moment, string $timezone): bool
    {
        $local = $moment->setTimezone($timezone);

        return $local >= $this->at($local, (string) config('messaging.send_from')) && $local < $this->at($local, (string) config('messaging.send_until'));
    }

    /** El próximo momento en que se puede enviar: ahora si ya se puede, o la apertura de la ventana (hoy o mañana). */
    public function nextStart(CarbonImmutable $moment, string $timezone): CarbonImmutable
    {
        $local = $moment->setTimezone($timezone);
        if ($this->allows($moment, $timezone)) {
            return $moment;
        }
        $opening = $this->at($local, (string) config('messaging.send_from'));

        return ($local < $opening ? $opening : $opening->addDay())->utc();
    }

    private function at(CarbonImmutable $local, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($local->toDateString().' '.$time.':00', $local->getTimezone());
    }
}
