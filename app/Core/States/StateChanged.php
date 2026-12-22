<?php

namespace App\Core\States;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/** Un registro cambió de estado. Los módulos lo escuchan para sus efectos (avisos, tareas, recordatorios). */
final class StateChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Model $model,
        public readonly string $attribute,
        public readonly State $from,
        public readonly State $to,
        public readonly ?string $reason,
    ) {}
}
