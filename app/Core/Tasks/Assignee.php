<?php

namespace App\Core\Tasks;

use InvalidArgumentException;

/** A quién va una tarea o alerta: una persona concreta o todas las que tengan un rol. */
final readonly class Assignee
{
    private function __construct(
        public ?string $userId,
        public ?string $role,
    ) {}

    public static function user(string $userId): self
    {
        return new self($userId, null);
    }

    public static function role(string $role): self
    {
        if (trim($role) === '') {
            throw new InvalidArgumentException('El rol no puede estar vacío.');
        }

        return new self(null, $role);
    }
}
