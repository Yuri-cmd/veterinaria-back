<?php

namespace App\Modules\Documents\Domain;

enum TemplateCategory: string
{
    case Consent = 'consent';
    case Report = 'report';
    case Certificate = 'certificate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Consent => 'Consentimiento',
            self::Report => 'Informe',
            self::Certificate => 'Constancia o certificado',
            self::Other => 'Otro',
        };
    }
}
