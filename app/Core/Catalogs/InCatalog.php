<?php

namespace App\Core\Catalogs;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Regla: el valor es un código activo del catálogo para la organización activa (opcionalmente, hijo de un padre). */
final class InCatalog implements ValidationRule
{
    public function __construct(private readonly string $catalog, private readonly ?string $parentCode = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! app(Catalogs::class)->isValid($this->catalog, $value, $this->parentCode)) {
            $fail('Elige una opción de la lista.');
        }
    }
}
