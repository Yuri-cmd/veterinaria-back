<?php

namespace App\Modules\Inbox\Http\Controllers;

use App\Core\Tasks\Inbox;
use App\Core\Tasks\TaskStatus;
use App\Modules\Inbox\Http\Controllers\Concerns\ResolvesInboxUser;
use App\Modules\Inbox\Http\Requests\ListTasksRequest;
use App\Modules\Inbox\Http\Resources\AlertResource;
use App\Modules\Inbox\Http\Resources\TaskResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Bandeja de trabajo de la persona en la sede activa: tareas y alertas suyas o de sus roles. */
final class InboxController
{
    use ResolvesInboxUser;

    public function __construct(private readonly Inbox $inbox) {}

    /** Contadores para la campana de la barra superior. */
    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->inbox->summary($this->user($request))]);
    }

    /**
     * Pendientes (por defecto): urgentes y vencidas primero. Cerradas: las más recientes primero.
     */
    public function tasks(ListTasksRequest $request): AnonymousResourceCollection
    {
        $query = $this->inbox->tasks($this->user($request));

        if ($request->string('status')->toString() === 'closed') {
            $query->whereNotIn('status', TaskStatus::pendingValues())->orderByDesc('completed_at')->orderByDesc('id');
        } else {
            $query->whereIn('status', TaskStatus::pendingValues())
                ->orderByRaw("field(priority, 'urgent', 'high', 'normal', 'low')")
                ->orderByRaw('due_at is null')
                ->orderBy('due_at')
                ->orderBy('id');
        }

        return TaskResource::collection($query->limit(100)->get());
    }

    /** Alertas vigentes: primero las críticas y sin confirmar. */
    public function alerts(Request $request): AnonymousResourceCollection
    {
        $alerts = $this->inbox->alerts($this->user($request))
            ->where(fn ($query) => $query->whereNull('acknowledged_at')->orWhere('acknowledged_at', '>', now()->subDay()))
            ->orderByRaw('acknowledged_at is not null')
            ->orderByRaw("field(severity, 'critical', 'warning', 'info')")
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return AlertResource::collection($alerts);
    }
}
