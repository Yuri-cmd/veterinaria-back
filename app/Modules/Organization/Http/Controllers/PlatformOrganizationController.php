<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Features\FeatureCatalog;
use App\Http\Controllers\Controller;
use App\Modules\Auth\Application\Actions\RequestPasswordReset;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Http\Requests\OnboardOrganizationRequest;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Listado de clínicas para el personal de la plataforma (`platform.plans.manage`). */
class PlatformOrganizationController extends Controller
{
    /**
     * Alta de una clínica desde la plataforma: organización, primera sede, administrador y roles base.
     * El administrador no recibe contraseña: le llega un enlace para crear la suya.
     */
    public function store(OnboardOrganizationRequest $request, OnboardOrganization $onboard, RequestPasswordReset $invitation, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $result = $onboard->handle([
            'legal_name' => $data['legal_name'],
            'trade_name' => $data['trade_name'] ?? null,
            'ruc' => $data['ruc'],
            'branch_name' => $data['branch_name'],
            'branch_code' => mb_substr(Str::upper(Str::slug($data['branch_name'])) ?: 'PRINCIPAL', 0, 20),
            'admin_name' => $data['admin_name'],
            'admin_email' => $data['admin_email'],
            'plan' => $data['plan'],
        ]);
        $organization = $result['organization'];

        $audit->record('organization.created', 'organization', $organization->id, null, [
            'legal_name' => $organization->legal_name, 'ruc' => $organization->ruc, 'plan' => $data['plan'], 'admin_email' => $data['admin_email'],
        ], null, $organization->id);
        $invitation->handle($result['admin']);

        return response()->json(['data' => [
            'id' => $organization->id,
            'name' => $organization->getAttribute('trade_name') ?: $organization->legal_name,
            'ruc' => $organization->ruc,
            'admin_email' => $result['admin']->email,
        ]], 201);
    }

    public function index(): JsonResponse
    {
        $branches = DB::table('branches')->where('status', 'active')->select('organization_id', DB::raw('count(*) as total'))->groupBy('organization_id')->pluck('total', 'organization_id');
        $users = DB::table('users')->where('status', 'active')->whereNotNull('organization_id')
            ->select('organization_id', DB::raw('count(*) as total'))->groupBy('organization_id')->pluck('total', 'organization_id');
        $modules = DB::table('organization_features')->where('enabled', true)
            ->select('organization_id', DB::raw('count(*) as total'))->groupBy('organization_id')->pluck('total', 'organization_id');

        $rows = Organization::query()->orderBy('legal_name')->get()->map(function (Organization $organization) use ($branches, $users, $modules): array {
            $plan = (string) $organization->getAttribute('plan');

            return [
                'id' => $organization->id,
                'name' => $organization->getAttribute('trade_name') ?: $organization->getAttribute('legal_name'),
                'ruc' => $organization->getAttribute('ruc'),
                'status' => $organization->getAttribute('status'),
                'plan' => $plan,
                'plan_label' => FeatureCatalog::PLANS[$plan]['label'] ?? $plan,
                'branches' => ['used' => (int) ($branches[$organization->id] ?? 0), 'limit' => $organization->getAttribute('max_branches')],
                'users' => ['used' => (int) ($users[$organization->id] ?? 0), 'limit' => $organization->getAttribute('max_users')],
                'modules_enabled' => (int) ($modules[$organization->id] ?? 0),
            ];
        })->all();

        return response()->json(['data' => $rows, 'meta' => ['modules_total' => count(FeatureCatalog::FEATURES)]]);
    }
}
