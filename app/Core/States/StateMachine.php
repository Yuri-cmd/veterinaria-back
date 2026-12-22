<?php

namespace App\Core\States;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Único camino para cambiar el estado de un registro: valida la transición, guarda, deja una entrada
 * "status.changed" con su motivo en la bitácora y emite StateChanged, todo en la misma transacción.
 */
final class StateMachine
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  int|null  $expectedVersion  Versión que vio la persona (bloqueo optimista), si el modelo lo usa.
     */
    public function transition(Model $model, string $attribute, State $to, ?string $reason = null, ?int $expectedVersion = null): void
    {
        $from = $model->getAttribute($attribute);

        if (! $from instanceof State) {
            throw new LogicException("El atributo {$attribute} de ".$model::class.' debe tener un cast a un enum que implemente State.');
        }
        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new ApiProblem(
                409,
                "No se puede pasar de «{$from->label()}» a «{$to->label()}».",
                'invalid_transition',
                'Cambio de estado no permitido',
                ['from' => $from->value, 'to' => $to->value, 'allowed' => array_map(fn (State $state): string|int => $state->value, $from->allowedTransitions())],
            );
        }

        DB::transaction(function () use ($model, $attribute, $from, $to, $reason, $expectedVersion): void {
            $model->setAttribute($attribute, $to);
            $audited = method_exists($model, 'auditNextChangeAs');
            if ($audited) {
                $model->auditNextChangeAs('status.changed', $reason);
            }

            // Con la versión vista se guarda con bloqueo optimista (modelos con HasLockVersion).
            if ($expectedVersion !== null && method_exists($model, 'saveWithVersion')) {
                $model->saveWithVersion($expectedVersion);
            } else {
                $model->save();
            }

            if (! $audited) {
                $this->audit->record(
                    'status.changed',
                    $model->getMorphClass(),
                    (string) $model->getKey(),
                    [$attribute => $from->value],
                    [$attribute => $to->value],
                    $reason,
                );
            }

            StateChanged::dispatch($model, $attribute, $from, $to, $reason);
        });
    }
}
