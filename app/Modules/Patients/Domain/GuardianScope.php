<?php

namespace App\Modules\Patients\Domain;

/** Lo que una persona vinculada a un paciente puede hacer. Cada alcance se concede por separado: recoger no implica recibir información. */
enum GuardianScope: string
{
    case PickUp = 'pick_up';
    case ReceiveInfo = 'receive_info';
    case ReceiveResults = 'receive_results';
    case AuthorizeProcedures = 'authorize_procedures';

    /** Columna de `patient_owners` donde se guarda el permiso. */
    public function column(): string
    {
        return 'can_'.$this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::PickUp => 'Recoger al paciente',
            self::ReceiveInfo => 'Recibir información',
            self::ReceiveResults => 'Recibir resultados',
            self::AuthorizeProcedures => 'Autorizar procedimientos',
        };
    }
}
