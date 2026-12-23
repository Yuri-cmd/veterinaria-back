<?php

namespace App\Modules\Auth\Http\Resources;

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Auth\Application\BuildSessionPayload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AuthUserResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, name: string, email: string, is_platform_admin: bool, support_access: array{id: string, organization_id: string, organization_name: string, reason: string, expires_at: string}|null,
     *     organization: array{id: string, name: string, ruc: string, timezone: string, currency: string, locale: string}|null,
     *     branches: list<array{id: string, name: string, code: string}>,
     *     active_branch_id: string|null,
     *     roles: list<string>, permissions: list<string>, features: list<string>, features_read_only: list<string>,
     *     mfa: array{enabled: bool, required: bool, enrollment_required: bool},
     *     security: array{pin_enabled: bool, idle_lock_minutes: int, locked: bool}
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return app(BuildSessionPayload::class)->handle($user, app(TenantContext::class)->branchId());
    }
}
