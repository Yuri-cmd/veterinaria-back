<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proveedor de IA por defecto
    |--------------------------------------------------------------------------
    |
    | El sistema depende solo de App\Core\Ai\Contracts\AiProvider. Cambiar de
    | proveedor es cambiar AI_DRIVER (gemini | openai); no hay que tocar código.
    |
    */

    'default' => env('AI_DRIVER', 'gemini'),

    'timeout' => (int) env('AI_TIMEOUT', 30),

    'drivers' => [
        'gemini' => [
            'api_key' => env('API_KEY_GEMINI'),
            'model' => env('AI_GEMINI_MODEL', 'gemini-flash-latest'),
            'base_url' => env('AI_GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        ],
        'openai' => [
            'api_key' => env('API_KEY_OPENAI'),
            'model' => env('AI_OPENAI_MODEL', 'gpt-4o-mini'),
            'base_url' => env('AI_OPENAI_BASE_URL', 'https://api.openai.com'),
        ],
    ],

];
