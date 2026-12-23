<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Core\Features\FeatureCatalog;
use App\Core\Features\Features;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Plan de la clínica activa: qué incluye, cuánto usa y qué módulos tiene. Solo consulta (cambiarlo es de la plataforma). */
class OrganizationPlanController extends Controller
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function show(Features $features): JsonResponse
    {
        $organizationId = (string) $this->tenant->organizationId();
        $organization = Organization::query()->whereKey($organizationId)->firstOrFail();
        $plan = (string) $organization->getAttribute('plan');

        $modules = [];
        foreach (FeatureCatalog::FEATURES as $key => $label) {
            $modules[] = ['key' => $key, 'label' => $label, 'status' => $features->status($key, $organizationId)];
        }

        return response()->json(['data' => [
            'plan' => $plan,
            'plan_label' => FeatureCatalog::PLANS[$plan]['label'] ?? $plan,
            'limits' => [
                'branches' => ['used' => $this->count('branches', $organizationId), 'limit' => $organization->getAttribute('max_branches')],
                'users' => ['used' => $this->count('users', $organizationId, true), 'limit' => $organization->getAttribute('max_users')],
                'storage_mb' => ['used' => null, 'limit' => $organization->getAttribute('storage_quota_mb')],
            ],
            'modules' => $modules,
        ]]);
    }

    private function count(string $table, string $organizationId, bool $onlyActive = false): int
    {
        $query = DB::table($table)->where('organization_id', $organizationId);
        if ($onlyActive) {
            $query->where('status', 'active');
        }

        return $query->count();
    }
}
