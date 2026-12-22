<?php

namespace App\Core\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Convierte excepciones de la API en respuestas RFC 9457 (application/problem+json).
 * Nunca expone detalles internos en errores 5xx: el detalle queda en el log con el request_id.
 */
final class ProblemDetails
{
    public static function fromException(Throwable $exception, Request $request): JsonResponse
    {
        [$status, $title, $detail, $extra] = self::describe($exception);

        $body = [
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => '/'.ltrim($request->path(), '/'),
            'request_id' => $request->attributes->get('request_id'),
        ] + $extra;

        $headers = $exception instanceof HttpExceptionInterface && $status < 500 ? $exception->getHeaders() : [];

        return response()->json($body, $status, $headers + ['Content-Type' => 'application/problem+json']);
    }

    /**
     * @return array{0: int, 1: string, 2: string, 3: array<string, mixed>}
     */
    private static function describe(Throwable $exception): array
    {
        return match (true) {
            $exception instanceof ApiProblem => [
                $exception->getStatusCode(), $exception->title, $exception->getMessage(), ['code' => $exception->problemCode] + $exception->extensions,
            ],
            $exception instanceof ValidationException => [
                422, 'Datos no válidos', 'Revisa los campos marcados.', ['errors' => $exception->errors()],
            ],
            $exception instanceof AuthenticationException => [
                401, 'No autenticado', 'Debes iniciar sesión para continuar.', [],
            ],
            $exception instanceof AuthorizationException => [
                403, 'Acceso denegado', 'No tienes permiso para esta operación.', [],
            ],
            $exception instanceof ModelNotFoundException => [
                404, 'No encontrado', 'El recurso solicitado no existe.', [],
            ],
            $exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500 => [
                $exception->getStatusCode(),
                self::titleFor($exception->getStatusCode()),
                self::detailFor($exception->getStatusCode()),
                [],
            ],
            default => [
                500, 'Error interno', 'Ocurrió un error inesperado. Informa el request_id a soporte.', [],
            ],
        };
    }

    private static function detailFor(int $status): string
    {
        return match ($status) {
            400 => 'La petición no es válida.',
            404 => 'La ruta solicitada no existe.',
            405 => 'El método HTTP no está permitido para esta ruta.',
            409 => 'La operación entra en conflicto con el estado actual del recurso.',
            419 => 'La sesión de seguridad venció. Recarga la página e inténtalo de nuevo.',
            429 => 'Has enviado demasiadas peticiones. Intenta más tarde.',
            default => 'La petición no pudo procesarse.',
        };
    }

    private static function titleFor(int $status): string
    {
        return match ($status) {
            400 => 'Petición incorrecta',
            404 => 'No encontrado',
            405 => 'Método no permitido',
            409 => 'Conflicto',
            419 => 'Sesión de seguridad vencida',
            429 => 'Demasiadas peticiones',
            default => 'Error de la petición',
        };
    }
}
