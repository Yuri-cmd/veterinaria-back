<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | Duración de "Mantener sesión iniciada"
    |--------------------------------------------------------------------------
    |
    | Minutos de vida de la cookie de "recordarme". Laravel usa 400 días por defecto;
    | para un sistema clínico con estaciones compartidas se limita a 14 días.
    |
    */

    'remember_minutes' => (int) env('AUTH_REMEMBER_MINUTES', 20160),

    /*
    |--------------------------------------------------------------------------
    | Verificación en dos pasos (TOTP)
    |--------------------------------------------------------------------------
    |
    | `mfa_required_roles` son los roles sensibles que deben activarla. Mientras `mfa_enforced` sea falso solo se
    | informa en /auth/me (`mfa.required`); en producción debe ser verdadero y el frontend debe ofrecer el alta,
    | porque con la exigencia activa un usuario obligado sin MFA solo puede usar /auth/*.
    |
    */
    'mfa_enforced' => (bool) env('AUTH_MFA_ENFORCED', false),
    'mfa_required_roles' => ['clinic_admin', 'medical_director'],
    'mfa_issuer' => env('MFA_ISSUER', 'VMS Veterinaria'),
    'mfa_pending_minutes' => 5,

    /*
    |--------------------------------------------------------------------------
    | Estaciones compartidas: bloqueo por inactividad y PIN (R13)
    |--------------------------------------------------------------------------
    |
    | `idle_lock_minutes` es el valor por defecto; cada organización fija el suyo (0 = sin bloqueo). El bloqueo lo
    | decide el servidor: con la sesión bloqueada la API responde 423 salvo para ver la sesión, desbloquear o salir.
    | El PIN solo desbloquea una sesión ya iniciada por su dueño; nunca sirve para iniciar sesión.
    |
    */
    'idle_lock_minutes' => (int) env('AUTH_IDLE_LOCK_MINUTES', 15),
    'session_touch_seconds' => 60,

];
