<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proveedores de mensajería por canal
    |--------------------------------------------------------------------------
    |
    | El sistema depende solo de App\Core\Messaging\Contracts\MessagingProvider.
    | Hoy solo hay correo; WhatsApp y SMS (H06) son una implementación más y una
    | línea aquí. Un canal sin proveedor no envía: sus mensajes quedan suprimidos.
    |
    */

    'providers' => [
        'email' => env('MESSAGING_EMAIL_PROVIDER', 'mail'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reintentos
    |--------------------------------------------------------------------------
    |
    | Intentos máximos y minutos de espera entre cada uno. Agotados, el mensaje
    | pasa a «fallido» y queda a la vista; nunca se reenvía por su cuenta.
    |
    */

    'max_attempts' => (int) env('MESSAGING_MAX_ATTEMPTS', 3),

    'backoff_minutes' => [5, 30, 120],

    /*
    |--------------------------------------------------------------------------
    | Horario permitido de envío (hora local de la clínica)
    |--------------------------------------------------------------------------
    */

    'send_from' => env('MESSAGING_SEND_FROM', '08:00'),

    'send_until' => env('MESSAGING_SEND_UNTIL', '20:00'),

    /*
    |--------------------------------------------------------------------------
    | Recordatorios de cita
    |--------------------------------------------------------------------------
    |
    | Valor global; una clínica podrá ajustarlo en H06 (el de la clínica manda).
    | `minimum_minutes` evita avisar de una cita que empieza en minutos.
    |
    */

    'reminders' => [
        'enabled' => (bool) env('REMINDERS_ENABLED', true),
        'hours_before' => (int) env('REMINDERS_HOURS_BEFORE', 24),
        'minimum_minutes' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Avisos de refuerzo (vacunas y desparasitaciones)
    |--------------------------------------------------------------------------
    |
    | Días antes de la fecha en que se avisa al tutor. Lo ya vencido no se avisa.
    |
    */

    'preventive_reminders' => [
        'enabled' => (bool) env('PREVENTIVE_REMINDERS_ENABLED', true),
        'days_before' => (int) env('PREVENTIVE_REMINDERS_DAYS_BEFORE', 7),
    ],

];
