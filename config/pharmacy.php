<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Peso desactualizado (R4)
    |--------------------------------------------------------------------------
    |
    | Si el último pesaje del paciente es más antiguo que estos días, la receta avisa que la dosis por kilo se calculó
    | con un peso viejo. Es un aviso: no bloquea la emisión.
    |
    */

    'stale_weight_days' => (int) env('PHARMACY_STALE_WEIGHT_DAYS', 30),

];
