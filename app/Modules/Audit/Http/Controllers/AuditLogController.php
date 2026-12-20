<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Models\SecurityEvent;
use App\Modules\Audit\Http\Requests\ListAuditRequest;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/**
 * Consulta de la bitácora para el rol auditor y la administración. Solo lectura y siempre dentro de la
 * organización activa (el filtro lo pone el global scope).
 */
final class AuditLogController
{
    public function logs(ListAuditRequest $request): JsonResponse
    {
        $query = AuditLog::query()->orderByDesc('seq');

        $this->filterCommon($query, $request);

        foreach (['action', 'auditable_type', 'auditable_id'] as $column) {
            if ($request->filled($column)) {
                $query->where($column, (string) $request->string($column));
            }
        }

        return $this->respond($query->cursorPaginate($request->integer('per_page', 25))->withQueryString());
    }

    public function securityEvents(ListAuditRequest $request): JsonResponse
    {
        $query = SecurityEvent::query()->orderByDesc('occurred_at')->orderByDesc('id');

        $this->filterCommon($query, $request);

        foreach (['type', 'severity'] as $column) {
            if ($request->filled($column)) {
                $query->where($column, (string) $request->string($column));
            }
        }

        return $this->respond($query->cursorPaginate($request->integer('per_page', 25))->withQueryString());
    }

    /**
     * @param  Builder<AuditLog>|Builder<SecurityEvent>  $query
     */
    private function filterCommon(Builder $query, ListAuditRequest $request): void
    {
        if ($request->filled('user_id')) {
            $query->where('user_id', (string) $request->string('user_id'));
        }

        if ($request->filled('from')) {
            $query->where('occurred_at', '>=', $request->date('from')->utc());
        }

        if ($request->filled('to')) {
            $query->where('occurred_at', '<=', $request->date('to')->utc());
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  CursorPaginator<int, TModel>  $page
     */
    private function respond(CursorPaginator $page): JsonResponse
    {
        return response()->json([
            'data' => $page->items(),
            'meta' => ['per_page' => $page->perPage(), 'has_more' => $page->hasMorePages(), 'next_cursor' => $page->nextCursor()?->encode()],
        ]);
    }
}
