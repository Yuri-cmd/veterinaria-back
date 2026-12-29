<?php

return [
    // 'basic' (solo para desarrollo y pruebas) o 'clamav'. En producción 'basic' no da por limpio ningún archivo.
    'scanner' => env('FILES_SCANNER', 'basic'),
    'clamav' => ['socket' => env('CLAMAV_SOCKET', 'tcp://127.0.0.1:3310'), 'timeout' => 30],

    // Conexión de cola del escaneo: 'sync' escanea al subir; en producción conviene 'redis' con un worker.
    'scan_connection' => env('FILES_SCAN_CONNECTION', 'sync'),

    'max_image_pixels' => 40_000_000,

    // MIME real permitido => [extensión con la que se guarda, tamaño máximo en KB].
    'types' => [
        'image/jpeg' => ['jpg', 15360],
        'image/png' => ['png', 15360],
        'image/webp' => ['webp', 15360],
        'application/pdf' => ['pdf', 20480],
        'application/dicom' => ['dcm', 51200],
    ],
];
