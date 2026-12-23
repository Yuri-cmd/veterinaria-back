<?php

namespace App\Modules\Access\Application;

use App\Core\Features\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Auth\Application\Actions\RequestPasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Alta y edición de usuarios de la clínica. El alta no define contraseña: la persona recibe un enlace para crear la suya.
 */
final class SaveUser
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AccessRules $rules,
        private readonly RequestPasswordReset $invitation,
        private readonly PlanLimits $limits,
    ) {}

    /**
     * @param  array{name: string, email: string, roles: list<string>, branch_ids: list<string>}  $data
     */
    public function create(array $data): User
    {
        $organizationId = (string) $this->tenant->organizationId();
        $this->limits->assertCanAdd('users', $organizationId);
        $this->rules->assertBranchesAssigned($data['roles'], $data['branch_ids'], $organizationId);

        $user = DB::transaction(function () use ($data, $organizationId): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::random(48),
                'status' => User::STATUS_ACTIVE,
                'organization_id' => $organizationId,
            ]);
            $user->syncRoles($data['roles']);
            $this->syncBranches($user, $organizationId, $data['branch_ids']);

            return $user;
        });

        $this->invitation->handle($user);

        return $user->refresh();
    }

    /**
     * @param  array{name?: string, roles?: list<string>, branch_ids?: list<string>}  $data
     */
    public function update(User $actor, User $user, array $data): User
    {
        $organizationId = (string) $this->tenant->organizationId();
        $current = $user->getRoleNames()->all();
        $roles = $data['roles'] ?? $current;

        if (isset($data['roles']) && $this->changes($current, $data['roles'])) {
            $this->rules->assertNotSelf($actor, $user, 'rol');
            if (in_array(AccessRules::ADMIN_ROLE, $current, true) && ! in_array(AccessRules::ADMIN_ROLE, $roles, true)) {
                $this->rules->assertAnotherAdminRemains($user, $organizationId);
            }
        }
        if (isset($data['branch_ids'])) {
            $this->rules->assertNotSelf($actor, $user, 'acceso a sedes');
        }
        $branchIds = $data['branch_ids'] ?? $this->branchIdsOf($user);
        $this->rules->assertBranchesAssigned($roles, $branchIds, $organizationId);

        DB::transaction(function () use ($user, $data, $organizationId): void {
            if (isset($data['name'])) {
                $user->name = $data['name'];
                $user->save();
            }
            if (isset($data['roles'])) {
                $user->syncRoles($data['roles']);
            }
            if (isset($data['branch_ids'])) {
                $this->syncBranches($user, $organizationId, $data['branch_ids']);
            }
        });

        return $user->refresh();
    }

    /**
     * @return list<string>
     */
    public function branchIdsOf(User $user): array
    {
        return DB::table('user_branch_scopes')->where('user_id', $user->id)->pluck('branch_id')->sort()->values()->all();
    }

    /**
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    private function changes(array $before, array $after): bool
    {
        sort($before);
        sort($after);

        return $before !== $after;
    }

    /**
     * @param  list<string>  $branchIds
     */
    private function syncBranches(User $user, string $organizationId, array $branchIds): void
    {
        DB::table('user_branch_scopes')->where('user_id', $user->id)->where('organization_id', $organizationId)->delete();
        $now = now()->utc();
        DB::table('user_branch_scopes')->insert(array_map(fn (string $branchId): array => [
            'user_id' => $user->id, 'organization_id' => $organizationId, 'branch_id' => $branchId, 'created_at' => $now, 'updated_at' => $now,
        ], array_values(array_unique($branchIds))));
    }
}
