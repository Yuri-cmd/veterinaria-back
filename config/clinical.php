<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Registro tardío (R3)
    |--------------------------------------------------------------------------
    |
    | Si una consulta se registra más de estos minutos después de que ocurrió, queda marcada como «registro tardío»
    | y exige un motivo. El reloj del servidor es la verdad: nunca el del navegador.
    |
    */

    'late_after_minutes' => (int) env('CLINICAL_LATE_AFTER_MINUTES', 60),

];
