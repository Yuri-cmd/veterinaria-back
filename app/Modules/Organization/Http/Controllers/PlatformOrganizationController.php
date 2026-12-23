<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Core\Features\FeatureCatalog;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Listado de clínicas para el personal de la plataforma (`platform.plans.manage`). */
class PlatformOrganizationController extends Controller
{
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
