<?php

namespace App\Core\Files;

enum ScanResult: string
{
    case Clean = 'clean';
    case Infected = 'infected';

    /** El antivirus no respondió: el archivo sigue sin poder descargarse. */
    case Pending = 'pending';

    public function label(): string
    {
        return match ($this) {
            self::Clean => 'Revisado',
            self::Infected => 'Rechazado',
            self::Pending => 'En revisión',
        };
    }
}
