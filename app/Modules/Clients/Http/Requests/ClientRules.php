<?php

namespace App\Modules\Clients\Http\Requests;

/** Reglas de forma compartidas por el alta y la edición de un cliente. */
final class ClientRules
{
    /**
     * @return array<string, mixed>
     */
    public static function nested(): array
    {
        return [
            'contacts' => ['sometimes', 'array', 'max:10'],
            'contacts.*.type' => ['required', 'string', 'in:phone,whatsapp,email'],
            'contacts.*.value' => ['required', 'string', 'max:190'],
            'contacts.*.label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'contacts.*.is_primary' => ['sometimes', 'boolean'],
            'addresses' => ['sometimes', 'array', 'max:5'],
            'addresses.*.label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'addresses.*.line' => ['required', 'string', 'min:3', 'max:250'],
            'addresses.*.ubigeo_code' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'addresses.*.reference' => ['sometimes', 'nullable', 'string', 'max:200'],
            'addresses.*.is_primary' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function preferences(): array
    {
        return [
            'preferred_channel' => ['sometimes', 'nullable', 'string', 'in:phone,whatsapp,email,sms'],
            'preferred_schedule' => ['sometimes', 'nullable', 'string', 'max:200'],
            'operational_opt_in' => ['sometimes', 'boolean'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'addresses.*.ubigeo_code.regex' => 'El ubigeo son 6 dígitos.',
            'addresses.*.line.required' => 'Escribe la dirección.',
            'contacts.*.value.required' => 'Escribe el teléfono o el correo.',
        ];
    }
}
