<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos de personal para los roles que ya existían (las organizaciones nuevas los reciben del catálogo de
 * permisos). Solo agrega; no toca lo que cada clínica haya personalizado.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANTS = [
        'staff.staff.view' => ['clinic_admin', 'medical_director', 'auditor'],
        'staff.staff.manage' => ['clinic_admin'],
        'staff.credential.verify' => ['clinic_admin', 'medical_director'],
    ];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        foreach (self::GRANTS as $permission => $roles) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
            $rows = DB::table('roles')->where('guard_name', 'web')->whereIn('name', $roles)->pluck('id')
                ->map(fn ($roleId): array => ['permission_id' => $permissionId, 'role_id' => $roleId])
                ->all();
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_keys(self::GRANTS))->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
