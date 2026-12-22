<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Core\Features\ApplyPlan;
use App\Core\Features\FeatureCatalog;
use App\Core\Features\Features;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Planes y módulos de cada clínica: solo el personal de la plataforma (`platform.plans.manage`). */
class PlatformPlanController extends Controller
{
    public function catalog(): JsonResponse
    {
        $plans = [];
        foreach (FeatureCatalog::PLANS as $key => $plan) {
            $plans[] = ['key' => $key, 'label' => $plan['label'], 'features' => $plan['features'], 'limits' => $plan['limits']];
        }
        $features = [];
        foreach (FeatureCatalog::FEATURES as $key => $label) {
            $features[] = ['key' => $key, 'label' => $label];
        }

        return response()->json(['data' => ['plans' => $plans, 'features' => $features]]);
    }

    public function show(string $organization, Features $features): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->organization($organization), $features)]);
    }

    public function setPlan(Request $request, string $organization, ApplyPlan $apply, Features $features): JsonResponse
    {
        $data = $request->validate(['plan' => ['required', Rule::in(array_keys(FeatureCatalog::PLANS))]]);
        $model = $this->organization($organization);
        $apply->handle($model->id, $data['plan']);

        return response()->json(['data' => $this->payload($model->refresh(), $features)]);
    }

    public function setFeature(Request $request, string $organization, ApplyPlan $apply, Features $features): JsonResponse
    {
        $data = $request->validate([
            'feature' => ['required', Rule::in(array_keys(FeatureCatalog::FEATURES))],
            'enabled' => ['required', 'boolean'],
        ]);
        $model = $this->organization($organization);
        $apply->setFeature($model->id, $data['feature'], (bool) $data['enabled']);

        return response()->json(['data' => $this->payload($model->refresh(), $features)]);
    }

    private function organization(string $id): Organization
    {
        return Organization::query()->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Organization $organization, Features $features): array
    {
        return [
            'organization_id' => $organization->id,
            'plan' => $organization->getAttribute('plan'),
            'limits' => [
                'max_branches' => $organization->getAttribute('max_branches'),
                'max_users' => $organization->getAttribute('max_users'),
                'storage_quota_mb' => $organization->getAttribute('storage_quota_mb'),
            ],
            ...$features->summary($organization->id),
        ];
    }
}
