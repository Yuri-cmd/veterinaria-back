<?php

namespace App\Core\Audit;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Los modelos de bitácora solo sirven para leer. Se escribe únicamente con AuditLogger, SecurityEventLogger o
 * AccessLogger; cualquier intento de crear, modificar o borrar desde Eloquent falla (la base de datos lo rechaza
 * también con triggers).
 *
 * @mixin Model
 */
trait ReadOnlyRecord
{
    public static function bootReadOnlyRecord(): void
    {
        $deny = static function (Model $model): never {
            throw new LogicException($model::class.' es un registro de solo lectura y solo inserción.');
        };

        static::creating($deny);
        static::updating($deny);
        static::deleting($deny);
    }

    public function getIncrementing(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }
}
