<?php

/**
 * Mensajes de validación en español (subconjunto que usa la API). Lo que falte cae en inglés (fallback).
 */
return [
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'email' => ':attribute debe ser un correo válido.',
    'max' => [
        'string' => ':attribute no puede tener más de :max caracteres.',
        'array' => ':attribute no puede tener más de :max elementos.',
    ],
    'min' => [
        'string' => ':attribute debe tener al menos :min caracteres.',
        'array' => ':attribute debe tener al menos :min elementos.',
    ],
    'required' => 'Completa :attribute.',
    'string' => ':attribute debe ser texto.',
    'boolean' => ':attribute debe ser verdadero o falso.',
    'date' => ':attribute no es una fecha válida.',
    'integer' => ':attribute debe ser un número entero.',
    'in' => ':attribute no es válido.',
    'password' => [
        'letters' => ':attribute debe incluir al menos una letra.',
        'mixed' => ':attribute debe incluir mayúsculas y minúsculas.',
        'numbers' => ':attribute debe incluir al menos un número.',
        'symbols' => ':attribute debe incluir al menos un símbolo.',
        'uncompromised' => ':attribute apareció en una filtración de datos. Elige otra.',
    ],
    'attributes' => [
        'email' => 'el correo',
        'password' => 'la contraseña',
        'code' => 'el código',
        'token' => 'el enlace',
        'per_page' => 'el tamaño de página',
        'from' => 'la fecha inicial',
        'to' => 'la fecha final',
    ],
];
