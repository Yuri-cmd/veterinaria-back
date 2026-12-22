<?php

namespace App\Modules\Organization\Domain;

enum AreaKind: string
{
    case Reception = 'reception';
    case Consultation = 'consultation';
    case Emergency = 'emergency';
    case Hospitalization = 'hospitalization';
    case Surgery = 'surgery';
    case Laboratory = 'laboratory';
    case Imaging = 'imaging';
    case Pharmacy = 'pharmacy';
    case Grooming = 'grooming';
    case Boarding = 'boarding';
    case Isolation = 'isolation';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Reception => 'Recepción',
            self::Consultation => 'Consulta',
            self::Emergency => 'Emergencias',
            self::Hospitalization => 'Hospitalización',
            self::Surgery => 'Cirugía',
            self::Laboratory => 'Laboratorio',
            self::Imaging => 'Imágenes',
            self::Pharmacy => 'Farmacia',
            self::Grooming => 'Peluquería',
            self::Boarding => 'Hospedaje',
            self::Isolation => 'Aislamiento',
            self::Other => 'Otra',
        };
    }
}
