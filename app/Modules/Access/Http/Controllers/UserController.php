<?php

namespace App\Modules\Access\Http\Controllers;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Application\SaveUser;
use App\Modules\Access\Application\SetUserStatus;
use App\Modules\Access\Http\Requests\StoreUserRequest;
use App\Modules\Access\Http\Requests\SuspendUserRequest;
use App\Modules\Access\Http\Requests\UpdateUserRequest;
use App\Modules\Access\Http\Resources\UserResource;
use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** Usuarios de la clínica (no incluye al personal de la plataforma). */
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection($this->users()->orderBy('name')->get());
    }

    /** Roles y sedes que se pueden asignar a un usuario. */
    public function options(): JsonResponse
    {
        $roles = Role::query()->where('organization_id', $this->tenant->organizationId())->orderBy('name')->pluck('name');
        $branches = Branch::query()->where('status', Branch::STATUS_ACTIVE)->orderBy('name')->get(['id', 'name', 'code']);

        return response()->json(['data' => ['roles' => $roles, 'branches' => $branches]]);
    }

    public function store(StoreUserRequest $request, SaveUser $save): JsonResponse
    {
        /** @var array{name: string, email: string, roles: list<string>, branch_ids: list<string>} $data */
        $data = $request->validated();

        return (new UserResource($save->create($data)))->response()->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, string $user, SaveUser $save): UserResource
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name?: string, roles?: list<string>, branch_ids?: list<string>} $data */
        $data = $request->validated();

        return new UserResource($save->update($actor, $this->find($user), $data));
    }

    public function suspend(SuspendUserRequest $request, string $user, SetUserStatus $status): UserResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new UserResource($status->suspend($actor, $this->find($user), $request->string('note')->trim()->toString()));
    }

    public function activate(Request $request, string $user, SetUserStatus $status): UserResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new UserResource($status->activate($actor, $this->find($user)));
    }

    /**
     * Se resuelve aquí y no con route-model binding: el binding corre antes de saber la clínica activa.
     *
     * @return Builder<User>
     */
    private function users()
    {
        return User::query()->where('organization_id', $this->tenant->organizationId())->where('is_platform_admin', false);
    }

    private function find(string $id): User
    {
        return $this->users()->whereKey($id)->firstOrFail();
    }
}
