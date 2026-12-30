<?php

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * Modelos que NO llevan BelongsToOrganization, con su justificación. Agregar uno aquí exige revisión.
 */
const MODELOS_SIN_TENANT = [
    'App\Modules\Organization\Models\Organization' => 'Es el tenant: la raíz del aislamiento.',
    'App\Modules\Auth\Models\UserSession' => 'Pertenece a un usuario y se consulta siempre acotada a user_id (el usuario ya es de una sola organización).',
];

/**
 * Rutas públicas o que no necesitan permiso de negocio. Todo lo demás debe declarar autenticación, tenant y `can:`.
 */
const RUTAS_ABIERTAS = [
    'api/v1/health' => 'Monitoreo; no expone datos.',
    'api/v1/auth/login' => 'Inicio de sesión.',
    'api/v1/auth/mfa/challenge' => 'Segundo paso del inicio de sesión (requiere la contraseña ya validada en la sesión).',
    'api/v1/auth/forgot-password' => 'Recuperación de contraseña; responde igual exista o no la cuenta.',
    'api/v1/auth/reset-password' => 'Recuperación de contraseña; exige el token del correo.',
    'sanctum/csrf-cookie' => 'Cookie CSRF.',
    'up' => 'Health check de Laravel.',
    '/' => 'Página base.',
];

/** Rutas con sesión pero sin permiso específico: cualquier usuario autenticado puede usarlas sobre sí mismo. */
const RUTAS_DE_SESION = [
    // El permiso depende de la entidad (cliente o paciente) y lo exige el controlador con Gate::authorize.
    'api/v1/merges',
    'api/v1/merges/{merge}/undo',
    'api/v1/auth/logout',
    'api/v1/auth/me',
    'api/v1/auth/mfa',
    'api/v1/auth/mfa/setup',
    'api/v1/auth/mfa/confirm',
    'api/v1/auth/mfa/disable',
    'api/v1/auth/mfa/recovery-codes',
    'api/v1/auth/sessions',
    'api/v1/auth/sessions/revoke-others',
    'api/v1/auth/sessions/{session}/revoke',
    'api/v1/auth/lock',
    'api/v1/auth/unlock',
    'api/v1/auth/pin',
    'api/v1/auth/pin/remove',
];

it('todo modelo de módulo usa BelongsToOrganization o está justificado en la lista blanca', function (): void {
    $archivos = glob(app_path('Modules/*/Models/*.php')) ?: [];

    expect($archivos)->not->toBeEmpty();

    foreach ($archivos as $archivo) {
        $modulo = basename(dirname($archivo, 2));
        $clase = "App\\Modules\\{$modulo}\\Models\\".basename($archivo, '.php');

        if (! is_subclass_of($clase, Model::class)) {
            continue;
        }

        $usaTrait = in_array(BelongsToOrganization::class, class_uses_recursive($clase), true);

        expect($usaTrait || array_key_exists($clase, MODELOS_SIN_TENANT))
            ->toBeTrue("{$clase} debe usar BelongsToOrganization o justificarse en MODELOS_SIN_TENANT.");
    }
});

it('toda ruta de la API exige autenticación, tenant y permiso, salvo las justificadas', function (): void {
    $rutas = collect(RouteFacade::getRoutes()->getRoutes())
        ->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/'));

    expect($rutas)->not->toBeEmpty();

    foreach ($rutas as $ruta) {
        $uri = $ruta->uri();

        if (array_key_exists($uri, RUTAS_ABIERTAS)) {
            continue;
        }

        $middleware = $ruta->gatherMiddleware();

        expect(in_array('auth:sanctum', $middleware, true))->toBeTrue("{$uri} debe exigir sesión.");
        // La autorización de canales no usa el tenant: cada canal valida clínica, sede y permiso (AdmissionQueueChannel).
        if ($uri === 'api/v1/broadcasting/auth') {
            continue;
        }

        expect(in_array('tenant', $middleware, true))->toBeTrue("{$uri} debe resolver el tenant.");

        if (in_array($uri, RUTAS_DE_SESION, true)) {
            continue;
        }

        $conPermiso = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:'));
        expect($conPermiso)->toBeTrue("{$uri} debe declarar un permiso con can:.");
    }
});
