<?php

namespace App\Modules\Admission\Application\Events;

use Closure;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Algo cambió en la cola de admisión de una sede. Viaja sin datos personales: solo avisa para que las pantallas
 * abiertas vuelvan a pedir la cola a la API, que sí valida permisos y sede.
 */
final class AdmissionQueueChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $branchId,
        public readonly string $admissionId,
    ) {}

    /**
     * Programa el aviso para cuando la transacción termine (si se revierte, no sale). El tiempo real es un
     * complemento: si el servidor de Reverb no responde, la operación de la admisión no falla (las pantallas siguen
     * refrescándose por sondeo) y el error se registra para que soporte lo vea.
     *
     * @param  Closure(): void  $sent  Se llama al terminar, para que quien programó pueda programar otro aviso.
     */
    public static function notify(string $organizationId, string $branchId, string $admissionId, Closure $sent): void
    {
        DB::afterCommit(function () use ($organizationId, $branchId, $admissionId, $sent): void {
            $sent();

            try {
                self::dispatch($organizationId, $branchId, $admissionId);
            } catch (Throwable $error) {
                report($error);
            }
        });
    }

    public static function channelName(string $organizationId, string $branchId): string
    {
        return "admission.queue.{$organizationId}.{$branchId}";
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::channelName($this->organizationId, $this->branchId))];
    }

    public function broadcastAs(): string
    {
        return 'queue.changed';
    }

    /**
     * @return array{admission_id: string}
     */
    public function broadcastWith(): array
    {
        return ['admission_id' => $this->admissionId];
    }
}
