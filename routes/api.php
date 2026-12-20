<?php

/*
|--------------------------------------------------------------------------
| API v1 (prefijo /api/v1 definido en bootstrap/app.php)
|--------------------------------------------------------------------------
| Cada módulo registra sus rutas en app/Modules/<Modulo>/Http/routes.php.
| El módulo nuevo se incluye automáticamente; no hay que tocar este archivo.
*/

foreach (glob(app_path('Modules/*/Http/routes.php')) ?: [] as $moduleRoutes) {
    require $moduleRoutes;
}
