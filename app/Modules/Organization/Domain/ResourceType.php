<?php

namespace App\Modules\Organization\Domain;

enum ResourceType: string
{
    case ConsultingRoom = 'consulting_room';
    case OperatingRoom = 'operating_room';
    case ProcedureRoom = 'procedure_room';
    case Bed = 'bed';
    case Kennel = 'kennel';
    case Cage = 'cage';
    case GroomingTable = 'grooming_table';
    case Equipment = 'equipment';
    case Vehicle = 'vehicle';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ConsultingRoom => 'Consultorio',
            self::OperatingRoom => 'Quirófano',
            self::ProcedureRoom => 'Sala de procedimientos',
            self::Bed => 'Cama',
            self::Kennel => 'Canil',
            self::Cage => 'Jaula',
            self::GroomingTable => 'Mesa de peluquería',
            self::Equipment => 'Equipo',
            self::Vehicle => 'Vehículo',
            self::Other => 'Otro',
        };
    }
}
