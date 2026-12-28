<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Plazos para atender las solicitudes de datos personales (derechos ARCO)
    |--------------------------------------------------------------------------
    |
    | Días hábiles desde que se recibe la solicitud. Son los plazos del reglamento de la Ley 29733 tal como
    | se entendieron al diseñar el sistema: VALIDAR con el área legal antes de comercializar (ver
    | docs/07-pendientes-validacion.md). Cambiarlos aquí no exige tocar el código.
    |
    */

    'deadlines' => [
        'access' => 20,
        'rectification' => 10,
        'cancellation' => 10,
        'opposition' => 10,
    ],

    /** Rol al que se le abre la tarea de atender cada solicitud. */
    'task_role' => 'clinic_admin',

];
