<?php

namespace App\Modules\Documents\Domain;

enum TemplateCategory: string
{
    case Consent = 'consent';
    case Report = 'report';
    case Certificate = 'certificate';
    /** El texto de las vacunas sale del carné: no se edita a mano. */
    case Vaccination = 'vaccination';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Consent => 'Consentimiento',
            self::Report => 'Informe',
            self::Certificate => 'Constancia o certificado',
            self::Vaccination => 'Certificado de vacunación',
            self::Other => 'Otro',
        };
    }
}
