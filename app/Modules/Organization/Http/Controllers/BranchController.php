<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Core\Features\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Http\Requests\SaveBranchRequest;
use App\Modules\Organization\Http\Resources\BranchResource;
use App\Modules\Organization\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/** Sedes de la clínica activa. El filtro por clínica lo aplica el global scope, no este controlador. */
class BranchController extends Controller
{
    public function __construct(private readonly TenantContext $tenant, private readonly PlanLimits $limits) {}

    public function index(): AnonymousResourceCollection
    {
        return BranchResource::collection(Branch::query()->orderBy('name')->get());
    }

    public function store(SaveBranchRequest $request): JsonResponse
    {
        $organizationId = (string) $this->tenant->organizationId();
        $this->limits->assertCanAdd('branches', $organizationId);
        $this->assertUniqueCode((string) $request->input('code'));

        $branch = Branch::query()->create([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'address' => $request->input('address'),
            'status' => Branch::STATUS_ACTIVE,
        ]);

        return (new BranchResource($branch->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Se resuelve aquí y no con route-model binding: el binding corre antes de saber la clínica activa.
     * Una sede inactiva conserva todo su historial: no se borra, solo deja de ofrecerse.
     */
    public function update(SaveBranchRequest $request, string $branch): BranchResource
    {
        $model = Branch::query()->whereKey($branch)->firstOrFail();
        $changes = $request->safe()->except('lock_version');

        if (isset($changes['code']) && $changes['code'] !== $model->code) {
            $this->assertUniqueCode((string) $changes['code']);
        }
        if (isset($changes['status']) && $changes['status'] !== $model->status) {
            $this->assertCanChangeStatus($model, (string) $changes['status']);
        }

        $model->fill($changes);
        $model->saveWithVersion($request->integer('lock_version'), $changes);

        return new BranchResource($model->refresh());
    }

    private function assertUniqueCode(string $code): void
    {
        if (Branch::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => ['Ya existe una sede con ese código.']]);
        }
    }

    private function assertCanChangeStatus(Branch $branch, string $status): void
    {
        if ($status === Branch::STATUS_INACTIVE) {
            $others = Branch::query()->where('status', Branch::STATUS_ACTIVE)->whereKeyNot($branch->id)->exists();
            if (! $others) {
                throw ValidationException::withMessages(['status' => ['La clínica necesita al menos una sede activa.']]);
            }

            return;
        }

        $this->limits->assertCanAdd('branches', (string) $this->tenant->organizationId());
    }
}
