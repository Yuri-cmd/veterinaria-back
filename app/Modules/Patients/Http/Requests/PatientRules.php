<?php

namespace App\Modules\Patients\Http\Requests;

/** Reglas compartidas por el alta y la edición. El detalle (catálogos, microchip, titulares) lo valida `SavePatient`. */
final class PatientRules
{
    /**
     * @return array<string, mixed>
     */
    public static function fields(): array
    {
        return [
            'breed' => ['sometimes', 'nullable', 'string', 'max:60'],
            'sex' => ['sometimes', 'nullable', 'string', 'max:30'],
            'reproductive_status' => ['sometimes', 'nullable', 'string', 'max:30'],
            'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'birth_precision' => ['sometimes', 'string', 'in:day,month,year,unknown'],
            'birth_estimated' => ['sometimes', 'boolean'],
            'color' => ['sometimes', 'nullable', 'string', 'max:100'],
            'microchip' => ['sometimes', 'nullable', 'string', 'max:30'],
            'tattoo' => ['sometimes', 'nullable', 'string', 'max:60'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'owners' => ['sometimes', 'array', 'min:1', 'max:8'],
            'owners.*.client_id' => ['required', 'string', 'size:26'],
            'owners.*.is_primary' => ['sometimes', 'boolean'],
            'owners.*.relationship' => ['sometimes', 'string', 'in:owner,family,caretaker,breeder,other'],
            'owners.*.can_pick_up' => ['sometimes', 'boolean'],
            'owners.*.can_receive_info' => ['sometimes', 'boolean'],
            'owners.*.can_receive_results' => ['sometimes', 'boolean'],
            'owners.*.can_authorize_procedures' => ['sometimes', 'boolean'],
            'owners.*.starts_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'owners.*.ends_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre del paciente.',
            'name.min' => 'El nombre tiene al menos 2 letras.',
            'species.required' => 'Elige la especie.',
            'owners.required' => 'El paciente necesita al menos un titular.',
            'owners.min' => 'El paciente necesita al menos un titular.',
            'birth_date.date_format' => 'La fecha de nacimiento no es válida.',
        ];
    }
}
