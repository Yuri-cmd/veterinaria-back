<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Application\Actions\OffboardStaff;
use App\Modules\Staff\Application\Actions\SaveStaff;
use App\Modules\Staff\Http\Requests\OffboardStaffRequest;
use App\Modules\Staff\Http\Requests\StoreStaffRequest;
use App\Modules\Staff\Http\Requests\UpdateStaffRequest;
use App\Modules\Staff\Http\Resources\StaffResource;
use App\Modules\Staff\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StaffController extends Controller
{
    /** Personal activo (por defecto) o dado de baja (`status=offboarded`). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = $request->query('status') === Staff::STATUS_OFFBOARDED ? Staff::STATUS_OFFBOARDED : Staff::STATUS_ACTIVE;

        return StaffResource::collection(
            Staff::query()->with(['credentials', 'user'])->where('status', $status)->orderBy('full_name')->get()
        );
    }

    /**
     * Usuarios de acceso que aún no están vinculados a ninguna ficha: lo que se ofrece al vincular. Solo nombre y correo.
     */
    public function linkableUsers(): JsonResponse
    {
        $linked = Staff::query()->whereNotNull('user_id')->pluck('user_id');
        $users = User::query()
            ->where('organization_id', app(TenantContext::class)->organizationId())
            ->where('status', User::STATUS_ACTIVE)
            ->whereNotIn('id', $linked)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json(['data' => $users]);
    }

    public function show(string $staff): StaffResource
    {
        return new StaffResource(self::find($staff)->load(['credentials', 'user']));
    }

    public function store(StoreStaffRequest $request, SaveStaff $save): JsonResponse
    {
        /** @var array{full_name: string, document_type: string, document_number: string, job_title?: string|null, hired_at?: string|null, user_id?: string|null, specialties?: list<string>} $data */
        $data = $request->validated();

        return (new StaffResource($save->create($data)->load(['credentials', 'user'])))->response()->setStatusCode(201);
    }

    public function update(UpdateStaffRequest $request, string $staff, SaveStaff $save): StaffResource
    {
        $staff = self::find($staff);
        /** @var array{full_name?: string, document_type?: string, document_number?: string, job_title?: string|null, hired_at?: string|null, user_id?: string|null, specialties?: list<string>} $data */
        $data = $request->safe()->except('lock_version');

        return new StaffResource($save->update($staff, $data, $request->integer('lock_version'))->load(['credentials', 'user']));
    }

    public function offboard(OffboardStaffRequest $request, string $staff, OffboardStaff $offboard): StaffResource
    {
        $staff = self::find($staff);
        /** @var User $actor */
        $actor = $request->user();

        return new StaffResource($offboard->handle($staff, $actor, $request->string('note')->trim()->toString())->load(['credentials', 'user']));
    }

    /** Se resuelve aquí y no con el enlace automático de rutas, que corre antes de fijar la clínica activa. */
    public static function find(string $id): Staff
    {
        return Staff::query()->whereKey($id)->firstOrFail();
    }
}
