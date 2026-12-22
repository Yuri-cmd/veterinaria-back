<?php

namespace App\Core\Http;

use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Error de negocio con un `code` estable que el frontend puede leer (p. ej. "mfa_enrollment_required").
 * Se responde como problem+json con el mismo `detail` que se le pasó.
 */
final class ApiProblem extends RuntimeException implements HttpExceptionInterface
{
    public function __construct(
        private readonly int $status,
        string $detail,
        public readonly string $problemCode,
        public readonly string $title = 'No se pudo completar la operación',
        /** @var array<string, mixed> Campos adicionales del problem+json (p. ej. versión actual y conflictos). */
        public readonly array $extensions = [],
    ) {
        parent::__construct($detail);
    }

    public function getStatusCode(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }
}
