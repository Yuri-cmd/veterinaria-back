<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Core\Support\SupportAccess;
use App\Core\Support\SupportAccessGrant;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Acceso de emergencia: el personal de la plataforma lo abre (`platform.support.break_glass`); la administración de la
 * clínica ve quién entró y puede revocarlo (`admin.organization.manage`).
 */
class SupportAccessController extends Controller
{
    public function __construct(private readonly SupportAccess $support) {}

    /** Plataforma: abrir un acceso a una clínica. */
    public function open(Request $request): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'max:500'],
            'minutes' => ['sometimes', 'integer', 'min:5', 'max:'.SupportAccess::MAX_MINUTES],
        ]);
        /** @var User $user */
        $user = $request->user();
        $grant = $this->support->grant($user, $data['organization_id'], $data['reason'], (int) ($data['minutes'] ?? SupportAccess::DEFAULT_MINUTES));

        return response()->json(['data' => $this->payload($grant)], 201);
    }

    /** Plataforma: el acceso vigente propio, si lo hay. */
    public function current(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $grant = $this->support->activeFor($user);

        return response()->json(['data' => $grant === null ? null : $this->payload($grant)]);
    }

    /** Plataforma: cerrar el propio acceso. */
    public function close(Request $request, string $grant): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->support->revoke(SupportAccessGrant::query()->where('user_id', $user->id)->whereKey($grant)->firstOrFail(), $user);

        return response()->noContent();
    }

    /** Clínica: accesos de soporte recientes a su organización. */
    public function index(): JsonResponse
    {
        $organizationId = app(TenantContext::class)->organizationId();
        $grants = SupportAccessGrant::query()->where('organization_id', $organizationId)->latest('created_at')->limit(50)->get();
        $names = User::query()->whereIn('id', $grants->pluck('user_id'))->pluck('name', 'id');

        return response()->json(['data' => $grants->map(fn (SupportAccessGrant $grant): array => [...$this->payload($grant), 'support_user' => $names[$grant->user_id] ?? null])->values()]);
    }

    /** Clínica: revocar un acceso de soporte a su organización. */
    public function revoke(Request $request, string $grant): Response
    {
        $organizationId = app(TenantContext::class)->organizationId();
        /** @var User $user */
        $user = $request->user();
        $this->support->revoke(SupportAccessGrant::query()->where('organization_id', $organizationId)->whereKey($grant)->firstOrFail(), $user);

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SupportAccessGrant $grant): array
    {
        return [
            'id' => $grant->id,
            'organization_id' => $grant->organization_id,
            'reason' => $grant->reason,
            'expires_at' => $grant->expires_at->toIso8601ZuluString('microsecond'),
            'revoked_at' => $grant->revoked_at?->toIso8601ZuluString('microsecond'),
            'active' => $grant->isActive(),
        ];
    }
}
