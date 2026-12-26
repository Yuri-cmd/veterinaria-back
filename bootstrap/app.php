<?php

use App\Core\Features\RequireFeature;
use App\Core\Http\Middleware\AssignRequestId;
use App\Core\Http\ProblemDetails;
use App\Core\Tenancy\ResolveTenant;
use App\Modules\Auth\Http\Middleware\EnforceMfaEnrollment;
use App\Modules\Auth\Http\Middleware\ManageSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    // Los canales privados autorizan con la misma sesión de la SPA (cookie + Sanctum) bajo /api/v1/broadcasting/auth.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api/v1', 'middleware' => ['api', 'auth:sanctum']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Cada respuesta lleva X-Request-Id para correlacionar logs y soporte (R17).
        $middleware->prepend(AssignRequestId::class);
        $middleware->statefulApi();
        $middleware->alias(['tenant' => ResolveTenant::class, 'feature' => RequireFeature::class]);
        // Quien debe tener MFA y no la tiene solo ve /auth/*. (Sanctum ya invalida las demás sesiones al cambiar la contraseña.)
        $middleware->api(append: [ManageSession::class, EnforceMfaEnrollment::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Errores de la API en formato RFC 9457 (application/problem+json).
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ProblemDetails::fromException($exception, $request);
        });
    })->create();
