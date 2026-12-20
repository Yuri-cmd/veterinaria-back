<?php

namespace App\Modules\Auth\Infrastructure\Listeners;

use App\Core\Audit\AuditLogger;
use App\Core\Audit\SecurityEventLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Todo cambio de roles o permisos queda en la bitácora y como evento de seguridad (04-roles-permisos, regla 2).
 * Los permisos se evalúan en cada petición, así que el cambio surte efecto sin reiniciar la sesión.
 */
final class RecordAuthorizationChange
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SecurityEventLogger $security,
    ) {}

    public function handle(RoleAttachedEvent|RoleDetachedEvent|PermissionAttachedEvent|PermissionDetachedEvent $event): void
    {
        $attached = $event instanceof RoleAttachedEvent || $event instanceof PermissionAttachedEvent;
        $isRole = $event instanceof RoleAttachedEvent || $event instanceof RoleDetachedEvent;
        $granted = $isRole ? $this->roleNames($event->rolesOrIds) : $this->permissionNames($event->permissionsOrIds);

        $subject = $event->model;
        $organizationId = $subject->getAttribute('organization_id');
        $organizationId = $organizationId === null ? null : (string) $organizationId;

        $action = ($isRole ? 'role' : 'permission').($attached ? '.attached' : '.detached');
        $values = [$isRole ? 'roles' : 'permissions' => $granted];

        if ($subject instanceof Role) {
            $values['role'] = $subject->name;
        }

        $this->audit->record(
            action: $action,
            auditableType: $subject->getMorphClass(),
            auditableId: (string) $subject->getKey(),
            new: $values,
            organizationId: $organizationId,
        );

        $this->security->record(
            $isRole ? 'role_changed' : 'permissions_changed',
            SecurityEventLogger::WARNING,
            organizationId: $organizationId,
            metadata: ['change' => $attached ? 'attached' : 'detached', 'target' => $subject->getMorphClass().':'.$subject->getKey(), ...$values],
        );
    }

    /**
     * @return list<string>
     */
    private function roleNames(mixed $rolesOrIds): array
    {
        return array_values(Role::query()->whereKey($this->keys($rolesOrIds))->pluck('name')->sort()->all());
    }

    /**
     * @return list<string>
     */
    private function permissionNames(mixed $permissionsOrIds): array
    {
        return array_values(Permission::query()->whereKey($this->keys($permissionsOrIds))->pluck('name')->sort()->all());
    }

    /**
     * @return list<int|string>
     */
    private function keys(mixed $items): array
    {
        return collect(Arr::wrap($items instanceof Collection ? $items->all() : $items))
            ->map(fn (mixed $item): mixed => $item instanceof Model ? $item->getKey() : $item)
            ->filter(fn (mixed $key): bool => is_int($key) || is_string($key))
            ->values()
            ->all();
    }
}
