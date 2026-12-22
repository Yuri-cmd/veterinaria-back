<?php

namespace App\Core\Concurrency;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Bloqueo optimista (R2). Cada modificación sube `lock_version`; quien edita envía la versión que vio y
 * `saveWithVersion()` rechaza el guardado (409 con los campos en conflicto) si otra persona guardó antes.
 * La tabla necesita la columna: `$table->lockVersion()`.
 *
 * @mixin Model
 */
trait HasLockVersion
{
    public static function bootHasLockVersion(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('lock_version') === null) {
                $model->setAttribute('lock_version', 0);
            }
        });
        static::updating(function (Model $model): void {
            $model->setAttribute('lock_version', (int) $model->getOriginal('lock_version') + 1);
        });
    }

    public function lockVersion(): int
    {
        return (int) $this->getAttribute('lock_version');
    }

    /**
     * Guarda solo si nadie modificó el registro desde la versión que vio la persona.
     *
     * @param  array<string, mixed>  $submitted  Lo que envió la persona, para mostrarle en qué difiere de lo actual.
     */
    public function saveWithVersion(int $expected, array $submitted = []): void
    {
        DB::transaction(function () use ($expected, $submitted): void {
            $current = static::query()->whereKey($this->getKey())->lockForUpdate()->first();

            if ($current === null) {
                throw (new ModelNotFoundException)->setModel(static::class, [(string) $this->getKey()]);
            }
            if ((int) $current->getAttribute('lock_version') !== $expected) {
                throw StaleRecord::for($current, $expected, $submitted);
            }

            $this->save();
        });
    }
}
