<?php

namespace App\Core\Audit;

use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Datos de contexto que acompañan cada registro de trazabilidad: quién, desde dónde y en qué sede.
 */
final class RequestMetadata
{
    /**
     * @return array{user_id: string|null, branch_id: string|null, ip: string|null, user_agent: string|null, request_id: string|null}
     */
    public static function current(): array
    {
        $request = app()->bound('request') ? request() : null;
        $id = Auth::guard('web')->id();

        return [
            'user_id' => $id === null ? null : (string) $id,
            'branch_id' => app(TenantContext::class)->branchId(),
            'ip' => $request?->ip(),
            'user_agent' => $request === null ? null : Str::limit((string) $request->userAgent(), 255, ''),
            'request_id' => $request?->attributes->get('request_id'),
        ];
    }
}
