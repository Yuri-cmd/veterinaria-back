<?php

namespace App\Modules\Privacy\Domain;

/** Derechos ARCO: acceso, rectificación, cancelación y oposición. */
enum PrivacyRequestType: string
{
    case Access = 'access';
    case Rectification = 'rectification';
    case Cancellation = 'cancellation';
    case Opposition = 'opposition';

    public function label(): string
    {
        return match ($this) {
            self::Access => 'Acceso: saber qué datos tenemos',
            self::Rectification => 'Rectificación: corregir un dato',
            self::Cancellation => 'Cancelación: eliminar sus datos',
            self::Opposition => 'Oposición: que no se usen sus datos',
        };
    }

    /** Días hábiles para responder (configurables en config/privacy.php). */
    public function termDays(): int
    {
        return (int) config("privacy.deadlines.{$this->value}", 10);
    }
}
