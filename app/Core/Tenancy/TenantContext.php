<?php

namespace App\Core\Tenancy;

use Closure;

/**
 * Contexto de tenant de la petición (o del job) en curso: organización, sede activa y sedes permitidas.
 *
 * Se registra como `scoped`, así que se reinicia en cada petición y en cada job de cola.
 * Sin organización en el contexto, los modelos de negocio no devuelven nada (falla cerrado).
 */
final class TenantContext
{
    private ?string $organizationId = null;

    private ?string $branchId = null;

    /** @var list<string>|null null = todas las sedes de la organización */
    private ?array $allowedBranchIds = null;

    public function organizationId(): ?string
    {
        return $this->organizationId;
    }

    public function branchId(): ?string
    {
        return $this->branchId;
    }

    /**
     * @return list<string>|null null = sin restricción de sede dentro de la organización
     */
    public function allowedBranchIds(): ?array
    {
        return $this->allowedBranchIds;
    }

    public function hasOrganization(): bool
    {
        return $this->organizationId !== null;
    }

    /**
     * @param  list<string>|null  $allowedBranchIds
     */
    public function set(?string $organizationId, ?string $branchId = null, ?array $allowedBranchIds = null): void
    {
        $this->organizationId = $organizationId;
        $this->branchId = $branchId;
        $this->allowedBranchIds = $allowedBranchIds;
    }

    public function clear(): void
    {
        $this->set(null);
    }

    /**
     * Ejecuta un bloque dentro de una organización (seeders, comandos, jobs) y restaura el contexto previo.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(string $organizationId, Closure $callback, ?string $branchId = null): mixed
    {
        $previous = [$this->organizationId, $this->branchId, $this->allowedBranchIds];
        $this->set($organizationId, $branchId, null);

        try {
            return $callback();
        } finally {
            $this->set(...$previous);
        }
    }
}
